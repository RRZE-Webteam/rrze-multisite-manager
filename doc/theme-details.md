# Theme details

## Purpose

The **Theme details** page describes one theme and its use in the network.

## Contents

It shows metadata such as name, version, author, description, and screenshot, as well as the sites that use the theme. For block themes, the detail view can link to the Site Editor of the respective site.

The configured default theme is determined live from `rrze_settings.general.default_theme` with `WP_DEFAULT_THEME` as fallback and is marked accordingly. The Multisite Manager does not offer network deactivation or deletion actions for this theme.

The list of websites using the theme comes from the central theme-usage index. It never scans every website live. Before the first completed index run, the detail page links to Monitoring, where the index task can be started.

The website list is paginated and sorted on the server like the plugin detail page (`rrze_msm_<table>_sort`, `rrze_msm_<table>_order`). Its rows are rebuilt on every request from the indexed site IDs and the stored dashboard rows; the detail cache holds only the theme metadata.

A search field above the website list filters the websites by domain (URL) or title, ignoring case; terms shorter than three characters (`Config::SITE_TABLE_SEARCH_MIN_LENGTH`) are ignored. The search runs on the server before sorting and pagination, so it covers all websites of the theme, not only the current page. The term is kept in the query parameter `rrze_msm_theme-details-sites_search`; sort order and rows per page stay, a new search starts on page 1, and "Reset search" removes the term. The field at the top of the page ("Search theme") is a different function: it opens another theme.

The table and its search belong to `Widgets\SiteOverviewWidget::renderSiteOverviewTable()` (option `search`). The plugin detail page uses the same table without search; the website overview page uses the same search functions with its own parameter `site_overview_search`.
