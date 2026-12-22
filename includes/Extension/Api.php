<?php

namespace RRZE\MultisiteManager\Extension;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Presentation\FilterTable;
use RRZE\MultisiteManager\Presentation\StackedBarChart;
use RRZE\MultisiteManager\Support\WidgetMarkup;
use RRZE\MultisiteManager\Support\AtomicLock;
use RRZE\MultisiteManager\Widgets\PieChartRenderer;

defined('ABSPATH') || exit;

/**
 * Entry point of the extension interface for subplugins
 * (doc/extension-api.md). The MSM passes an instance with the action
 * "rrze_msm_loaded". Subplugins use only this class, the other public
 * classes of this namespace and the documented hooks, never internal classes
 * of the MSM.
 */
final class Api {
    /** Version of the interface (semantic versioning). */
    public const VERSION = Config::EXTENSION_API_VERSION;

    private Config $config;

    public function __construct(Config $config) {
        $this->config = $config;
    }

    public function getVersion(): string {
        return self::VERSION;
    }

    /** True if this interface is compatible with the version a subplugin was written for. */
    public function isCompatible(string $requiredVersion): bool {
        $required = explode('.', $requiredVersion);
        $current = explode('.', self::VERSION);

        return (int)($required[0] ?? 0) === (int)($current[0] ?? 0)
            && version_compare(self::VERSION, $requiredVersion, '>=');
    }

    /** Capability that grants access to the MSM pages. */
    public function getCapability(): string {
        return (string)($this->config->getMenuSettings()['capability'] ?? 'rrze_multisite_manager_access');
    }

    /** Slug of the MSM main menu; parent of extension pages. */
    public function getMenuSlug(): string {
        return (string)($this->config->getMenuSettings()['parent_slug'] ?? 'rrze-multisite-manager-dashboard');
    }

    /**
     * Address of a dashboard view of the MSM by its slug ("default" or a view
     * of an extension, rrze_msm_extension_views), optionally with a jump to a
     * widget of that view (anchor of the widget, see getWidgetAnchor(); since
     * 1.12.0). Not escaped. An unknown view shows the default view.
     */
    public function getDashboardViewUrl(string $view, string $widgetId = ''): string {
        $url = add_query_arg([
            'page' => (string)($this->config->getMenuSettings()['dashboard_slug'] ?? 'rrze-multisite-manager-dashboard'),
            'view' => sanitize_key($view),
        ], admin_url('admin.php'));

        return $widgetId === '' ? $url : $url . '#' . self::getWidgetAnchor($widgetId);
    }

    /** HTML id of the widget of an extension on the dashboard (since 1.12.0). */
    public static function getWidgetAnchor(string $widgetId): string {
        return 'rrze-msm-widget-' . sanitize_key($widgetId);
    }

    /**
     * Address of the MSM page "Plugin details" of a plugin installed here
     * (plugin file relative to the plugin folder, e.g. "akismet/akismet.php";
     * since 1.10.0). Not escaped. Only for plugins of this network: the page
     * reads the local plugin.
     */
    public function getPluginDetailsUrl(string $pluginFile): string {
        return add_query_arg([
            'page' => (string)($this->config->getMenuSettings()['plugin_details_slug'] ?? 'rrze-multisite-manager-plugin-details'),
            'plugin' => $pluginFile,
        ], admin_url('admin.php'));
    }

    /**
     * Address of the MSM page "Theme details" of a theme installed here (by
     * stylesheet; since 1.10.0). Not escaped. Only for themes of this
     * network.
     */
    public function getThemeDetailsUrl(string $stylesheet): string {
        return add_query_arg([
            'page' => (string)($this->config->getMenuSettings()['theme_details_slug'] ?? 'rrze-multisite-manager-theme-details'),
            'theme' => $stylesheet,
        ], admin_url('admin.php'));
    }

    /**
     * Address of an extension settings tab on the MSM settings page,
     * optionally of one of its sections (since 1.1.0). Not escaped.
     */
    public function getSettingsTabUrl(string $tab, string $section = ''): string {
        return SettingsTabHandler::url((string)($this->config->getMenuSettings()['settings_slug'] ?? 'rrze-multisite-manager-settings'), $tab, $section);
    }

    /**
     * CSS class of the colour key per website state for stat tiles
     * (since 1.4.0): state key => class, keys as in
     * Inventory::getDashboardFigures().
     *
     * @return array<string, string>
     */
    public function getStatusKeyClasses(): array {
        return Config::EXTENSION_STATUS_KEY_CLASSES;
    }

    /**
     * Colour of every website state as the MSM widgets use it (since
     * 1.5.0): state key => hex colour, keys of getStatusKeyClasses().
     *
     * @return array<string, string>
     */
    public function getSiteStatusColors(): array {
        $colors = [];
        $key = '';

        foreach (array_keys(Config::EXTENSION_STATUS_KEY_CLASSES) as $key) {
            $colors[$key] = $this->config->getSiteStatusColor($key);
        }

        return $colors;
    }

    /**
     * Colours of file system and database as in the MSM widget "Storage
     * development" (since 1.6.0): key => ['light' => hex, 'dark' => hex].
     *
     * @return array<string, array{light: string, dark: string}>
     */
    public function getStorageColors(): array {
        return Config::METRICS_HISTORY_CHART_COLORS['storage'];
    }

    /**
     * Segmented bars of the design system (SegmentedBar) with legend, the
     * markup of the MSM widget "Websites with the most content" (since
     * 1.5.0). Rows: label, url (optional), share (0–1, length relative to
     * the longest row), value_label, aria_label (text alternative of the
     * bar), parts (value, color, color_dark, title). Legend: label, color,
     * color_dark. All values are escaped here; "" without rows.
     */
    public function renderSegmentedBars(array $rows, array $legend, string $label): string {
        return WidgetMarkup::segmentedBars($rows, $legend, $label);
    }

    /**
     * Stacked bars of the design system (StackedBarChart, since 1.7.0):
     * several wholes split into parts, with legend, tooltip per segment
     * (part, value, share; hover and keyboard focus), values in segments
     * where they fit, sum at the end and the toggle "Chart / Table".
     * Series: key, label, color, color_dark (hex). Rows in the order to
     * show: label, url (optional), total (number for the length),
     * total_label, values (series key => value (int or null) and label).
     * All values are escaped here; "" without series or rows.
     */
    public function renderStackedBars(array $rows, array $series, string $label): string {
        return (new StackedBarChart())->render($series, $rows, $label);
    }

    /**
     * Ring chart of the MSM widgets "Theme usage" and "Status distribution"
     * with legend (value and share) and total in the centre (since 1.8.0).
     * Items in the order to show: label, value (int; slices of 0 are left
     * out) and the colour, one of: status_key (website state, colour of
     * Api::getSiteStatusColors()), accent "category" (next colour of the
     * category scale of the design system; categories beyond it join
     * "Other") or color/color_dark (hex). $websiteCounts: values are
     * numbers of websites. All values are escaped here; without values a
     * notice with $emptyMessage.
     */
    public function renderPieChart(array $items, string $emptyMessage, bool $websiteCounts = false): string {
        return (new PieChartRenderer($this->config))->renderChart($items, $emptyMessage, $websiteCounts);
    }

    /**
     * Table of the MSM widget "Plugin overview" (since 1.9.0): filter by
     * name, selection of the rows per page ("Show:", default from the
     * setting "Default number of rows in output tables") and pagination,
     * done by the MSM script in the browser; without script all rows.
     * $columns: header labels, the first column holds the name. $rows in
     * the order to show: name (text the filter searches), cells (plain
     * text, one per column; the first is the row header; since 1.11.0 a cell
     * may be ['status' => ok|warning|critical|info|unknown, 'label' =>
     * word, 'color' => optional status key] for a status icon of the design
     * system), url (optional, since 1.10.0: link of the first cell). A
     * column label may be ['label' => text, 'hidden' => true] (since 1.11.0:
     * header empty, label for screen readers). $args: table_id
     * (unique on the page), filter_label, filter_placeholder, caption
     * (since 1.13.0: caption for screen readers). All values
     * are escaped here; "" without columns or rows.
     */
    public function renderFilterTable(array $columns, array $rows, array $args = []): string {
        return (new FilterTable($this->config))->render($columns, $rows, $args);
    }

    /** Logger that marks every entry with the given plugin slug. */
    public function getLogger(string $pluginSlug): Logger {
        return new Logger($this->config, $pluginSlug);
    }

    public function getInventory(): Inventory {
        return new Inventory($this->config);
    }

    /** Saved dashboard views as data, for transfer between networks (since 1.3.0). */
    public function getViews(): Views {
        return new Views();
    }

    /**
     * Takes one slot of the shared worker budget of the MSM. Null if all
     * slots are busy: then try again later (e.g. with the next Cron run).
     * Release the slot with WorkerSlot::release() in a finally block.
     */
    public function acquireWorker(int $siteId = 0): ?WorkerSlot {
        $slot = new WorkerSlot();

        return $slot->acquire(max(0, $siteId)) ? $slot : null;
    }

    /**
     * Network-wide lock on a database connection (GET_LOCK), released at the
     * end of the request at the latest. Returns the token or "" if the lock
     * is held or the key is invalid.
     */
    public function acquireLock(string $key): string {
        $lockKey = $this->getLockKey($key);

        return $lockKey === '' ? '' : AtomicLock::acquire($lockKey);
    }

    public function releaseLock(string $key, string $token): bool {
        $lockKey = $this->getLockKey($key);

        return $lockKey !== '' && $token !== '' && AtomicLock::release($lockKey, $token);
    }

    public function isLocked(string $key): bool {
        $lockKey = $this->getLockKey($key);

        return $lockKey !== '' && AtomicLock::isLocked($lockKey);
    }

    private function getLockKey(string $key): string {
        return preg_match(Config::EXTENSION_ID_PATTERN, $key) === 1 ? Config::EXTENSION_LOCK_PREFIX . $key : '';
    }
}
