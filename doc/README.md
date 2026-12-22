# RRZE Multisite Manager documentation

This documentation describes the visible **Multisite Manager** menu pages from a developer perspective. It is intended for people responsible for operating, extending, or troubleshooting a large WordPress multisite network. It includes usage instructions only where they explain the technical workflow.

The shared reference for persistence, Cron hooks, batches, locks, and the central analysis-table schema is [Runtime state and scheduler](runtime-state.md); cookies and `sessionStorage` of the admin pages are listed under [Browser state and cookies](runtime-state.md#browser-state-and-cookies).

General requirements for development, builds, tests, and translations are in [Development](development.md).

[Integrations and external services](integrations.md) documents optional plugin support and third-party browser links. [Extension interface for subplugins](extension-api.md) describes the versioned hooks and classes that subplugins such as `rrze-msm-network` use instead of internal classes. [WordPress core hooks](wordpress-core-hooks.md) lists every core action and filter the plugin hooks into.

## Access model

The Manager may be visible to authorised web support users. Network-wide administrative functions for environment, monitoring, and settings remain limited to super admins. Individual analysis pages are also available in the dashboard of the respective site when the user has the required local permission.

## Menu placement

The plugin deliberately registers its own top-level menu instead of a submenu under *Settings* or *Network Admin → Settings*, as the RRZE plugin standard otherwise recommends. This placement only concerns super admins and authorised web support users; regular site administrators and editors of the network never see these menus.

| Where | Registration | Purpose |
| --- | --- | --- |
| Dashboard of the main site | `Dashboard::registerMenu()`, `add_menu_page()` with capability `rrze_multisite_manager_access` (configurable via `Config::getMenuSettings()`), position 99999 | The Manager itself with all pages listed below |
| Network Admin | `Dashboard::registerNetworkMenu()`, `add_menu_page()` with capability `manage_network_options`, position 99999 | Entry point for super admins; `renderNetworkRedirectPage()` only forwards to the Manager in the main site dashboard |
| Dashboard of each site, *Tools* | `add_management_page()` for *Storage Analysis* and *Shortcodes and Blocks* | Site-specific analysis results for local administrators and, while the network setting allows it, editors |

Reasons:

- **Application, not a settings page:** The Manager is a network administration tool with more than a dozen pages (overviews, details, monitoring, users, settings). Under *Settings* it would be misplaced and hard to find. Its own settings are one of its pages.
- **Access without super admin rights:** The Network Admin is only available to super admins. Authorised web support users receive the capability `rrze_multisite_manager_access` (users with the role `websupport` also `rrze_multisite_manager_request_analysis`, see [Storage analysis](storage-analysis.md)) and work in the dashboard of the main site. The Manager therefore lives there and is registered only on the main site (`is_main_site()`), not in every site dashboard.
- **Rights count on the main site:** `Dashboard::filterUserHasCap()` grants `rrze_multisite_manager_access` (and, for `websupport`, `rrze_multisite_manager_request_analysis`) only if the user holds `websupport`, `rrze_multisite_manager_read`, `rrze_websupport_read_multisite_manager` or `rrze_websupport_site_admin` **on the main site**. On another website the check is made once per user and request with `user_can_for_site()` against the main site. A capability that a role editor grants on a single website therefore does not open the Manager, which works on all websites (since 1.4.29-2).
- **Super admin functions:** Settings, deleting websites, cleanup runs, the system environment and the views management check `is_super_admin()` (`currentUserCanUseNetworkAdminFeatures()`) instead of a capability. This is deliberate: these functions change the whole network, and the network admin of WordPress is tied to super admins as well. A role editor cannot hand them out.
- **One entry point for super admins:** Super admins usually start in the Network Admin. The menu item there forwards to the same Manager instead of providing a second copy of the pages.
- **Position at the end:** Both entries use position 99999 so that they appear below all core and other plugin menus and do not displace them.
- **Local results stay local:** Analysis results of a single site are not part of the network-wide Manager menu for local administrators. They appear under *Tools* in the respective site dashboard, which is the core location for such tools.

## Menu pages

| Page | Description | Access |
| --- | --- | --- |
| [Dashboard](dashboard.md) | Configurable metrics and widgets | Authorised Manager users |
| [System load](environment.md) | Load, operational diagnostics and MSM storage usage (formerly Environment) | Super admin |
| [Website overview](website-overview.md) | Filterable list and status of all sites | Authorised Manager users |
| [Website details](website-details.md) | Detailed data and management actions for one site | Authorised Manager users; sensitive functions only for super admins |
| [Plugin overview](plugin-overview.md) | Network-wide plugin usage and management | Authorised Manager users; actions only for super admins |
| [Plugin details](plugin-details.md) | Details and usage of a plugin | Authorised Manager users |
| [Theme overview](theme-overview.md) | Network-wide theme usage | Authorised Manager users |
| [Theme details](theme-details.md) | Details and usage of a theme | Authorised Manager users |
| [Storage analysis](storage-analysis.md) | Upload, media, and metadata analysis for one site | Authorised local users or super admins |
| [Shortcodes and blocks](shortcodes-and-blocks.md) | Shortcodes and blocks used per site | Authorised local users or super admins |
| [Users](network-users.md) | Network-wide user list, users without website assignment, bulk deletion | Super admin |
| [Monitoring](monitoring.md) | Background processes, schedules, and maintenance | Super admin |
| [Settings](settings.md) | Global configuration, views, and logging | Super admin |

## Operational notes

Dashboard metrics, monitoring, and scheduled analyses run in bounded batches. Loading the user interface never starts a synchronous scan of the entire network. WordPress Cron must be triggered reliably for timely execution. When an external Cron service is used, its cadence must be considered when interpreting scheduled timestamps and continuation delays.

The pages store analysis and status data, not fully rendered admin pages. After changing relevant settings or updating the plugin, a background refresh may be required before aggregate metrics reflect the new state.

Implementation plan and validation scope: [Central analysis storage](analysis-storage-plan.md).
