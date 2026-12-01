# Dashboard

## Purpose

The Dashboard is the central, configurable overview of the Multisite Manager. It combines the most recently calculated network metrics in widgets and avoids a full analysis on every page load.

## Contents

Depending on the selected view, widgets are available for site status, operational status, storage consumption, current issues, new monitoring notices, theme and plugin usage, and inactive or recently changed sites.

Editor usage follows RRZE Settings. If the Block Editor is configured as the network-wide default editor, a notice links to RRZE Settings instead of showing a pie chart because all sites use the same editor.

## Usage

* Widgets can be moved within a view. Their order is stored per user and view in the browser.
* Super admins manage views and their visible widgets under **Settings > Views**. System-view names stay fixed, but their widget selection is stored exactly as saved; only **All widgets** is intentionally immutable.
* Table widgets sort and paginate only their currently visible entries in the browser.
* The page displays the time of the latest metrics run and the progress of a running refresh.

## Data refresh

Dashboard metrics are calculated centrally on the network's main site in the background. A run processes sites in batches. Each batch writes an independent, bounded intermediate result; a separate composition task merges all intermediate results and writes one complete record to the network cache only after every batch has completed. The intermediate results are then removed. The previous complete record remains visible while a refresh is running.

The composition task has its own expiring lock and watchdog. A new metrics run is held back while collection or composition is pending. The Monitoring row reports the separate composition phase after all sites reach 100 percent and names its next Cron step, so this expected interval is not mistaken for a stalled site loop. Successful and finally failed runs remove their own one-time composition/watchdog events. If composition repeatedly fails, the run is marked as failed and is visible in Monitoring, where it can be reset. This prevents a crashed final task from leaving a permanent lock or allowing overlapping runs.

After a complete run, the dashboard also writes one current snapshot per website and one network summary into the central metrics table. These rows are deliberately separate from the dashboard cache. A second scheduled job copies the current rows as immutable `statistic` rows daily, weekly, or monthly; the default is weekly. It can be disabled without deleting existing statistics. The current rows remain in place, while statistics are retained only at the selected cadence. The snapshot includes active plugins, installed themes, users, pages, posts, media, custom post types, measured media storage, the used storage space (`space_used_bytes`), and website-specific database-table storage.

The **Network storage usage** widget and the network storage totals (summary widget, Environment page) are based on one value per website that the dashboard metric run records (`MetricsImplementationService::formatDashboardRefreshSite()` with `Metrics\SiteSpaceUsageService`). The storage analysis alone would leave out every website not assigned to it. Sources, in this order:

1. **Storage analysis:** If the website has a completed storage analysis (`actual_bytes` in `rrze_msm_site_storage_analysis_result_meta`) and is still assigned to the scheduled storage analysis (`StorageAnalysisSchedulerService::getSiteAssignmentMode()` is not `unassigned`, i.e. a batch or individual task is scheduled), this measured value is used and nothing is calculated. The stored result of a website that has been removed from the analysis is ignored, because it is no longer updated.
2. **WordPress:** Otherwise the value WordPress counts for the upload directory (`get_space_used()`): first the filter `pre_get_space_used`, then WordPress' transient `dirsize_cache`. If the cache is missing (WordPress clears it on every upload or deletion), the size is recalculated with WordPress' `get_dirsize()`, limited to 5 seconds per website (`SiteSpaceUsageService::DEFAULT_TIME_LIMIT_SECONDS`), which also refills the WordPress cache. A website that exceeds the limit counts as unknown; directory sizes already calculated remain cached, so the next run continues where this one stopped.

While any website is unknown, the widget shows only the used storage and no free capacity. The value is stored in the column `space_used_bytes` of the central metrics table (see [Runtime state](runtime-state.md)). The website overview and details keep their own storage display. The widget class builds the chart rows itself; the metric run only supplies per-website values and totals. Websites with a share above 5 % are shown individually, at most eight, each in its own colour of a fixed eight-colour categorical palette (validated for colour-vision deficiencies; colours follow the size order and never repeat). All other websites are combined into **Other websites (n)** in dark grey. Slices and legend run from large to small, including the combined row at its place by size; the free capacity follows last in light grey and is listed in the legend. The widget passes `aggregate_small_items => false` to `renderPieChart()`, so the shared renderer does not group a second time.

When the calculation logic changes, the cache detects its version change and schedules a new batch calculation. This avoids an expensive synchronous run in an admin request.

## Implementation

The entry point is `Dashboard::renderDashboardPage()`. Data comes from `MetricsService::getDashboardData()`; the facade delegates to `MetricsImplementationService`. Widget implementations are in `includes/Widgets/`, and templates are in `templates/widgets/`.

The **Websites** view enables the widgets **Monitoring storage analyses** and **Monitoring shortcodes and blocks** by default. They read only the persisted scheduler assignments and one list of active sites. They do not start a metrics run, inspect media files, or load per-site analysis results. The charts therefore distinguish planned small and medium storage batches, individual schedules, and unplanned sites; shortcode and block analysis distinguishes shared batches, individual schedules, and unplanned sites.

[Runtime state and scheduler](runtime-state.md#central-dashboard-metrics) lists dashboard persistence, Cron hooks, batches, and locks. The individual widget order is additionally stored as user meta `rrze_msm_widget_orders`; network view definitions are stored in the network option `rrze_multisite_manager_dashboard_views`.
