# Monitoring

## Purpose

The **Monitoring** page is the central operations interface for dashboard metrics, plugin/theme usage indexing, availability checks, storage analyses, shortcode/block analyses, and maintenance tools. It is visible only to super admins.

## Tabs

### Network-wide

Displays dashboard metrics, plugin/theme usage indexing and site availability monitoring. The usage index is a separate bounded process, runs twice weekly by default, and is the only source for website lists on plugin and theme detail pages. Once it has completed, local plugin activation/deactivation and theme changes update the affected website's rows immediately. The processes can be scheduled, started, reset, or removed. A running usage-index pass can additionally be cancelled (**Cancel**, **Cancel and restart**); the last completely published index remains in use. Status pills consistently mean:

* **Not scheduled** in grey: no next run, regardless of whether a result already exists.
* **Scheduled** in yellow/orange: no result yet, but a future run is scheduled.
* **OK** in green: a result exists and a future run is scheduled.

While a process is running, its own duration is not known yet. The **Duration** column then shows the duration of the last completed run with the suffix **(last run)**, so that the remaining time can be estimated (`Settings::formatNetworkProcessDuration()`). This applies to dashboard metrics, dashboard metric statistics and availability monitoring; without a completed run the column shows `-`. The plugin/theme usage index records no duration.

Availability checks use DNS and HTTP checks. HTTP timeouts and the request time budget are bounded. DNS calls are no longer started when fewer than five seconds remain in the batch budget; [Runtime state and scheduler](runtime-state.md#server-operation-dns-timeouts) describes the unavoidable server-side resolver configuration.

Dashboard metric batches keep only bounded partial results until a separate composition task publishes the completed cache record. Once the site loop is at 100 percent, the row changes to **Composition pending** and states that all individual sites are complete; the next-run column names the composition or its watchdog check. The composition task has a connection-owned lock and watchdog; the watchdog cannot evict a still-running worker. A failed composition is shown as a stale process state and must be reset before a new run can start. Completed cache data displays complete progress even though the transient batch offset has already been cleared. The separate **Dashboard metric statistics** task copies current snapshot rows into the history at the configured daily, weekly, or monthly cadence; it never recalculates sites.

### Storage analyses

Displays scheduled individual tasks and collective batches for storage analyses. Sites without scheduling are shown as a separate table only when such sites exist. Bulk actions can create or remove scheduled analyses for selected sites. Storage scheduling follows the WordPress site status only; a DNS, HTTP, or operational-monitoring value does not exclude an otherwise active site because the analysis works against its local database and uploads directory.

The phase columns (**File index**, **Orphans**, **Metadata**) show when each completed phase finished; a running or planned phase shows only its icon. Their tooltip names start and end, unless both fall into the same minute. The same applies to the phase columns of the shortcode/block table. While the file index is built, its progress ("Attachment ID …; … index segments pending") is shown below the status pill. The column **Media** after **Last completed** shows the number of media library entries (attachments) counted after the last completed run, the number the media thresholds of the shared batches compare. It is stored as `assignment_media_count` in the run status of the website when the assignment is checked, so the table counts nothing itself; "-" until a run has recorded it (runs before 1.4.15-46). While a collective batch runs, the **Next run** column shows **Running** only for the website in progress, **In this batch run** for websites still queued and **Not yet set** for websites already finished; their next date is set when the batch has finished. Websites still queued, and websites whose run is due but not yet started by Cron (**Waiting for cron** in **Next run**), show the status **Waiting** instead of **OK**; the queue head whose predecessor has finished shows the note that it starts with the next Cron request of the batch. While a website's run is active, transient wait messages (central lock busy, execution slots occupied, maintenance) are not shown below the **Running** status; they are retried automatically. A run still blocked after 24 hours ends with an error, which is shown.

### Shortcodes and blocks

This corresponds to the Storage analyses tab for shortcode/block analysis: scheduled tasks, three collective batches, individual tasks, status, start actions, and bulk actions are centrally managed. Initial assignment uses the combined post and page count. After the first successful run, active runtime can promote a website to a higher batch or an individual schedule. Content count and runtime never demote one another: the more expensive of both classifications wins.

While an analysis is being continued, a released request lock together with a queued one-time continuation is an expected handover state. Monitoring must not report this as an interruption. If no lock and no continuation remain, both individual and collective tasks recreate the appropriate continuation from the saved checkpoint and record a warning. After two hours without progress, the run fails explicitly. This prevents an isolated lost continuation from leaving a website permanently marked as running. The row shows the failed phase, its last checkpoint progress and the diagnostic message; the error log records the corresponding site, phase and post counters.

### MSM storage usage

Since 1.4.10 this is a section of the **System load** page ([System load](environment.md#msm-storage-usage)), no longer a Monitoring tab; the former tab URL (`monitoring_tab=database-usage`, labelled **Database usage** before 1.3.40-5) opens the first Monitoring tab. It shows the storage used by the Multisite Manager itself, not the state of the database server (see the diagnostics of [System load](environment.md) and the widget *Database configuration* for that). It shows the allocated data and index footprint of the central analysis tables. The three tables formerly shown at the bottom of the Network-wide, Storage analyses, and Shortcodes and blocks tabs are grouped here. The shared analysis-runs and checkpoints table appears in both relevant functional groups because it contains the working state for both storage and shortcode/block analyses. InnoDB row counts are estimates.

The section also lists the key/value footprint of MSM-owned network options, per-site options, and transient values and expiry rows. It scans only the plugin's `rrze_msm_*`, `rrze_multisite_manager_*`, and main settings-key prefixes and measures values in SQL without deserializing reports. This reveals persisted storage-analysis reports and bounded work state while excluding WordPress core and third-party data. The aggregation is cached for five minutes so opening the tab does not repeatedly issue one size query for every website. These byte counts exclude InnoDB allocation and index overhead, which remain visible in the central-table sections.

### Tools

Contains maintenance actions, such as removing obsolete local central Cron entries and cleaning up data. The full MSM data cleanup removes central analysis and dashboard-metric rows, all MSM-owned per-site options and local transient rows, and MSM network-transient rows. Network-wide plugin settings and the compact cleanup status remain. Extensive cleanups run as admin-AJAX batches. A cancellation leaves no permanent lock; stale run state is handled after expiry.

## Event links

For collective batches, links to WP Crontrol always point to the main network site because central collective events run there. Individual tasks link to the Cron context of their site.

## Technical execution

`Settings::renderMonitoringPage()` is exclusively a control and status interface. The actual runners are `MetricsImplementationService`, `PluginThemeUsageMetricsService`, `MonitoringService`, `StorageAnalysisSchedulerService`, and `ShortcodeBlockAnalysisSchedulerService`. The list of completed availability runs keeps the number configured as **Retained monitoring runs**; lowering it shortens the stored log on the next page load.

All recurring network processes are registered in the Cron context of the main site. Individual storage and shortcode/block analysis tasks, however, run in the Cron table of their respective site. Collective batches verify their execution context and move or remove central events incorrectly registered on a subsite. When an external Cron service executes due WordPress events, its configured cadence determines how closely a due event follows its scheduled timestamp.

[Runtime state and scheduler](runtime-state.md) completely lists the Cron hooks, schedule keys, continuation arguments, network options, locks, and TTLs. The page itself starts no hidden full scan while rendering.

## AJAX interfaces

The dialogs for schedule initialisation, task removal, and old central Cron cleanup call `admin-ajax.php`. Their registered hooks start with `wp_ajax_rrze_msm_`; they are protected by nonce and super-admin checks. Queue state is stored as network options and uses a 15-minute lease for browser-driven runs, so an abandoned dialog does not leave a permanent lock.

## Shared background capacity

Under **Settings > Monitoring > Background process capacity**, the network-wide limit defaults to three executing heavy processes and accepts values from 1 to 16. Storage, shortcode/block, plugin/theme usage index and dashboard/statistics processes share it; availability checks are not counted. The **Environment** page shows the configured limit, the slots occupied right now and the parallelism and postponements actually observed by the background runs. A full budget delays work; it does not discard its saved progress. This also limits shared storage batches, independently of their per-type storage reservation setting. See [Runtime state and scheduler](runtime-state.md#shared-background-capacity-and-atomic-locks) for scope, retries and rollout requirements.
