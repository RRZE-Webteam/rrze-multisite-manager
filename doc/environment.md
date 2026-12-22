# System load (formerly Environment)

## Purpose

The **System load** page (menu entry between *Monitoring* and *Settings*; called *Environment* until 1.4.10, slug and file names unchanged) shows the load and the operational diagnostics of the central WordPress multisite installation, and the storage the Multisite Manager itself uses. It is visible only to super admins.

## Contents

The page shows only what WordPress Site Health does not already list, or what only exists at network level:

**Overview**, **Network configuration**, **Cron on the main site**, **Database and locking** and **PHP-FPM pool of the web server** are no longer shown on this page: the dashboard view *System environment* shows them as the widgets *Multisite configuration*, *Database configuration* and *PHP-FPM pool* (see [Dashboard](dashboard.md)). The JSON export keeps all five sections unchanged (`export_only`), so exports stay comparable. The issues list above the tables names network storage at 90 % or more and the diagnostic findings (locks, database, PHP-FPM). Overdue Cron events are a state, not a measurement, and are shown only by the widgets *Multisite configuration* and *Overdue Cron events*.

* **Overview** (widget *Multisite configuration*): network name, URL and ID, WordPress and PHP version, total database size and the upload base directory of the main site. Site Health omits the database size and paths in multisite, so these stay here. The widget header links to the matching Site Health sections (including MU plugins and drop-ins) and to the dashboard views *Plugins*, *Themes* and *Websites*.
* **Network configuration** (widget *Multisite configuration*): installation type, registration, storage quota per website, upload check, maximum upload size, allowed plugin activation, user creation, forced admin SSL, file editing and file modifications.
* **Update and maintenance status** (available core, plugin and theme updates, `AUTOMATIC_UPDATER_DISABLED`) is not shown on the page: available updates appear on the network *Updates* screen. The section stays in the JSON export (`export_only`). `DISABLE_WP_CRON` is listed in the Cron section.
* **Plugin and theme inventory** and **network metrics** are not shown on the page, because the dashboard widgets show the same figures (summary, plugin key figures, inactive plugins and themes, website status, network storage). Both sections stay in the JSON export (`export_only`), so exports remain comparable with earlier measurements.
* Operational diagnostics for database locks, background processing and Cron, and the measurement during operation (see below).

Server and PHP limits, locale, time zone, `WP_DEBUG` and the other WordPress constants, paths, media handling and file-system permissions are no longer repeated. The **Overview** and **Database and locking** sections link to the matching section of the Info tab of Site Health on the main site instead.

The page is read-only. It changes no settings and starts no analysis.

## Direct links into Site Health

Site Health renders the sections of its Info tab as collapsed accordions without an anchor that opens them. `Support/SiteHealthLinks` therefore builds links to `site-health.php?tab=debug&rrze-msm-section=<key>` on the main site. On that screen it adds a small inline script that, on window load, opens exactly that section, scrolls to it and moves the focus to its heading button. Valid keys are those of `WP_Debug_Data::debug_data()` that exist in multisite (`wp-core`, `wp-dropins`, `wp-active-theme`, `wp-mu-plugins`, `wp-plugins-active`, `wp-media`, `wp-server`, `wp-database`, `wp-constants`, `wp-filesystem`); other values are ignored. The links are shown only to users with `view_site_health_checks`, which core grants only to super admins in multisite. If core changes the accordion markup, the link still opens the Info tab, just without expanding the section.

## MSM storage usage

The section **MSM storage usage** (`Settings::renderMsmStorageUsageSection()`, anchor `#rrze-msm-storage-usage`) was the Monitoring tab of the same name until 1.4.10. It lists the live MSM workers, the data and index size of the central analysis tables (dashboard metrics, storage analysis, shortcode and block analysis) and the options and transients of the MSM, see [Monitoring](monitoring.md#msm-storage-usage). The former tab URL `monitoring_tab=database-usage` now opens the first Monitoring tab.

## Operational diagnostics

These sections answer questions that can only be checked on the production system:

**Database and locking** (widget *Database configuration*) is read live in the request that renders it. It shows the server version, `DB_HOST`, the host name and server ID of the answering server, read-only state, Galera (`wsrep_on`, cluster size), an active `db.php` drop-in, whether two consecutive queries use the same connection ID, the persistent object cache, `max_connections`, `innodb_buffer_pool_size` and `information_schema_stats_expiry`. A named-lock check runs the same primitive as the background processes (`GET_LOCK`, ownership check via `IS_USED_LOCK = CONNECTION_ID()`, `RELEASE_LOCK`). The page also times the table count in `information_schema` and the per-website database size query that the dashboard collection runs once per website. Warnings are shown for a failed lock check, a Galera cluster with more than one node, changing connection IDs and an active database drop-in.

**Background processing** is written by the background runs themselves, because the external Cron script usually runs with a different PHP runtime (for example CLI with other `memory_limit` and `max_execution_time`) than the admin request that renders this page. `Support/WorkerRuntimeStats` stores the bounded network option `rrze_msm_worker_runtime_stats`: admitted runs and runs postponed because all execution slots were occupied, the highest number of simultaneously occupied slots, up to ten runtime contexts (host name, PHP SAPI, PHP version, limits, last run) and up to 40 hooks with run count, postponements, average and maximum duration and peak memory. The peak memory belongs to the run itself: when a worker slot is taken, `WorkerRuntimeStats::startMeasurement()` resets the peak of the process (`memory_reset_peak_usage()`, PHP 8.2 and later), and the completion stores it as `hook_max_memory`. Before 1.4.9 (or below PHP 8.2) only the peak of the whole Cron process was available (`max_memory`), so nearly every hook showed the same high value; such entries stay and are labelled "peak memory of the Cron process" until the hook records a per-run value. This is display only; nothing in the plugin is steered by it. Recording happens when a worker slot is released or refused; it uses its own non-blocking lock and drops a sample instead of waiting. The section also shows the configured worker limit and the slots occupied right now.

**Cron on the main site** (part of the widget *Multisite configuration*; `ALTERNATE_WP_CRON` only when active, row flag `page_hidden`) shows `DISABLE_WP_CRON`, `ALTERNATE_WP_CRON`, `WP_CRON_LOCK_TIMEOUT`, the number of scheduled events of the main site and how many are overdue by more than five minutes. Individual website analyses run in each website's own Cron table and are not counted here.

Interpretation: if no run was ever postponed and the highest parallelism stays at 1, the Cron script executes the heavy work serially and the worker limit never applies. Postponements show that the limit actively throttles. Duration and peak memory per hook support operational performance measurements. Keep actual measurements and infrastructure details in private operational records outside version control.

**Lock routing with database drop-ins.** HyperDB and LudicrousDB send `SELECT` statements to read servers. Named-lock statements (`GET_LOCK`, `IS_USED_LOCK`, `RELEASE_LOCK`) are `SELECT` statements but only work on one server and one connection. `Support/AtomicLock::query()` therefore sets the drop-in's send-reads-to-masters flag (`$wpdb->srtm`) for each lock statement and restores it afterwards; worker slots, process locks and the schema and upgrade locks of `AnalysisLifecycle` all use it. The section **Database and locking** shows the read and write servers configured in the drop-in (host names only) and how lock statements are routed. A warning appears only when replicas exist and the drop-in offers no such flag. Note that the other values of that section (answering host, connection ID) are ordinary reads and may come from a replica.

## Measurement during operation

The following sections support the measurement of the effect of background analyses on editorial work (Todo, item 3). They complement, but do not replace, the server's own slow query log and PHP-FPM status page.

**Database load** (`SHOW GLOBAL STATUS` / `SHOW VARIABLES`, read live): `slow_query_log`, `long_query_time`, `log_queries_not_using_indexes`, server uptime, `Questions` and `Slow_queries` since the server start, open and running connections (`Threads_connected`, `Threads_running`), `Max_used_connections` against `max_connections`, `Created_tmp_disk_tables` and `Aborted_connects`. These are cumulative counters: comparing two downloads taken before and after an analysis period shows the change in between.

**PHP-FPM pool of the web server** (widget *PHP-FPM pool*; `fpm_get_status()`, read live when the request runs under PHP-FPM): pool, process manager, active/idle/total processes, highest number of active processes, how often `pm.max_children` was reached, current and highest listen queue, slow requests and accepted connections. The per-process list is not shown or exported because it contains request URIs. The external Cron script runs in the CLI and is not part of this pool.

**Response times of editorial requests** (`Support/ResponseTimeSampler`): off by default, started on this page for 1, 3 or 7 days and stopped automatically (`rrze_msm_response_sampling`). While active, the following requests of posts and pages are measured on `shutdown` from `REQUEST_TIME_FLOAT`: opening the editor (`post.php`/`post-new.php`), saving (REST `POST/PUT/PATCH /wp/v2/posts|pages[/<id>]`, classic `post.php` POST), autosaving (`…/autosaves`) and media uploads (REST `POST /wp/v2/media`, `async-upload.php`, `media-new.php`). Each sample records the duration, the number of database queries, peak memory, the occupied analysis execution slots, the PHP-FPM pool state and `Threads_running`. Aggregation in `rrze_msm_response_time_stats` is split by request type and by whether at least one analysis slot was occupied: count, average, maximum, average queries and a histogram (bounds 250/500/1,000/2,000/5,000 ms) from which the 95 % bound is shown; the last 100 samples are kept for the download. The duration is measured before the additional diagnostic queries. Other requests do not read the sampling state. Writing uses a non-blocking lock and drops a sample instead of waiting.

**Database round trip** (`Support/DatabaseLatencyProbe`): runs only when the button is clicked. The request sends 20 × `SELECT 1` through `$wpdb`, i.e. the same path as all WordPress queries including a database drop-in, and stores median, mean, minimum, maximum and failed queries together with the host name of the answering web node, its PHP SAPI and version and `DB_HOST` in the network option `rrze_msm_db_latency_probes` (last 20 runs, newest first). Because the statement reads no table, the values are essentially the round trip between web node and database server plus the overhead of `$wpdb`. Behind a load balancer each click may land on another node; repeat the measurement to compare nodes. Comparing the result with the wall time per query of the response-time sampling shows whether slow editorial requests are caused by the round trip.

**Download all values (JSON)** (super admins only) contains infrastructure details: `DB_HOST`, host names and server IDs of web nodes and database servers and PHP-FPM pool settings. It contains no passwords, no database user and no request URIs. Treat the file as internal and do not attach it to public tickets. It exports every section of the page, the warnings and the raw values (database status and variables, PHP-FPM status without process list, worker statistics, occupied slots, sampling state, response-time statistics and the round-trip measurements) for later analysis.

## Implementation

`Dashboard::renderEnvironmentOverviewPage()` uses `EnvironmentMetricsService`. Network values are read with `get_site_option()`; site-specific values are not obtained through a network-wide loop when the page loads. The table is therefore a central-environment inventory even for large networks.

## Usage

Use Environment primarily for troubleshooting and aligning operational parameters. Configuration values controlled by WordPress or the server environment are not changed in Multisite Manager itself.
