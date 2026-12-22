# Extension interface for subplugins

Subplugins (first user: `rrze-msm-network`) extend the Multisite Manager only through the interface described here. Everything else in the plugin, including `MetricsImplementationService`, `Dashboard`, `Settings`, `LoggingService` and the classes under `Support/`, is internal and may change in any release.

The interface consists of:

* the public classes in `includes/Extension/`: `Api`, `WidgetInterface`, `SettingsTabInterface`, `SettingsTabSectionsInterface` (since 1.1.0), `Logger`, `Inventory`, `Views` (since 1.3.0), `WorkerSlot`;
* the actions `rrze_msm_loaded` and `rrze_msm_extension_enqueue_assets` (since 1.12.0);
* the CSS classes for widget content listed in [Markup of widget content](#markup-of-widget-content) (since 1.2.0);
* the filters `rrze_msm_extension_widgets`, `rrze_msm_extension_views`, `rrze_msm_extension_settings_tabs`, `rrze_msm_extension_pages` and `rrze_msm_extension_processes`.

`Extension\Registry`, `Extension\SettingsTabHandler` and `Widgets\ExtensionWidget` are the internal side of the interface. Subplugins never call them.

## Version

`Api::VERSION` (from `Config::EXTENSION_API_VERSION`) follows semantic versioning:

* **Major** changes may break subplugins (a method or hook is removed or changes its meaning).
* **Minor** changes only add (new methods, new optional keys, new fields).
* **Patch** changes fix behaviour without changing the interface.

A subplugin declares the version it was written for and checks it with `Api::isCompatible()`. It is compatible if the major version is the same and the available version is at least the required one.

| Version | MSM version | Change |
| --- | --- | --- |
| 1.0.0 | 1.4.22 | First version |
| 1.1.0 | 1.4.22-6 | Sections (sub tabs) of settings tabs: `SettingsTabSectionsInterface`, `Config::EXTENSION_SECTION_PARAM`; `Api::getSettingsTabUrl()` |
| 1.2.0 | 1.4.22-7 | Documented markup classes for widget content (`Config::EXTENSION_WIDGET_CLASSES`) |
| 1.3.0 | 1.4.24-1 | Saved dashboard views as data: `Views`, `Api::getViews()` |
| 1.13.0 | 1.4.29-4 | Optional table caption for screen readers in `Api::renderFilterTable()` (`caption`) |
| 1.12.0 | 1.4.28-2 | Action `rrze_msm_extension_enqueue_assets` for the assets of an extension on MSM pages; `Api::getDashboardViewUrl()` with optional jump to a widget, `Api::getWidgetAnchor()`, `id` attribute on extension widgets |
| 1.11.0 | 1.4.27-2 | Status icons (component *StatusIndicator* of the design system) and hidden column labels in `Api::renderFilterTable()` |
| 1.10.0 | 1.4.26-7 | Addresses of the MSM pages *Plugin details* and *Theme details*: `Api::getPluginDetailsUrl()`, `Api::getThemeDetailsUrl()`; optional link of the first cell in `Api::renderFilterTable()` (`url`) |
| 1.9.0 | 1.4.26-6 | Table with filter, rows per page and pagination: `Api::renderFilterTable()` |
| 1.8.0 | 1.4.26-5 | Ring chart of the MSM widgets: `Api::renderPieChart()` |
| 1.7.0 | 1.4.26-2 | Stacked bars with tooltip and table: `Api::renderStackedBars()` |
| 1.6.0 | 1.4.26-1 | Colours of file system and database: `Api::getStorageColors()` |
| 1.5.0 | 1.4.25-2 | Segmented bars drawn by the MSM: `Api::renderSegmentedBars()`; colours of the website states: `Api::getSiteStatusColors()` |
| 1.4.0 | 1.4.25-1 | Key figures and website states of the last dashboard run: `Inventory::getDashboardFigures()`; documented stat tile classes and status key classes (`Api::getStatusKeyClasses()`) |

Changes to the interface are recorded in this table and in the workbooks of both repositories.

## Start: `rrze_msm_loaded`

`Main::onLoaded()` fires `do_action('rrze_msm_loaded', Api $api)` on `init` (priority 5), after all MSM services are registered. The action is **not** fired if the analysis storage could not be initialised; the MSM then shows an admin notice and the subplugin stays inactive as well.

A subplugin registers its callback when its main file is loaded (or on `plugins_loaded`), so it is in place before `init`:

```php
add_action('rrze_msm_loaded', [MsmNetwork\Main::class, 'start']);

final class Main {
    public static function start(\RRZE\MultisiteManager\Extension\Api $api): void {
        if (!$api->isCompatible('1.0.0')) {
            return; // show an admin notice of the subplugin
        }
        (new self($api))->register();
    }
}
```

If the MSM is not active, the action never fires. Check `class_exists('RRZE\MultisiteManager\Extension\Api')` if the subplugin needs to explain that in a notice.

## `Api`

| Method | Returns |
| --- | --- |
| `getVersion(): string` | `Api::VERSION` |
| `isCompatible(string $requiredVersion): bool` | Same major version and at least the required version |
| `getCapability(): string` | Capability of the MSM pages (`rrze_multisite_manager_access` by default) |
| `getMenuSlug(): string` | Slug of the MSM main menu |
| `getDashboardViewUrl(string $view, string $widgetId = ''): string` | Address of a dashboard view by its slug, with `$widgetId` a jump to that widget (since 1.12.0; not escaped). Use it instead of building `?view=` yourself |
| `getWidgetAnchor(string $widgetId): string` (static) | HTML `id` of an extension widget on the dashboard, `rrze-msm-widget-<id>` (since 1.12.0) |
| `getSettingsTabUrl(string $tab, string $section = ''): string` | Address of an extension settings tab, optionally of one of its sections; not escaped (since 1.1.0) |
| `getLogger(string $pluginSlug): Logger` | Logger that marks entries with the plugin |
| `getInventory(): Inventory` | Read access to the inventory |
| `getViews(): Views` | Saved dashboard views as data (since 1.3.0) |
| `getStatusKeyClasses(): array` | Website state key => CSS class of its colour key in stat tiles (since 1.4.0) |
| `getSiteStatusColors(): array` | Website state key => hex colour, as the MSM widgets use it (since 1.5.0) |
| `getStorageColors(): array` | `filesystem` and `database` => `light` and `dark` hex colour, as in the widget *Storage development* (since 1.6.0) |
| `renderStackedBars(array $rows, array $series, string $label): string` | Stacked bars (design system *StackedBarChart*) for several wholes in parts: tooltip per segment, values in segments where they fit, toggle *Chart / Table* (since 1.7.0); see [Stacked bars](#stacked-bars) |
| `renderPieChart(array $items, string $emptyMessage, bool $websiteCounts = false): string` | Ring chart of the MSM widgets *Theme usage* and *Status distribution* with legend and total (since 1.8.0); see [Ring chart](#ring-chart) |
| `getPluginDetailsUrl(string $pluginFile): string` | Address of the MSM page *Plugin details* of a plugin installed on this network (since 1.10.0; not escaped) |
| `getThemeDetailsUrl(string $stylesheet): string` | Address of the MSM page *Theme details* of a theme installed on this network (since 1.10.0; not escaped) |
| `renderFilterTable(array $columns, array $rows, array $args = []): string` | Table of the MSM widget *Plugin overview* with name filter, rows per page and pagination (since 1.9.0); see [Filter table](#filter-table) |
| `renderSegmentedBars(array $rows, array $legend, string $label): string` | Segmented bars (design system *SegmentedBar*) with legend, as in the widget *Websites with the most content* (since 1.5.0); see [Segmented bars](#segmented-bars) |
| `acquireWorker(int $siteId = 0): ?WorkerSlot` | Slot of the shared worker budget, `null` if all are busy |
| `acquireLock(string $key): string` | Token of a network-wide lock, `""` if held or the key is invalid |
| `releaseLock(string $key, string $token): bool` | Releases the lock |
| `isLocked(string $key): bool` | Whether any request holds the lock |

## Widgets: `rrze_msm_extension_widgets`

The filter receives an array and returns it with additional `Extension\WidgetInterface` objects:

```php
add_filter('rrze_msm_extension_widgets', [$this, 'addWidgets']);

public function addWidgets(array $widgets): array {
    $widgets[] = new ConnectionsWidget($this->api);
    return $widgets;
}
```

`WidgetInterface` methods:

* `getId()`: unique ID matching `Config::EXTENSION_ID_PATTERN` (lower case letters, digits, `_` and `-`, 3 to 64 characters, starting with a letter). Use the plugin prefix, e.g. `msm_network_connections`.
* `getTitle()`, `getDescription()`: translated texts. The description is shown in the info panel; `""` hides it.
* `getAvailableWidths()`: widths, widest first, out of `full`, `half`, `third`, `quarter`. Unknown values are ignored; without a valid width the widget is shown at `full`. Follow workbook rule 12 for the default width (charts `third`, trend charts `half`, tables with more than three columns `full`, otherwise `half`).
* `getDefaultWidth()`: width without a choice of the view or the user.
* `render()`: content as HTML. The widget escapes every value itself (`esc_html()`, `esc_url()`, `esc_attr()`); the MSM inserts the markup unchanged inside its widget frame (title, info panel, width and move controls).

Both widget lists use the filter: the dashboard (`Dashboard::getWidgetInstances()`) and the view management (`Settings::getWidgetInstances()`). A new widget therefore appears in the view management and in *All widgets*. It is not added to the views of the MSM; to preset it, bring a view of your own (next section).

Rejected (with a warning `RRZE-MSM: Extension entry ignored` in the log): objects that do not implement the interface, invalid IDs, IDs of MSM widgets and duplicates. MSM widgets always take precedence. If `render()` throws, the widget shows an error notice and the exception is logged; the rest of the dashboard is not affected.

Widgets are rendered on every dashboard request. `render()` reads only prepared data (options, own tables, `Inventory`) and never starts network-wide work.

### Markup of widget content

Since 1.2.0 the MSM promises these classes for the content returned by `render()`, so extension widgets look like the MSM widgets without loading styles of their own. The MSM styles are loaded on every page that shows widgets. Other `rrze-msm-*` classes are internal and may change in any release; renaming or removing one of the classes below is a major change (`Config::EXTENSION_WIDGET_CLASSES`).

| Purpose | Markup |
| --- | --- |
| Notice | `<div class="rrze-msm-notice is-info"><div class="rrze-msm-notice-content"><p>…</p></div></div>`; status classes `is-info`, `is-success`, `is-warning`, `is-error`. For warnings and errors put a prefix for screen readers in front of the text (`<span class="screen-reader-text">Warning: </span>`), as the MSM does |
| Link of a notice | optional `<div class="rrze-msm-notice-actions"><a href="…">…</a></div>` after `rrze-msm-notice-content`, inside `rrze-msm-notice` |
| Table | `<table class="widefat striped rrze-msm-table">` with `<thead>` and `<th scope="col">`; striped rows, MSM spacing |
| Footnote or link below the content | `<p class="rrze-msm-widget-footnote">…</p>`; smaller, muted text |
| Stat tiles (since 1.4.0) | `<ul class="rrze-msm-stat-tiles"><li class="rrze-msm-stat-tile"><span class="rrze-msm-stat-label">…</span><span class="rrze-msm-stat-value">…</span><span class="rrze-msm-stat-detail">…</span></li></ul>`, as the widgets *Key figures* and *Status der Websites*; the detail line is optional. Format numbers with `number_format_i18n()` |
| Colour key of a website state (since 1.4.0) | `<span class="rrze-msm-stat-key rrze-msm-status-active" aria-hidden="true"></span>` as first child of `rrze-msm-stat-label`; the class per state key comes from `Api::getStatusKeyClasses()` (`Config::EXTENSION_STATUS_KEY_CLASSES`; `active_public`, `active_private`, `archived`, `blocked`, `deleted`, `automatic`, `technically_reachable`, `provisioning`, `dns_missing`, `technically_unreachable`, `out_of_service`). The key is decoration: the label names the state |

Own classes of the subplugin (with its prefix) may be added next to these. The text inside stays the task of the widget: escape every value.

### Stacked bars

`Api::renderStackedBars()` follows the design system rule "several wholes in parts: StackedBarChart" (one bar per website, network or department, split into the same parts). The MSM draws the markup, styles and script and keeps them to itself. Each segment takes hover and keyboard focus and shows a tooltip with part, value and share (Escape closes it); a value stands in its segment only where the segment is wide enough; all values are in the table behind the toggle *Chart / Table*. Without JavaScript the bars are shown without toggle and tooltip.

| Series key | Meaning |
| --- | --- |
| `key` | key of the part in `values` |
| `label` | name of the part (legend, tooltip, table column) |
| `color`, `color_dark` | hex colour in light and dark mode; the text colour of values in segments follows from it |

| Row key | Meaning |
| --- | --- |
| `label` | name left of the bar and in the first table column |
| `url` | optional link of the name |
| `total` | number for the length, relative to the largest row |
| `total_label` | text at the end of the bar and in the column *Total* |
| `values` | series key => `value` (int, or null if unknown: not drawn, "–" in the table) and `label` (formatted value) |

Keep the order of the series the same in every row; sort the rows yourself. Use *Segmented bars* only for one whole or for narrow rows whose numbers stand next to them.


### Ring chart

`Api::renderPieChart()` draws the ring chart of the MSM widgets *Theme usage* and *Status distribution* (design system: shares of one whole), with the markup, styles and script of the MSM, which it keeps to itself. Each slice takes hover and keyboard focus; the legend lists label, value and share; the centre shows the total. Small slices are not combined into "Other" by size.

| Item key | Meaning |
| --- | --- |
| `label` | Name of the slice |
| `value` | Integer; slices of 0 or less are left out |
| `status_key` | Optional: website state (`active_public`, `active_private`, `archived`, `blocked`, `deleted`); the slice gets the colour of that state |
| `accent` | Optional: `category` takes the next colour of the category scale in the given order; categories beyond the last colour join *Other* |
| `color`, `color_dark` | Optional hex colours, used without `status_key` and `accent` |

With `$websiteCounts` the values are numbers of websites ("12 websites"). Without any value the method returns a notice with `$emptyMessage`.
### Segmented bars

`Api::renderSegmentedBars()` returns the markup; the MSM keeps it and its classes to itself, so they may change without breaking subplugins. Input:

| Row key | Meaning |
| --- | --- |
| `label` | name shown left of the bar |
| `url` | optional link of the name |
| `share` | length of the bar, 0 to 1, relative to the longest row |
| `value_label` | text right of the bar, e.g. the total |
| `aria_label` | text alternative of the whole bar (the bar is `role="img"`); name every segment with its value |
| `parts` | segments in order: `value` (width relative to the other segments), `color` and `color_dark` (hex colour in light and dark mode), `title` (tooltip) |

Legend entries: `label`, `color`, `color_dark`. `$label` names the list for screen readers. Everything is escaped by the MSM. Sort the rows yourself; the MSM shows them in the given order.


### Filter table

`Api::renderFilterTable()` draws a table with the markup of the MSM widget *Plugin overview*: a filter field above it that searches the names, the selection *Show:* with the default from the setting *Default number of rows in output tables* (marked *Default (N)*, then 10, 30, 50, 100) and the page navigation below. The MSM script filters and splits into pages in the browser; without script all rows are shown. Rows keep the given order.

| Argument | Meaning |
| --- | --- |
| `$columns` | Header labels; the first column holds the name. Since 1.11.0 a label may be `['label' => text, 'hidden' => true]`: the header stays empty, the label is read by screen readers |
| `$rows` | In the order to show: `name` (text the filter searches, case ignored), `cells` (plain text, one per column; the first is the row header `th`; since 1.11.0 a cell may be `['status' => …, 'label' => word, 'color' => …]` with status `ok`, `warning`, `critical`, `info` or `unknown` (`color`: optional, one of the same keys): icon of the design system component *StatusIndicator* in the colour of the status or of `color`, the word for screen readers and as tooltip), `url` (optional, since 1.10.0: the first cell becomes a link; only http(s) addresses) |
| `$args` | `table_id` (unique on the page, key characters), `filter_label` (default "Filter:"), `filter_placeholder`, `caption` (since 1.13.0: caption for screen readers, usually the widget title; recommended, without it the table has no caption) |

All values are escaped by the MSM; without columns or rows the method returns `""`.
## Dashboard views: `rrze_msm_extension_views`

A subplugin may bring one or more dashboard views and preset its widgets there. The filter returns an array of view definitions:

```php
add_filter('rrze_msm_extension_views', [$this, 'addViews']);

public function addViews(array $views): array {
    $views[] = [
        'slug' => 'msm-network',
        'label' => __('Network', 'rrze-msm-network'),
        'widgets' => ['msm_network_connections', 'msm_network_queue', 'summary'],
        'widths' => ['msm_network_connections' => 'full'],
    ];
    return $views;
}
```

* `slug`: `Config::EXTENSION_ID_PATTERN`, with the plugin prefix. Slugs of the MSM views (`default`, `plugins`, `themes`, `websites`, `monitoring`, `system_environment`, `all_widgets`), slugs of views created by administrators and duplicates are rejected.
* `label`: view name, translated.
* `widgets`: widget IDs in display order. Widgets of the subplugin and of the MSM may be mixed; IDs that are not available are skipped.
* `widths` (optional): widget ID => width (`full`, `half`, `third`, `quarter`) where the view differs from the widget's default width.

Such a view behaves like a system view of the MSM: it appears after the MSM views and before *All widgets*, its name is fixed and it cannot be deleted. Super admins can change its widgets and widths in *Settings → Views*; that choice is kept. Widgets the subplugin adds to the definition later are added to a saved view once (the MSM stores the widget list of the definition at saving time); widgets the administrator removed stay removed. While the subplugin is inactive its view is hidden; the saved choice stays in the option and applies again after reactivation.

## Assets: `rrze_msm_extension_enqueue_assets`

Since 1.12.0 the MSM fires this action on each of its pages (dashboard, settings, the other MSM pages and the pages of extensions) inside `admin_enqueue_scripts`, after its own style and script (`rrze-multisite-manager-admin`) are enqueued. An extension loads its styles and scripts there and nowhere else; it does not read `page`, `tab` or `view` from the request itself, so renamed pages or parameters of the MSM do not break it.

```php
add_action('rrze_msm_extension_enqueue_assets', [$this, 'enqueue'], 10, 2);

public function enqueue(string $screen, array $context): void {
    if ($screen === 'settings' && $context['tab'] === 'msm-network') {
        // assets of the own settings tab
    }
}
```

| Argument | Meaning |
| --- | --- |
| `$screen` | `dashboard`, `settings` or `other` (any other MSM page, including pages of extensions) |
| `$context['page']` | Page slug |
| `$context['tab']` | On `settings`: the active tab, checked like the settings page does (built-in tab or registered extension tab, otherwise `general`); else `''` |
| `$context['view']` | On `dashboard`: the requested view slug (`default` without parameter; an unknown slug shows the default view); else `''` |

## Pages: `rrze_msm_extension_pages`

The filter returns an array of page definitions:

| Key | Required | Meaning |
| --- | --- | --- |
| `slug` | yes | Page slug, `Config::EXTENSION_ID_PATTERN`; slugs starting with `rrze-multisite-manager` belong to the MSM and are rejected |
| `menu_title` | yes | Menu title, translated |
| `page_title` | no | Page title; defaults to `menu_title` |
| `callback` | yes | Callable that renders the page |
| `super_admin_only` | no | Default `true`: only super admins see the page |

`Dashboard::registerMenu()` registers the pages as submenu pages of the MSM menu on the main site with the MSM capability: for super admins directly before *Settings*, for other authorised users (only pages with `super_admin_only => false`) at the end of the menu. The pages get the MSM admin styles and scripts.

The callback is responsible for everything on the page: capability check, nonces for forms, escaping. Settings of a subplugin do **not** get a page of their own; they are tabs on the MSM settings page (next section), so that all settings stay in one place (decision of the user, 17.12.2026).

## Settings tabs: `rrze_msm_extension_settings_tabs`

A subplugin adds one or more tabs to the MSM settings page (*Multisite Manager → Settings*, super admins only). The filter returns an array of `Extension\SettingsTabInterface` objects:

```php
add_filter('rrze_msm_extension_settings_tabs', [$this, 'addSettingsTabs']);

public function addSettingsTabs(array $tabs): array {
    $tabs[] = new ConnectionsSettingsTab();
    return $tabs;
}
```

`SettingsTabInterface` methods:

* `getSlug()`: tab slug, `Config::EXTENSION_ID_PATTERN`, with the plugin prefix (`msm-network`). The slugs of the MSM tabs (`Config::EXTENSION_RESERVED_SETTINGS_TABS`: `general`, `monitoring`, `reporting`, `views`) and duplicates are rejected.
* `getTitle()`: tab title, translated.
* `renderFields()`: form fields as HTML, escaped by the subplugin. Every field name starts with the slug, e.g. `msm-network[timeout]`. Return `""` for a tab without settings form.
* `save(array $input): bool`: stores the submitted values. `$input` is the unslashed array `$_POST[<slug>]`; it is **not** sanitized: sanitize every value. Store the values in options of the subplugin (e.g. `update_site_option('rrze_msm_network_settings', …)`), never in the MSM option. Return `false` to reject the input; the MSM then shows an error notice.
* `renderAdditional()`: content below the form, e.g. a list of connection requests with *Confirm* and *Reject* buttons. Forms cannot be nested, so such buttons need forms of their own here, with their own nonce and capability check in their handler.

The MSM adds the tabs after its own tabs and draws the form: `admin-post.php` with the action `rrze_msm_extension_settings` (`SettingsTabHandler::SAVE_ACTION`), the hidden field `extension_tab`, a nonce per tab (`rrze_msm_extension_settings_<slug>`) and the save button. On saving it checks super admin rights and the nonce before it calls `save()`, then returns to the tab with the usual success notice or the error notice. If `renderFields()`, `renderAdditional()` or `save()` throw, the tab shows an error notice and the exception is logged; the other tabs are not affected.

### Sections (sub tabs), since 1.1.0

A tab with several areas implements `Extension\SettingsTabSectionsInterface` in addition. The MSM then draws the sections as sub tabs, with the same markup as the sections of its monitoring settings, so the subplugin needs no MSM classes of its own:

```php
final class NetworkSettingsTab implements SettingsTabInterface, SettingsTabSectionsInterface {
    private string $section = 'settings';

    public function getSections(): array {
        return ['settings' => __('Settings', 'rrze-msm-network'), 'partners' => __('Partners', 'rrze-msm-network')];
    }

    public function setSection(string $section): void {
        $this->section = $section;
    }
}
```

* `getSections()`: slug => title, in display order. Slugs match `Config::EXTENSION_ID_PATTERN`, titles are not empty. If one entry is invalid, the MSM ignores all sections (warning `RRZE-MSM: Extension entry ignored`) and shows the tab without sub tabs. With one section no sub tabs are drawn.
* The section comes from the query parameter `extension_section` (`Config::EXTENSION_SECTION_PARAM`); a missing or unknown value selects the first section. The MSM calls `setSection()` with a valid slug before `renderFields()`, `renderAdditional()` and `save()`.
* The form of a section carries the section in a hidden field of the same name; after saving the MSM returns to that section. A section whose `renderFields()` returns `""` gets no form, like a tab without fields, but keeps the sub tabs.
* Own forms of a section (in `renderAdditional()`) return with `Api::getSettingsTabUrl($tab, $section)`.

## Processes in the monitoring: `rrze_msm_extension_processes`

The filter returns rows for the tables of running and waiting processes (widgets *Running processes* and *Waiting processes*):

| Key | Required | Meaning |
| --- | --- | --- |
| `kind` | yes | Name of the process, translated, e.g. "Website clone" |
| `state` | yes | `running` or `waiting` (`Config::EXTENSION_PROCESS_STATES`) |
| `target` | no | What the process works on, e.g. the website name; default "Network-wide" |
| `target_url` | no | Link of the target |
| `kind_url` | no | Link of the process, e.g. the subplugin page |
| `detail` | no | Additional text |

URLs are passed through `esc_url_raw()`; rows without `kind` or with another state are rejected. The rows get the group `extension`; they are not counted in the capacity rows of the MSM analyses. The filter runs on every display of these widgets and must answer from stored state only.

## Logging: `Logger`

Subplugins log only through the MSM logger (workbook rule 13 of the MSM; logging decision of 17.12.2026). `Api::getLogger('rrze-msm-network')` returns a logger whose entries go to the rrze-log actions like those of the MSM:

| Method | Channel | Written |
| --- | --- | --- |
| `info()` | info | only if *info logging* is enabled in the MSM settings |
| `debug()` | info | only if info logging and *fine-grained debugging* are enabled |
| `warning()` | warning | always |
| `error()` | error | always |
| `audit()` | info | always (events that must be traceable, e.g. a completed clone) |

Every entry gets the context field `plugin` with the slug given to `getLogger()` (after `sanitize_key()`); a `plugin` key passed by the caller is overwritten. Start messages with the plugin prefix (`RRZE-MSM-Network: …`) so that the origin is also visible in the message itself.

## Inventory: `Inventory`

Read-only access to data the MSM has already collected. Nothing is measured on request (`getDashboardFigures()` combines the stored data as the dashboard does); the data is as current as the last dashboard run and the last plugin/theme usage run. If the data cannot be read, the methods return empty values and log an error.

| Method | Returns |
| --- | --- |
| `getSites(): array` | Current snapshot of every website, keyed by site ID: `site_id` plus the fields of `Config::EXTENSION_SITE_FIELDS` (`site_status`, `recorded_at`, `media_bytes`, `space_used_bytes`, `database_bytes`, `plugin_count`, `theme_count`, `user_count`, `page_count`, `post_count`, `media_count`, `custom_post_type_count`). Sizes in bytes, `null` if not measured |
| `getNetworkSnapshot(): ?array` | Current network totals (`websites_*`, bytes, plugin and theme count), `null` before the first dashboard run. `space_used_bytes` (uploads of all websites as WordPress counts them) is filled since MSM 1.4.27-1, after the next complete dashboard run; before it is `null` |
| `getNetworkHistory(int $limit): array` | Statistic rows of the network, oldest first, at most `Config::EXTENSION_HISTORY_MAX_ROWS` |
| `getPluginUsage(): array` | Plugin file => number of websites using it; empty until the first complete usage run |
| `getThemeUsage(): array` | Stylesheet => number of websites |
| `getPluginSiteIds(string $pluginFile): array` | IDs of the websites that use the plugin |
| `getThemeSiteIds(string $stylesheet): array` | IDs of the websites that use the theme |
| `getDashboardFigures(): ?array` (since 1.4.0) | Key figures and website states exactly as the widgets *Key figures* and *Status der Websites* show them (the dashboard data of `MetricsService::getDashboardData()`, read once per request; it may schedule a refresh like the dashboard): `sites_total`, `sites_active`, `users_total`, `super_admins`, `plugins_total`, `plugins_network_active`, `themes_total`, `themes_network_enabled`, `storage_used_bytes`, `storage_volume_bytes` (size of the storage volume of the uploads), `storage_capacity_bytes` (int or `null`), `site_status` and `operational_status` (state key => number of websites, all keys of `Config::EXTENSION_STATUS_KEY_CLASSES`, 0 if none). `null` before the first complete dashboard run |

Names, URLs and other site properties come from WordPress (`get_site()`, `get_blog_details()`). New fields are added in minor versions; existing fields keep their name and meaning within a major version.

## Dashboard views as data: `Views`

Since 1.3.0. For subplugins that transfer the dashboard views between networks (first user: `rrze-msm-network`, scope `views:read`). Only the **saved** choice of *Settings → Views* is handled (option `rrze_multisite_manager_dashboard_views`); views that were never saved follow the defaults of the MSM that shows them.

| Method | Effect |
| --- | --- |
| `export(): array` | Saved views keyed by slug: `label`, `system` (view of the MSM), `extension` (view of a subplugin), `widgets` (IDs in display order), `widths` (widget ID => `full`, `half`, `third`, `quarter`). Internal fields are left out |
| `replace(array $views): bool` | Stores views in the format of `export()` **instead of** the saved views. The data is checked again: slugs and widget IDs with `sanitize_key()`, labels as text, unknown widths dropped, at most `Config::EXTENSION_VIEWS_MAX` (50) views and `Config::EXTENSION_VIEW_WIDGETS_MAX` (200) widgets per view. The previous saved views are kept as backup (one level). `false` if nothing could be stored |
| `getBackupTime(): int` | Time of the backup, `0` without one |
| `restoreBackup(): bool` | Stores the backup again and removes it |

* **Widgets missing here** stay in the stored view and are skipped by the dashboard while they are not available; they appear as soon as the widget exists.
* **Views of subplugins:** the widgets of the local definition (`rrze_msm_extension_views`) count as known, so widgets the other network removed are not added again. A view of a subplugin that is not active here is stored and stays hidden, as a saved view of an inactive subplugin.
* **No permission check and no logging:** the subplugin checks who may transfer views and logs it.
* The backup option `Config::EXTENSION_VIEWS_BACKUP_OPTION` is removed on uninstall with the other options of the MSM.

## Shared worker budget: `WorkerSlot`

Heavy background work of a subplugin (e.g. a clone job) counts towards the same limit of executing background requests as the MSM analyses (*Maximum concurrent workers* in the MSM settings). Take a slot before the work and release it in a `finally` block:

```php
$slot = $this->api->acquireWorker($siteId);
if ($slot === null) {
    // All slots are busy: schedule the next attempt, e.g. with the next Cron run.
    return;
}
try {
    // bounded part of the job
} finally {
    $slot->release();
}
```

While the slot is held, the worker appears in the table *Live MSM workers* on the page *System load* (section *MSM storage usage*; Cron hook or request type, website) and counts in the capacity row *Executing background requests*. To show the job with its own name in the tables of running and waiting processes, report it with `rrze_msm_extension_processes`. `WorkerSlot::setSite()` names the website when a job moves on to another one. A slot is released at the end of the request at the latest, because the underlying lock belongs to the database connection.

The budget limits parallelism, not the size of a single operation. Keep each step bounded and resumable, like the MSM analyses (see [Runtime state and scheduler](runtime-state.md)).

## Locks

`acquireLock()` uses the same connection-owned locks (`GET_LOCK`) as the MSM. Keys must match `Config::EXTENSION_ID_PATTERN`; the MSM adds `Config::EXTENSION_LOCK_PREFIX`, so extension locks never collide with MSM locks. Use the plugin prefix in the key (`msm_network_import_4`). A lock cannot be taken twice in the same request; it is released with `releaseLock()` or at the end of the request.

## Tests

`tests/Standalone/extension-api.php` checks every extension point promised here: version and compatibility, the action in `Main`, both widget lists, ID checks and error isolation of widgets, dashboard views (reserved slugs, order, preset, administrator changes, later added widgets, hidden but kept while inactive), the documented widget classes (styles exist, notice markup as documented), settings tabs (reserved slugs, form with nonce, error isolation, permission and nonce check on saving, sections: sub tabs, choice and fallback, form field, invalid sections, return after saving, `getSettingsTabUrl()`), pages and their access, process rows, the logger (origin field and logging options), lock key checks and the fields of `Inventory::getSites()`. `tests/Standalone/extension-views.php` checks `Views`: export without internal fields, replace with checks, limits and backup, widgets missing here, known widgets of subplugin views, restore. A change to the interface needs a matching change of this test and of this document.
