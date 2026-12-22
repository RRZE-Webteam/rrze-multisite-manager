<?php

namespace RRZE\MultisiteManager\Extension;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * Action "rrze_msm_extension_enqueue_assets" (interface 1.12.0): fired on
 * every page of the MSM after its own styles and script are enqueued, so an
 * extension can load its assets only where it needs them without reading
 * page or tab parameters itself. Arguments: screen ("dashboard",
 * "settings" or "other") and context (page slug, active settings tab,
 * requested dashboard view). The tab is checked like the MSM settings page
 * does it (built-in tab or registered extension tab, otherwise "general").
 */
final class AssetsAction {
    public const HOOK = 'rrze_msm_extension_enqueue_assets';

    public static function fire(Config $config, string $view): void {
        $menu = $config->getMenuSettings();
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only navigation parameters, no state change.
        $page = isset($_GET['page']) ? sanitize_key((string)wp_unslash($_GET['page'])) : '';
        $tab = isset($_GET['tab']) ? sanitize_key((string)wp_unslash($_GET['tab'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $screen = 'other';

        if ($page === (string)($menu['dashboard_slug'] ?? 'rrze-multisite-manager-dashboard')) {
            $screen = 'dashboard';
        } elseif ($page === (string)($menu['settings_slug'] ?? 'rrze-multisite-manager-settings')) {
            $screen = 'settings';
            $tab = self::settingsTab($tab);
        }

        do_action('rrze_msm_extension_enqueue_assets', $screen, [
            'page' => $page,
            'tab' => $screen === 'settings' ? $tab : '',
            'view' => $screen === 'dashboard' ? $view : '',
        ]);
    }

    private static function settingsTab(string $tab): string {
        if (in_array($tab, Config::EXTENSION_RESERVED_SETTINGS_TABS, true) || isset(Registry::getSettingsTabs()[$tab])) {
            return $tab;
        }

        return 'general';
    }
}
