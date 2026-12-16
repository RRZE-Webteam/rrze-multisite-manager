# Website overview

## Purpose

The Website overview lists network sites with their most recently known metrics and technical status information.

## Contents and filters

The page provides status views for active, archived, blocked, and marked-for-deletion sites, as well as technical states such as provisioning, missing DNS, or unavailability. Search filters by title or URL (at least three characters, `Config::SITE_TABLE_SEARCH_MIN_LENGTH`; search functions in `Widgets\SiteOverviewWidget`).

The table shows, among other things, site, registration, last activity, administrator, role and content counts, storage use, and quick actions. The exact columns can vary by view and permission.

## Actions

Links from a row lead to Website details, WordPress network administration, and appropriate analysis pages. Status changes and network-wide management actions are limited to super admins.

## Data state

The overview uses dashboard metrics. It is therefore an aggregated snapshot, not a live query of every individual site. Its stored counters, content totals and storage values come from the current rows in `rrze_msm_analysis_dashboard_metrics`; names, URLs, quotas and technical-status enrichment remain runtime presentation data. The dashboard or Monitoring shows the refresh timestamp and progress.

## Implementation

`Dashboard::renderSiteOverviewPage()` renders `templates/site-overview-page.php` using `site_overview` from the dashboard record. `MonitoringService` persists technical-status enrichment as site meta; [Runtime state and scheduler](runtime-state.md#availability-monitoring) lists these keys completely. The table is the server-sorted and server-paginated site table of the dashboard (`SiteOverviewWidget::renderSiteOverviewTable()`, or `renderOperationalStatusSiteTable()` for the technical-state tabs provisioning, missing DNS and unreachable); sorting and paging reload the page with URL parameters but only re-sort the stored `site_overview` list and never recalculate the aggregate. Sort rules are described in [Dashboard](dashboard.md#usage).

The website search field (`MetricsService::searchSites()`) searches domain and path in `wp_blogs` by SQL and names and home URLs in the stored dashboard record. It reads no website options. Websites created after the last dashboard metrics run are found by domain or path until the next run.
