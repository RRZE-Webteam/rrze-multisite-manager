# Runtime state and scheduler

## Namespaces

The plugin's technical keys follow three conventions:

| Prefix | Use |
| --- | --- |
| `rrze_msm_` | Network options, site meta, site options, transients, locks, and Cron hooks for runtime logic |
| `rrze_msm_run_` / `rrze_msm_refresh_` | Executing or continuing Cron hooks |
| `rrze_multisite_manager_` | Dashboard cache and admin-post and network-admin actions |

Global plugin configuration is stored as the network option `rrze-multisite-manager`. Its boolean `monitoring_show_local_analysis_request_notice` controls whether local administrators without a planned or saved storage or shortcode-and-block analysis see the corresponding request page under **Tools**; it defaults to disabled. Hook names and scheduling keys are centrally defined in `includes/Config.php`. Any change to these names always requires a migration or cleanup strategy for existing Cron entries.

## Cron operation

The plugin registers WordPress Cron events; it does not require visitor traffic to execute them. An external Cron service can trigger due WordPress events independently of visitor traffic. Its cadence must be short enough for the intended continuation delays. A due timestamp is therefore the earliest execution time, not a guarantee that PHP starts at that exact second.

Do not delete or recreate individual continuation, composition, or watchdog events merely because a site batch already shows 100 percent. The Monitoring page distinguishes the collection phase from the following composition phase and displays the next composition-related event. Manual actions should be limited to an explicit reset after a reported final failure or to the documented task-removal tools.

## Shared background capacity and atomic locks

`monitoring_max_concurrent_workers` in the `rrze-multisite-manager` network option limits concurrently executing heavy requests to **3 by default**, configurable from **1 to 16** (`Config::DEFAULT_MAX_CONCURRENT_WORKERS`, `Config::MAX_CONCURRENT_WORKERS_LIMIT`) under **Settings > Monitoring > Background process capacity**. Each admitted request occupies one PHP worker and one database connection; size the value against the PHP-FPM pool and `max_connections`. Storage analysis (including shared batches and browser/metadata execution), individual/shared shortcode and block analysis, the plugin and theme usage index, and dashboard collection/composition/statistics share this budget. Availability checks are not counted: they mostly wait for HTTP responses, are time-critical for alerts and are serialized by their own process lock. Pending checkpoints and temporary indexes do not consume execution slots. Nested calls within one request reuse its slot until the outermost operation finishes.

`Support/WorkerBudget` reserves slots through `Support/AtomicLock`. Named locks are scoped by database, installation prefix and network ID; acquisition uses `GET_LOCK(..., 0)` and never waits for another worker. Token-checked release prevents a different service instance or a stale owner from releasing a replacement lock. Process and mutex locks use the same primitive. Legacy network-option lock values are informational markers, not admission authorities; deleting them does not unlock a running request. Locks have no takeover TTL: they end on explicit release, PHP shutdown or database disconnection. The database must support multiple named locks on the same connection; a runtime probe rejects work on servers without that capability. A database connection/proxy must keep these session-bound statements on the same primary server. An unavailable lock service does not fall back to unlocked execution.

When capacity is full, work exits before changing its analysis cursor and requests a continuation after at least one minute. No worker sleeps while waiting. Dashboard and availability retries use distinct arguments `['rrze_msm_worker_retry' => <run-already-in-progress>]`, so a denied initial run remains a start request rather than a discarded stale continuation. Admitted dashboard/availability work clears pending capacity retries to prevent an obsolete start retry from starting another pass. Existing composition, statistics, storage and content retry hooks remain in use. Disabled/removed processes retain their normal entrypoint guards.

![Shared background capacity: admission of heavy background requests](worker-budget-admission.svg)

A lower configured limit applies to new admissions; requests already executing finish their current slice. This limit is per network, not a total across all networks in one installation. Small bounded maintenance jobs and report generation are outside this analysis budget. It does not shorten individual queries/filesystem operations or replace server-side timeouts.

Every admission refusal and every released slot is recorded best effort in the bounded network option `rrze_msm_worker_runtime_stats` (see [Environment](environment.md)).

## Central dashboard metrics

| Element | Name |
| --- | --- |
| Recurring hook | `rrze_msm_refresh_dashboard_metrics` |
| Composition hook | `rrze_msm_compose_dashboard_metrics` |
| Composition watchdog hook | `rrze_msm_watch_dashboard_metrics_composition` |
| Statistics compaction hook | `rrze_msm_compact_dashboard_metrics_history` |
| Schedule key | `rrze_msm_dashboard_metrics_cycle` |
| Statistics schedule key | `rrze_msm_dashboard_metrics_history_cycle` |
| Continuation argument | `['rrze_msm_dashboard_metrics_batch' => true]` |
| Enablement | Network option `rrze_msm_dashboard_metrics_scheduling_enabled` |
| Cache | Network option `rrze_multisite_manager_dashboard_metrics_v7_<network-id>` |
| Batch progress | `rrze_msm_dashboard_metrics_batch_offset`, `rrze_msm_dashboard_metrics_batch_total`, `rrze_msm_dashboard_metrics_batch_state` |
| Per-batch intermediate state | Network option `rrze_msm_dashboard_metrics_batch_partial_<run-hash>_<offset>` |
| Refresh lock | `rrze_msm_dashboard_metrics_refresh_lock_state`, connection-owned lock |
| Composition lock | `rrze_msm_dashboard_metrics_composition_lock`, connection-owned lock |
| Dirty marker | `rrze_msm_dashboard_metrics_dirty` |

Detail-cache maintenance runs hourly on the central network site through `rrze_msm_maintain_detail_cache`. It deletes at most 100 value keys per invocation from obsolete detail-cache versions, together with their matching timeout rows, and schedules one bounded continuation when further keys remain.

`MetricsImplementationService` creates the record, `DashboardMetricsBatchService` processes the site loop, and `DashboardMetricsRefreshService` manages cache, batch state, intermediate states, and locks. Each batch writes only its bounded intermediate state. Once all batches finish, the composition hook merges all intermediate states, writes the current numeric metrics to `rrze_msm_analysis_dashboard_metrics`, publishes the complete cache record, and removes intermediate states. Dashboard widgets read persisted counters, storage and content values from that table; the cache is retained only for presentation data and non-historical runtime details such as site names, quotas, plugin/theme lists, and availability states.

![Dashboard metrics scheduler flow](dashboard-metrics-scheduler-flow.svg)

The master batch state records the run ID, offsets, phase, composition attempt count, and any composition error; it does not contain the growing aggregate. The `composing` phase prevents another metrics run from starting. The composition event is scheduled after at least five seconds; the watchdog is scheduled after the 900-second watchdog interval, reschedules a composition that no longer holds a valid lock, and marks the run failed after three attempts. Successful and finally failed runs remove their own composition and watchdog events. A failed composition stays visible as stale state and requires a reset; reset removes intermediate states and scheduled composition events, but cannot release another request’s active lock.

After a completed run, transient batch progress is intentionally reset. The Monitoring progress is derived from the published cache in that state and therefore displays the completed `site_count / site_count` rather than `0 / site_count`.

The cache has its own data-version number. It is checked when read and schedules a new bounded run after a version change. Old transient cache versions with the prefix `rrze_multisite_manager_dashboard_metrics_v1_` through `_v6_` are cleaned up only for compatibility.

The statistics compaction hook runs only in the network main site's Cron context and only while dashboard scheduling and the configured statistics cycle are enabled. It copies current rows from the central metrics table after the configured daily, weekly, or monthly interval. A current row may be up to a quarter of the interval early (`Config::METRICS_HISTORY_COMPACTION_TOLERANCE_RATIO`, at most half), because the time of the last dashboard run drifts against the cycle; without the tolerance a run at 13:50 after one at 14:05 the day before would be skipped and a whole cycle would be missing. A first completed current row is copied immediately; current rows are never removed by this job. Choosing the disabled cycle removes its Cron events but preserves existing statistic rows. After copying, the same run applies the retention period (`monitoring_dashboard_metrics_history_retention_months`, default 24, `0` = unlimited): `DashboardMetricsHistoryStore::pruneStatisticsOlderThan()` deletes statistic rows recorded before the cutoff in steps of 1,000 rows, at most 20 steps per run; any remainder is removed by later runs. `removeCurrentSnapshotsOfDeletedSites()` deletes the `current` rows of websites that no longer exist in the network; their statistic rows age out with the retention period. The run state additionally records `pruned_count` and `removed_current_count`. Without a statistics cycle, nothing is deleted. Manual alternatives remain the settings action that deletes all statistics and the full data cleanup. Every invocation records its start, completion, duration, copied-row count and failures in the small network option `rrze_msm_dashboard_metrics_history_run_state`; Monitoring can therefore distinguish a successful run that copied no rows from a job that never ran. The **Start early now** action queues the same one-time Cron hook as the regular process.

## System storage measurement

| Element | Name |
| --- | --- |
| Hook (start and continuation) | `rrze_msm_scan_system_storage`, single events without arguments |
| Scan state | Network option `rrze_msm_system_storage_scan_state` (directory stack, totals, layout; removed after completion) |
| Result | Network option `rrze_msm_system_storage_usage` (format version, time, active seconds, totals per category, file count, unreadable count) |
| Lock | Connection-owned lock `system_storage_scan` (`AtomicLock`), plus one slot of the shared worker budget |

`Metrics\SystemStorageScanService` measures the WordPress installation for the **System storage usage** widget. The composition of every completed dashboard metric run queues the hook 30 seconds later (`requestScan()`, not when an event is already queued). Each invocation takes a worker slot and the lock, walks directories for at most 10 seconds (checked after each directory) and stores the remaining directory stack; the next step follows after 15 seconds, after 120 seconds if no worker slot was free. A stored state older than one day or of another format version is discarded and the scan starts again. Symbolic links are not followed. The upload base directory of the network and `wp-content/blogs.dir` are not entered: uploads are the sum of the per-website values of the metric run.

Classification: the installation directory (`ABSPATH`) counts as core; `WP_CONTENT_DIR` as other WordPress files; `WP_PLUGIN_DIR` as plugins; the registered theme directories as themes; `WPMU_PLUGIN_DIR` as other WordPress files; the log directories and file-name patterns in `Config::SYSTEM_STORAGE_LOG_PATTERNS` as logs (directories below `WP_CONTENT_DIR`, file names case-insensitive with `fnmatch()` anywhere). A file named by `WP_DEBUG_LOG` outside the scanned directories is added to the logs at the end. Directories outside `ABSPATH`, such as a relocated `wp-content`, become separate roots. Sizes are file sizes, not allocated blocks. When the dashboard is shown, `getUsage()` adds the size and free space of the volume that holds `ABSPATH` and whether the upload directory is on the same device (`stat()['dev']`). Deactivation removes the hook with all other `rrze_msm_` hooks. If there is neither a result nor a running or queued scan (for example after an update during a metric run that had already started), showing the dashboard on the central network site queues the first measurement (`ensureFirstScan()`, only a Cron event). With info logging enabled (`debugging_logging`), every stage is written to the `rrze.log.info` channel: queued or already queued, waiting for a worker slot, skipped because another request holds the lock, started (roots and skipped directories), each step (step and active seconds, files, remaining directories) and completed (active and elapsed seconds, files, unreadable entries, bytes per category). Exceptions go to `rrze.log.error`; no continuation is queued then, the next metric run requests a new measurement.

## Plugin and theme usage index

The independent `rrze_msm_collect_plugin_theme_usage_metrics` process records active plugin files and the active theme stylesheet per website in `plugin_metrics` and `theme_metrics`. Each table has a private staging counterpart: a new run writes only there and promotes one fully collected table at a time in a short database transaction. The prior complete snapshot therefore remains visible on plugin and theme detail pages until its replacement is ready; a restarted or failed run never empties those pages. Its default cadence is twice weekly (`monitoring_plugin_theme_usage_frequency`) and it uses the same central worker budget as the other heavy processes. Usage phases process `monitoring_batch_size` websites per step. Dashboard-metrics batches do not read `active_plugins`, `stylesheet`, or `template` any more. Plugin/theme detail views use narrow indexed lookups; they never start a source scan during a page request. Before the first completed index pass they show an explicit link to Monitoring instead of falling back to a live network scan. After a completed pass, changes to a website's local active-plugin option and theme immediately replace that one website's relation rows. A change to network-active plugins starts a new bounded complete pass because it affects every website.

A running pass can be cancelled under **Monitoring > Network** (**Cancel** or **Cancel and restart**). Cancelling sets the run state to `cancelled`, removes pending continuations and retries, and keeps `finished_at`, so the last completely published index stays in use. Unpublished staging rows are left in place and cleared by the next run. Every run carries a `run_id`; a worker that is still executing its current step re-reads the state without the object cache before it writes progress, publishes a staging table or schedules a continuation, and stops when the run is no longer active.

| Element | Name |
| --- | --- |
| Hook | `rrze_msm_collect_plugin_theme_usage_metrics` |
| Schedule key | `rrze_msm_plugin_theme_usage_metrics_cycle` |
| Continuation argument | `['rrze_msm_plugin_theme_usage_metrics_batch' => true]` |
| Run state | Network option `rrze_msm_plugin_theme_usage_metrics_state` (`status` running/completed/cancelled, `run_id`, `phase`, offsets, `last_error`, `finished_at`, `cancelled_at`) |
| Process lock | `rrze_msm_plugin_theme_usage_metrics_lock`, connection-owned lock |

![Plugin and theme usage index flow](plugin-theme-usage-index-flow.svg)

## Availability monitoring

| Element | Name |
| --- | --- |
| Hook | `rrze_msm_check_site_availability` |
| Default schedule key | `rrze_msm_every_six_hours` |
| Continuation argument | `['rrze_msm_monitoring_batch' => true]` |
| Enablement | `rrze_msm_monitoring_scheduling_enabled` |
| Run state | `rrze_msm_monitoring_run_state` |
| Batch progress | `rrze_msm_monitoring_batch_offset`, `rrze_msm_monitoring_batch_total` |
| Log | `rrze_msm_monitoring_run_log` |
| Lock | `rrze_msm_monitoring_lock_state`, connection-owned lock (old transient is cleanup-only) |

`MonitoringService` registers the hook on `init` only in the main site's Cron context. A continuation event is scheduled with a minimum five-second delay. HTTP checks use the WordPress HTTP API. The batch size is configurable (`monitoring_availability_batch_size`, default 10 websites); static defaults are a 45-second request budget, a four-second HTTP timeout, and a two-second fallback timeout. Availability checks do not take a slot of the shared background capacity.

The run log keeps the number of completed runs configured in `monitoring_run_log_entries` (default 20, range 5–200). `MonitoringService::getRunHistory()` applies this retention on every read and stores the shortened log, so lowering the setting takes effect immediately and not only when the next run finishes. The table of recently detected anomalies is built from these retained runs.

PHP's native DNS functions (`dns_get_record()` and `checkdnsrr()`) have no timeout configurable per call. The plugin therefore no longer starts a DNS check when fewer than five seconds remain in the batch time budget. It stores the status as `unknown`; this does not count as a DNS failure and is checked again in the next regular run. This safeguard cannot prevent an already-started DNS call from blocking.

### Server operation: DNS timeouts

For large production networks, the DNS resolver of the PHP/Cron host must be bounded and available. A local cached resolver such as Unbound or systemd-resolved is recommended. Its upstream resolvers should use short operationally agreed time limits and a limited number of retries; on glibc-based hosts this can, for example, use `options timeout:1 attempts:1` in resolver configuration. The exact configuration depends on the operating system, container, and resolver and must be agreed with the infrastructure team because it affects all host processes.

If a guaranteed upper bound per DNS request is required, resolution must not occur in the WordPress/PHP process. It must run through a separately monitored worker or an operator-controlled DNS-over-HTTPS endpoint with a fixed HTTP timeout. Public DNS-over-HTTPS services are unsuitable for monitoring because they disclose all monitored domains to third parties.

The following site-meta keys are written per site: `rrze_msm_operational_status`, `rrze_msm_operational_status_source`, `rrze_msm_previous_operational_status`, `rrze_msm_operational_status_changed_at`, `rrze_msm_dns_status`, `rrze_msm_dns_status_detail`, `rrze_msm_http_status`, `rrze_msm_http_status_detail`, `rrze_msm_http_status_code`, `rrze_msm_last_availability_check`, `rrze_msm_last_dns_ok_at`, `rrze_msm_last_http_ok_at`, `rrze_msm_last_dns_error_at`, `rrze_msm_last_http_error_at`, `rrze_msm_dns_failure_count`, `rrze_msm_http_failure_count`, `rrze_msm_monitoring_note`, and `rrze_msm_monitoring_history`.

## Central analysis tables

Nine InnoDB tables use `$wpdb->base_prefix`, independently of the currently selected website. They are created or upgraded by `AnalysisStore::install()` during plugin activation and whenever the network option `rrze_msm_analysis_schema` differs from `AnalysisStore::SCHEMA_VERSION`. `dbDelta()` creates missing columns; `verifySchema()` then requires the InnoDB engine and every listed column before the version is saved. A failed validation leaves the schema version unchanged, so a later request retries the repair. If saving dashboard metric snapshots fails because a column or table is missing, `DashboardMetricsHistoryStore` deletes the schema marker (`AnalysisStore::requestSchemaRepair()`), so the next request runs the installation again; the error message names the website ID and the database error. Columns added by later schema versions (`space_used_bytes` in 10; `filesystem_bytes`, `volume_total_bytes`, `volume_free_bytes` in 12; list `DashboardMetricsHistoryStore::OPTIONAL_COLUMNS`) are written, copied into statistics and read only if they exist (`DashboardMetricsHistoryStore::hasColumn()`), so a run that started before the upgrade can still save its snapshots; rows without the `space_used_bytes` key fall back to the earlier site storage value.

| Table suffix (after `rrze_msm_analysis_`) | Contents |
| --- | --- |
| `runs` | Run identity, network/site scope, phase orchestration, bounded storage checkpoints and completed content-analysis summaries |
| `shortcodes` | Incremental shortcode findings and the separate shortcode checkpoint (`entry_key = checkpoint`, `post_id = 0`) |
| `blocks` | Incremental block findings and the separate block checkpoint (`entry_key = checkpoint`, `post_id = 0`) |
| `mediaindex` | Bounded attachment-path segments (`00`–`ff`) and media-usage ID segments (`u00`–`uff`) |
| `dashboard_metrics` | Current website and network dashboard snapshots plus cadence-limited historical statistics |
| `plugin_metrics` | Indexed relation between an active plugin file and a website |
| `theme_metrics` | Indexed relation between the active theme stylesheet and a website |
| `plugin_metrics_staging` | Unpublished complete-run replacement for `plugin_metrics` |
| `theme_metrics_staging` | Unpublished complete-run replacement for `theme_metrics` |

The base prefix means that one physical table set serves every network that shares the WordPress database prefix. Every query is therefore scoped by `network_id`, `blog_id`, and, where applicable, `run_id`. Table names do not change with `switch_to_blog()`. Only plugin-owned table identifiers are accepted; existing dashboard capability checks protect result pages.

### `{$wpdb->base_prefix}rrze_msm_analysis_runs`

| Column | SQL type / default | Purpose |
| --- | --- | --- |
| `id` | `bigint(20) unsigned`, auto increment | Technical primary key |
| `network_id` | `bigint(20) unsigned` | Network scope |
| `blog_id` | `bigint(20) unsigned` | Website scope |
| `run_id` | `varchar(36)` | UUID of one analysis generation |
| `slot` | `varchar(191)` | Active-run slot, for example `content`, `storage_base`, or `storage_media`; an obsolete/completed run uses its UUID as slot |
| `kind` | `varchar(24)` | `content`, `storage_base`, `storage_orphan`, `storage_metadata`, or `mediaindex` |
| `status` | `varchar(24)`, default `running` | `running`, `complete`, or `obsolete` |
| `payload` | `longtext` | Bounded serialized checkpoint; empty after content publication |
| `summary` | `text` | Bounded serialized completed-content summary |
| `updated_at` | `bigint(20) unsigned` | Unix timestamp of the most recent write |
| `expires_at` | `bigint(20) unsigned` | Unix expiry; `0` retains the current completed content generation |

Indexes are `PRIMARY KEY (id)`, unique `slot (network_id, blog_id, slot)`, unique `run (network_id, blog_id, run_id)`, `completed (network_id, blog_id, kind, status, id)`, and `expiry (network_id, expires_at, id)`.

### `{$wpdb->base_prefix}rrze_msm_analysis_shortcodes` and `..._blocks`

The two tables have the same schema and are deliberately separate. Shortcode and block findings, their counters, and their phase checkpoints cannot grow into each other.

| Column | SQL type / default | Purpose |
| --- | --- | --- |
| `id` | `bigint(20) unsigned`, auto increment | Technical primary key |
| `network_id`, `blog_id`, `run_id` | `bigint(20) unsigned`, `bigint(20) unsigned`, `varchar(36)` | Network, website, and generation scope |
| `entry_key` | `varchar(64)` | SHA-256 identity for one finding; `checkpoint` for the phase checkpoint |
| `name` | `varchar(191)`, default empty | Shortcode or block name |
| `post_id` | `bigint(20) unsigned`, default `0` | Source post; checkpoints use `0` |
| `payload` | `longtext` | One bounded serialized finding or checkpoint |
| `payload_bytes` | `int(10) unsigned` | Serialized payload size for operational inspection |
| `registered` | `tinyint(1)`, default `1` | Whether the shortcode/block is registered |
| `provider`, `category`, `origin` | `varchar(191)`, default empty | Bounded display and filtering metadata |
| `description` | `varchar(1024)`, default empty | Bounded description |

Indexes are `PRIMARY KEY (id)`, unique `entry (network_id, blog_id, run_id, entry_key)`, and `names (network_id, blog_id, run_id, name, id)`. The latter supports SQL-side filtering, sorting, and pagination before a payload is decoded.

### `{$wpdb->base_prefix}rrze_msm_analysis_mediaindex`

| Column | SQL type / default | Purpose |
| --- | --- | --- |
| `id` | `bigint(20) unsigned`, auto increment | Technical primary key |
| `network_id`, `blog_id`, `run_id` | `bigint(20) unsigned`, `bigint(20) unsigned`, `varchar(36)` | Network, website, and generation scope |
| `entry_key` | `varchar(64)` | Segment key, for example a hexadecimal path bucket or `u00`–`uff` for used attachment IDs |
| `name` | `varchar(191)`, default empty | Reserved bounded segment label |
| `post_id` | `bigint(20) unsigned`, default `0` | Reserved source identifier |
| `payload` | `longtext` | One bounded serialized index segment |
| `payload_bytes` | `int(10) unsigned` | Serialized segment size |

Indexes are `PRIMARY KEY (id)`, unique `entry (network_id, blog_id, run_id, entry_key)`, and `names (network_id, blog_id, run_id, name, id)`. This table deliberately has no shortcode/block registration metadata.

### `{$wpdb->base_prefix}rrze_msm_analysis_dashboard_metrics`

| Column | SQL type / default | Purpose |
| --- | --- | --- |
| `id` | `bigint(20) unsigned`, auto increment | Technical primary key |
| `network_id`, `blog_id` | `bigint(20) unsigned` | Network and website scope; `blog_id = 0` is the network status summary |
| `entry_key` | `varchar(64)` | `current` for the overwritten latest row, or an immutable statistic identity |
| `snapshot_status` | `varchar(16)` | `current` or `statistic` |
| `recorded_at` | `bigint(20) unsigned` | Unix timestamp of the completed dashboard run |
| `site_status` | `varchar(24)`, default empty | Website status at snapshot time; empty for the network summary |
| `websites_total`, `websites_active`, `websites_archived`, `websites_blocked`, `websites_deleted` | `int(10) unsigned`, default `0` | Counts by status in the network-summary row |
| `media_bytes`, `database_bytes` | `bigint(20) unsigned`, nullable | Measured media storage and site-specific database-table footprint; `NULL` means unavailable |
| `space_used_bytes` | `bigint(20) unsigned`, nullable | Used storage space of the upload directory, recorded by the dashboard metric run: the storage analysis value if available and the website is still assigned to the analysis, otherwise the value WordPress counts (`get_space_used()`). Basis of the *Website storage usage* widget and the network storage totals. `NULL` means it could not be determined (schema 10; schema 11 drops the obsolete development column `wp_space_used_bytes`) |
| `filesystem_bytes` | `bigint(20) unsigned`, nullable | Network row only (schema 12): files of the WordPress installation from the system storage measurement (core, plugins, themes, logs, other files) plus the uploads of all websites; `NULL` while the measurement has no result or the uploads of a website are unknown, so the history shows a gap instead of a value that is too low |
| `volume_total_bytes`, `volume_free_bytes` | `bigint(20) unsigned`, nullable | Network row only (schema 12): size and free space of the storage volume as PHP reports it (`disk_total_space()`, `disk_free_space()`) |
| `plugin_count`, `theme_count`, `user_count`, `page_count`, `post_count`, `media_count`, `custom_post_type_count` | `int(10) unsigned`, default `0` | Per-website dashboard metrics. In the network row `plugin_count` and `theme_count` are the numbers of installed plugins and themes (schema 12), the other counts are 0 |

Indexes are `PRIMARY KEY (id)`, unique `entry (network_id, blog_id, entry_key)`, `snapshots (network_id, snapshot_status, recorded_at, id)`, and `site_snapshots (network_id, blog_id, snapshot_status, recorded_at, id)`. The current row survives every history compaction; only a copied statistic is cadence-limited.

In the network row `database_bytes` is the size of the whole active database (all tables, including the global ones that no website row contains, `Support\DatabaseSize::totalBytes()`); in a website row it is the footprint of that website's tables.

#### Known limits of the metric history

Read the statistics with these limits in mind; none of them is a measurement error that a single run could correct:

* **Resolution:** one statistic per statistics cycle (**Settings > Monitoring > Dashboard metrics**, weekly by default). Changes between two statistics are not visible; a value is the state at the end of the dashboard run, not an average.
* **Net values:** page, post, media and user counts are the totals at snapshot time. Creating and deleting within one cycle cancel each other out. Page, post and media counts include every status except trash and auto-drafts, so drafts, pending and private entries count as well (`MetricsImplementationService::countContentItems()`). `user_count` is the number of users with a role on the website (`count_users()`). The per-website values come from the website metrics cache and can be up to `Config::DETAIL_CACHE_TTL` (15 minutes) older than `recorded_at`.
* **Unknown is stored as 0:** the count columns are not nullable. A count that could not be determined is stored as 0, e.g. `plugin_count` while the plugin and theme usage index is not complete (`PluginThemeUsageMetricsService::getPluginCountForSite()`). A drop to 0 can therefore be a missing measurement. The byte columns are nullable and use `NULL` for unavailable values.
* **`theme_count` in website rows** stores the number of themes installed in the whole installation, the same value for every website. It says nothing about a single website; use the network row instead.
* **Method change in `space_used_bytes`:** the value comes from the storage analysis while the website is assigned to one and has a result, otherwise from WordPress (`get_space_used()`, `SiteSpaceUsageService`). The source is not stored per row, so a jump can be a change of method rather than growth.
* **Database sizes** come from `information_schema.tables` (`data_length + index_length`). For InnoDB these are estimates that the server updates with a delay (`information_schema_stats_expiry`, shown under **Environment**); free space inside tables is included.
* **New columns** have values only from the schema version that introduced them (`space_used_bytes` schema 10, network storage and installed counts schema 12); older rows hold `NULL` or 0.

Nullable counts, `NULL` instead of the website `theme_count` and a stored `space_used_bytes` source are planned; until they ship, evaluations must apply these limits themselves.

The shortcode and block phases share a generation, but their findings, cursors and counters remain in their own tables. Findings and checkpoints commit in one transaction. Publication replaces the retained completed generation atomically; a failed publication retains the previous result. Old generations are marked obsolete and removed in bounded batches. Removing a website's analysis marks every generation of that analysis obsolete immediately, hides it from all result views and schedules the same bounded deletion. Status and scheduling options remain small. Monitoring reads only the completed summary, never the findings. Detail views query at most 50 findings plus one continuation probe, applying filtering and sorting in SQL. Grouped locations describe the current page only.

Checkpoints expire explicitly after 24 hours of inactivity; media-index runs have a seven-day expiry. No running analysis depends on an evictable transient. Storage states are limited to 1 MiB; each content checkpoint row to 8 KiB. Findings have an 8-KiB row limit, a 256-KiB pending-buffer limit, and a 4-MiB cumulative payload budget **per phase**, plus the configurable entry limit `monitoring_shortcode_block_result_entry_limit` (default 1,000, range 100–5,000 per website and type). A shortcode finding is one occurrence; a block finding is one block type in one post with its `occurrences` count. When the entry limit is reached, the first affected post is recorded once and further findings are only counted (`<kind>_limit_omitted` in the summary). Post content is size-gated in SQL at the configured input size (`monitoring_shortcode_block_analysis_value_max_kilobytes`, default 256 KiB). Only `post_content` of posts and pages is read; post metadata is not analysed. Display strings are bounded before persistence; truncation or omitted input is explicitly reported as incomplete results.

Schema version: network option `rrze_msm_analysis_schema` (currently 12). MySQL connection-scoped named locks serialize schema creation.

Maintenance hook `rrze_msm_analysis_maintenance` runs on the network's main site, first after one minute and then hourly. Continuations with `[true]` run after at least one minute while work remains. It handles at most ten expired runs per invocation, deleting at most 250 child rows per table/run before deleting an empty run. Website deletion marks its runs obsolete. The existing full-data cleanup also removes central data in network-scoped batches. Completed current content results have no expiry; the last successful result is retained until a replacement or explicit cleanup.

Network deactivation removes every plugin-owned Cron hook but keeps the central tables.

### Plugin deletion

WordPress plugin deletion runs `uninstall.php`, which calls `Uninstaller::run()`. Each step is one query, independent of the number of websites:

| Removed | Where |
| --- | --- |
| All 14 central tables `rrze_msm_analysis_*` | own tables |
| Main settings `rrze-multisite-manager` and every network option and site transient starting with `rrze_msm_` or `rrze_multisite_manager_`, in all networks (schema marker, scheduler, queue, lock, status and cache options, dashboard views, full-cleanup state) | `sitemeta` |
| Site meta with these prefixes: monitoring values and history, operational status, detail cache version | `blogmeta` |
| User meta with these prefixes (widget order) | `usermeta` |

Deliberately kept:

* **Manual website status records** (`Config::UNINSTALL_RETAINED_SITE_META`): archived/deleted/spam since, status note, editing user and the monitoring note. They document manual decisions about websites and stay as an operating record.
* **Options in the options table of each website** (storage-analysis results and states, registered image sizes, scheduler status, MSM transients). Removing them would take one query per website, which plugin deletion must not do synchronously in large networks. Run **Delete MSM analysis and metrics data** in the settings before deleting the plugin; it removes them in bounded Cron batches.
* Data of other plugins that MSM only reads (e.g. login times in user meta) and the browser cookies for colour mode and widget widths.

The result (rows per area) is logged through `rrze.log.info`; a failed step through `rrze.log.error`.

The plugin never flushes unrelated cache contents.

![Central analysis storage lifecycle](analysis-storage-lifecycle.svg)

## Storage analysis

| Element | Name |
| --- | --- |
| Individual-analysis hook | `rrze_msm_run_site_storage_analysis` |
| Small collective-batch hook | `rrze_msm_run_site_storage_analysis_batch` |
| Medium collective-batch hook | `rrze_msm_run_site_storage_analysis_medium_batch` |
| Large collective-batch hook | `rrze_msm_run_site_storage_analysis_large_batch` |
| Slice-continuation hook | `rrze_msm_continue_storage_analysis` |
| Central FIFO queue | Network option `rrze_msm_storage_analysis_continuation_queue`, site IDs mapped to run IDs |
| Frequency migration | `rrze_msm_reschedule_storage_analysis_frequency` |
| Obsolete removal hook | `rrze_msm_remove_storage_analysis_tasks` |
| Small-batch continuation argument | `['rrze_msm_storage_analysis_batch' => true]` |
| Medium-batch continuation argument | `['rrze_msm_storage_analysis_medium_batch' => true]` |
| Large-batch continuation argument | `['rrze_msm_storage_analysis_large_batch' => true]` |
| Site lock | `rrze_msm_storage_analysis_lock_<site-id>` |
| Registered image sizes per website | Site option `rrze_msm_registered_image_sizes` (slugs, since 1.4.15-44 also width/height/crop per size, theme, time; autoloaded, written on `admin_init` and in individual runs only when changed) |
| Small/medium/large collective-batch locks | `rrze_msm_storage_analysis_batch_lock`, `rrze_msm_storage_analysis_medium_batch_lock`, `rrze_msm_storage_analysis_large_batch_lock` |
| Network-wide execution slots | `rrze_msm_storage_analysis_run_slots` |
| Lock for slot/queue updates | Non-autoloaded main-site option `rrze_msm_storage_analysis_run_slots_lock`; token and 60-second lease |

![Storage analysis scheduler flow](storage-analysis-scheduler-flow.svg)

Assignment modes are `small-batch`, `medium-batch`, `large-batch`, and `site`. The three shared batches have separate central Cron hooks, site lists and a persistent queue. At the start of each batch pass, its eligible sites are shuffled once. The resulting order is retained in the queue until the pass completes: one website completes file index, orphan scan and media metadata before the next website starts. A successful completed run is assigned by media count **or** active runtime: exceeding either small threshold moves it to medium, exceeding either medium threshold moves it to large, and exceeding either large threshold moves it to an individual task. Assignment and progress data are network options, including `rrze_msm_storage_analysis_assignments`, the three `*_batch_site_ids` options, the three `*_batch_queue` options, `rrze_msm_storage_analysis_schedule_initialization_state`, and `rrze_msm_storage_analysis_frequency_reschedule_state`. The persistent result is a non-autoloaded site option in `rrze_msm_site_storage_analysis_result`; summary metadata is in `rrze_msm_site_storage_analysis_result_meta`. Both storage and media-metadata results have a hard serialized 2-MiB cap; summary metadata has a 16-KiB cap. All variable lists and strings are compacted before serialization, failures are reported and legacy oversized values are replaced through size-gated SQL reads.

Storage runtime key strings remain internal adapter identifiers: `rrze_msm_site_storage_analysis_base_state_resumable_v2_<site-id>`, `rrze_msm_site_storage_analysis_orphan_state_resumable_v2_<site-id>`, and `rrze_msm_site_storage_attachment_index_bucket_resumable_v2_<site-id>_<hex-bucket>`. They are **not transient storage locations**. `StorageRuntimeStore` maps them to the central run slots `storage_base`, `storage_orphan`, and `storage_media`; media metadata uses `storage_metadata`. Detail-cache invalidation does not lose progress. Base state holds bounded attachment/index/statistics cursors, directory cursors, accumulated statistics and the selected page/segment-write limits. Referenced attachment IDs live in media-index segments, not in an ever-growing checkpoint array.

A scheduled slice keeps processing until its soft time budget (60 seconds in shared batches and individual tasks, until 1.4.15-49 20 seconds in shared batches; `Config::STORAGE_ANALYSIS_*_REQUEST_BUDGET_SECONDS`, until 1.4.15-36 five seconds; `set_time_limit` is extended by one minute beyond it) or memory budget is reached. A 1,000-step emergency cap prevents a faulty step from looping indefinitely; the ordinary stop is the time or memory budget. The incremental PHP memory budget is 32 MiB, with at least 16 MiB below 70% of PHP's configured memory limit. Central index reads/writes do not prime the WordPress object cache. The scanner keeps only its bounded in-process bucket cache. Blocking calls may exceed the soft budget. Site, batch and execution-slot leases last 120 seconds; the slot/queue mutex uses the unique main-site `wp_options.option_name` index and a token to protect release.

The first batch of a slice runs even when reserving the next Cron event consumes the soft time budget. The scheduler emits `rrze.log.info` diagnostics with `event`, `site_id`, and `run_id`: `dispatched`, `slice_started`, `next_slice_reserved`, sampled `batch_started`/`batch_completed`, and `slice_yielded`. Batch samples are logged for the first and every sixteenth step, plus phase completion; the yielded event contains the final progress. A `batch_started` without `batch_completed` narrows a stalled run to the scanner or a fatal interruption. Completed base batches include the last attachment ID and pending index-bucket count in `progress`; no file paths or URLs are logged. These continuation diagnostics are fine-grained debugging output: they are emitted only when **Logging** and **Fine-grained debugging** are both enabled (see [Settings](settings.md#logging)).

Since 1.4.15-48 every slice also ends with one `rrze.log.info` entry "Speicherplatzanalyse-Teilstück beendet" whenever **Logging** is enabled (no fine-grained debugging needed). Its context names `reason` — `completed` (run finished), `time_budget` (soft budget of `Config::STORAGE_ANALYSIS_BATCH_REQUEST_BUDGET_SECONDS` or `…_INDIVIDUAL_…` reached), `memory_budget` (request memory brake), `batch_limit` (emergency cap of 1,000 steps) or `capacity_wait` (worker or reservation busy; `detail` carries the reason) — plus `phase`, `elapsed_seconds`, `budget_seconds`, `batches_processed` and `memory_growth_mb`. It shows why a website needed several Cron starts.

Memory brake: a slice yields once its allocated memory (`memory_get_usage(true)`) plus a margin of `Config::STORAGE_ANALYSIS_SLICE_MEMORY_MARGIN_MB` (16 MB) exceeds the baseline at slice start plus `Config::STORAGE_ANALYSIS_SLICE_MEMORY_GROWTH_MB` (256 MB), or 70 % of `memory_limit`. With `memory_limit` -1 in the Cron CLI the growth cap is the only bound. Until 1.4.15-48 the cap was 32 MB, so medium-batch slices stopped after about 18 MB growth and 4 s (`memory_budget` in the log of 15.12.2026) and needed one Cron start each.

Batch numbers in those diagnostics start again at one for each Cron slice. The monitoring table displays the last indexed attachment ID and outstanding index-segment count while the file index is active. A stable attachment ID is expected while segments from the current attachment page are being written; the pending count should fall before the next attachment page is read.

The scheduler status stores `run_id`, `run_phase` and `active_duration_seconds`. The configured profile-specific runtime limit counts active processing, not waiting between Cron requests; a seven-day wall-clock limit also bounds abandoned runs. Individual tasks permit a configured limit up to twelve hours. Index segments use a seven-day TTL; base/orphan state and idle index reservations expire after 24 hours. Expired reservations delete their segments without loading payloads. Completion, handled errors and explicit aborts clear temporary state. The next event is reserved before processing, and queue items remain until completion, so an interrupted PHP process does not silently lose its continuation. Recovery of a run without completion marker (`recoverInterruptedRun()`, also triggered by the monitoring page) finishes it from saved results only when `metadata_pending` is empty; base and orphan results already exist during the metadata phase. Continuation queue entries are checked against the current run ID and assignment before executing; task removal also removes the continuation hook and queue. A brief mutex collision retries through the existing individual/targeted collective Cron path instead of discarding saved progress.

Resource contention is recorded on the scheduler status without marking a phase as started before a successful slice. The capacity message names the site IDs holding network-wide temporary-index reservations. An individual assignment retries through a single event on its own site after about one minute, without occupying the central continuation queue; Monitoring displays that retry timestamp. A successful retry clears the waiting reason. If contention persists for more than 24 hours, the run stops with an explicit final error instead of continuing to promise a retry.
Scheduler updates retain the run identity.
The storage monitoring row shows the current wait reason and the next scheduled continuation or individual retry. A site waiting behind other sites in an active small, medium or large shared batch is labelled **Current shared batch** instead of showing only the later regular cycle; that regular timestamp remains visible as the next regular cycle. A paused maintenance or schedule migration reschedules the continuation after one minute.

The per-type storage/index reservation limit is fixed at `Config::STORAGE_ANALYSIS_CONCURRENT_RUNS` (four) since 1.4.15-36; a value saved by the former setting `monitoring_storage_analysis_max_concurrent_runs` is ignored, and reservations in slots up to eight are still cleaned up. All actually executing storage slices additionally share `monitoring_max_concurrent_workers` (Monitoring > General) with the other analysis types, including metadata requests. The central continuation queue processes one website per invocation. Runtime helpers retain their old method signatures for compatibility, but the cache-version argument no longer changes active state keys. Legacy `rrze_msm_site_storage_analysis_v3_<cache-version>_<site-id>` result caches and `rrze_msm_site_storage_attachment_index_v2_<cache-version>_<site-id>` monolithic indexes are only relevant to compatibility cleanup.

Resource reservations use non-autoloaded main-site options `rrze_msm_storage_resource_slot_0` through `_7`, guarded by the connection-owned `rrze_msm_storage_resource_mutex` lock. Limits are 32 MiB per temporary index, 128 KiB per segment and 1 MiB per state. The active worker options are `rrze_msm_storage_worker_0` through `_7`. Tokens, host and PID prevent expiry alone from overbooking a still-blocked worker. Only verified stopped local processes or a reused non-threaded current PID without a live token can be reclaimed. Unverifiable remote/stale reservations fail closed and log once after 24 hours; operator verification is required before clearing them.

Hook `rrze_msm_storage_resource_maintenance` is registered on load but first scheduled hourly after explicit analysis activity. It deletes only owned runtime values/timeout keys in the current network, selecting at most 250 timeout keys per invocation without loading payloads. It also size-checks and repairs the three derived result options for at most 25 sites per invocation. Cursor `rrze_msm_storage_resource_maintenance_offset` tracks traversal; argument `[true]` schedules bounded continuations after at least 60 seconds. Old runtime formats are removed regardless of their old TTL; expired current-format values are removed even with an external object cache. Completed bounded results remain available. See [Storage analysis](storage-analysis.md) for caps, legacy reanalysis and operational limits.

## Shortcode and block analysis

| Element | Name |
| --- | --- |
| Individual-analysis hook | `rrze_msm_run_shortcode_block_analysis_site` |
| Collective-batch hook | `rrze_msm_run_shortcode_block_analysis_batch` |
| Legacy hook | `rrze_msm_run_shortcode_block_analysis` |
| Frequency migration | `rrze_msm_reschedule_shortcode_block_analysis_frequency` |
| Obsolete removal hook | `rrze_msm_remove_shortcode_block_analysis_tasks` |
| Recurring batch arguments | `['small-batch']`, `['medium-batch']`, `['large-batch']` |
| Batch continuation arguments | `['small-batch', true]`, `['medium-batch', true]`, `['large-batch', true]` |
| Site lock | `rrze_msm_shortcode_block_analysis_lock_<site-id>` |
| Batch locks | `rrze_msm_shortcode_block_analysis_batch_lock`, `..._medium_batch_lock`, `..._large_batch_lock` |

Scheduler data remains in network options, including `rrze_msm_shortcode_block_analysis_assignments`, the small/medium/large `*_batch_site_ids`, `*_batch_offset`, and `*_batch_lock` options, and `rrze_msm_shortcode_block_analysis_schedule_initialization_state`. All three batches use the same central hook with distinct Cron arguments and therefore retain independent recurring events and continuations. Small per-site status is stored in `rrze_msm_shortcode_block_analysis_status`. The old result/state options and state transient are removed on upgrade. See [Central analysis tables](#central-analysis-tables) for new persistence and limits.

Assignment modes are `small-batch`, `medium-batch`, `large-batch`, and `site`. Before a completed result exists, classification uses the combined post/page count. Afterwards it takes the more expensive class from count and accumulated active runtime. Default count boundaries are 100, 1,000, and 5,000; default runtime boundaries are 3, 15, and 60 seconds. Exceeding the large boundary creates an individual schedule. Existing legacy `batch` assignments and argument-less batch events remain readable as the small batch and are rewritten during normal rescheduling.

A collective-batch site gets at most twelve content sub-batches and 20 seconds per Cron request; an individual site gets at most twenty sub-batches and 60 seconds. Each checkpoint is persisted before reporting progress and scheduling the continuation. Missing continuations are recreated from durable state in the website's current assignment class. A run without progress for two hours fails explicitly. Interrupted or expired generations are never published.

## Admin AJAX and maintenance

Schedule initialisation and task removal are browser-driven AJAX batches. The hooks are `wp_ajax_rrze_msm_start_analysis_schedule_initialization`, `wp_ajax_rrze_msm_run_analysis_schedule_initialization_batch`, `wp_ajax_rrze_msm_start_analysis_task_removal`, and `wp_ajax_rrze_msm_run_analysis_task_removal_batch`.

Task removal uses the respective state options `rrze_msm_storage_analysis_task_removal_state` and `rrze_msm_shortcode_block_analysis_task_removal_state`. `NetworkCronCleanupQueue` adds `mode = ajax`, `run_id`, and a 15-minute lease to AJAX runs. An abandoned browser run is then marked as abandoned and does not permanently block new regular analysis tasks.

The admin-post action `rrze_multisite_manager_delete_plugin_folder` deletes a plugin folder in the uploads directory (see [Storage analysis](storage-analysis.md#plugin-folders-in-the-uploads-directory)); its result is passed to the page in the network transient `rrze_msm_plugin_folder_notice_<user>_<site>` (5 minutes). All AJAX and admin-post actions check capability and nonce. New technical actions must retain both checks and store their state in network options when they operate network-wide.

## External communication

`MonitoringService` sends DNS and HTTP requests to site domains registered in the multisite. HTTP requests use the WordPress HTTP API without authentication. Target, timeout, and error behaviour are described in Availability monitoring. Depending on the target domain, request metadata can leave local infrastructure.

Reverse image search is a user-initiated browser action: the link to TinEye passes the publicly reachable image URL as a search parameter. The plugin does not make a server-side request to TinEye and uses no API credentials.

## Browser state and cookies

All browser-side state is set by `src/js/rrze-multisite-manager.js` and only holds display preferences of the signed-in user; none of it contains credentials, personal data of others or tracking identifiers. The plugin uses no `localStorage`.

Cookies (`Path=/`, `SameSite=Lax`, set and read only by the plugin's JavaScript and the admin pages):

| Cookie | Content | Purpose | Lifetime |
| --- | --- | --- | --- |
| `rrze_msm_color_mode` | `light` or `dark` | Admin colour mode of the Manager pages | 365 days |
| `rrze_msm_widget_order_<view>` | JSON list of widget IDs | Individual widget order for a dashboard view | 365 days |
| `rrze_msm_widget_widths_<view>` | JSON map widget ID → width | Individual widget widths for a dashboard view | 365 days |

`sessionStorage` (deleted by the browser when the tab is closed):

| Key | Content | Purpose |
| --- | --- | --- |
| `rrze-msm-table-state:<page>:<site_id>:<table id>` | JSON: current page, sort key and direction, rows per page, folder filter, upload author filter | Tables with `data-remember-state` (file and folder tables of the storage analysis, `FileTable`, `DistributionTab`, `MetadataTab`) show the same rows again after returning from the file details (`saveSiteTableState()`, `restoreSiteTableState()`). If storage is unavailable or full, the table starts on page 1. |

Cookie values contain no credentials. The widget order is stored only in the cookie, per browser. Older versions also wrote the user meta `rrze_msm_widget_orders`; it is no longer read or written, and uninstalling still removes it.

### Analysis persistence diagnostics

Persistence failures include an operation identifier and safe error category in the saved monitoring error. Examples are `shortcodes-entry-write`, `blocks-counts`, `source-postmeta-read`, `payload-decode`, and `checkpoint-write`. Categories distinguish missing columns/tables, SQL syntax, encoding/size errors, lock conflicts and invalid data. `rrze.log.error` receives these fields and a fingerprint before transaction rollback can clear the database error. SQL text, raw database errors and analysis payloads are not logged by this diagnostic path. A category of `validation-failed` means there was no database error text; it must not be interpreted as a confirmed SQL failure.

## Storage-analysis runtime summary

The dashboard widget for storage-analysis runtimes reads the network option `rrze_msm_storage_analysis_performance_runs` (`[site_id => ['t' => completed timestamp, 'd' => duration seconds]]`). Each completed run updates its website's entry under a short non-blocking lock (`storage_analysis_performance_runs`, up to five attempts); a sample that cannot be written is replaced by the next run. If the option does not exist yet (upgrade), the first summary request builds it once from the per-site status options. The summary is cached in the object cache for five minutes.
