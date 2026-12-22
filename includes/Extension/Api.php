<?php

namespace RRZE\MultisiteManager\Extension;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Support\WidgetMarkup;
use RRZE\MultisiteManager\Support\AtomicLock;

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
