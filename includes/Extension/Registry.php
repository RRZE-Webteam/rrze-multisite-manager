<?php

namespace RRZE\MultisiteManager\Extension;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\LoggingService;
use RRZE\MultisiteManager\Plugin;
use RRZE\MultisiteManager\Widgets\ExtensionWidget;

defined('ABSPATH') || exit;

/**
 * Internal side of the extension interface: reads the filters of the
 * subplugins, checks their entries and hands them to dashboard, view
 * management, menu and monitoring. Subplugins do not call this class.
 */
final class Registry {
    /** Filter: array of WidgetInterface objects. */
    public const WIDGETS_FILTER = 'rrze_msm_extension_widgets';
    /** Filter: array of page definitions (doc/extension-api.md). */
    public const PAGES_FILTER = 'rrze_msm_extension_pages';
    /** Filter: array of SettingsTabInterface objects. */
    public const SETTINGS_TABS_FILTER = 'rrze_msm_extension_settings_tabs';
    /** Filter: array of dashboard view definitions (doc/extension-api.md). */
    public const VIEWS_FILTER = 'rrze_msm_extension_views';
    /** Filter: array of process rows for the monitoring. */
    public const PROCESSES_FILTER = 'rrze_msm_extension_processes';
    /** Action with the Api instance once the MSM is ready. */
    public const LOADED_ACTION = 'rrze_msm_loaded';

    /**
     * Widgets of the subplugins, keyed by ID, wrapped for the dashboard.
     * IDs of MSM widgets and duplicates are skipped.
     *
     * @param array<int, string> $reservedIds IDs of the MSM widgets
     * @return array<string, ExtensionWidget>
     */
    public static function getWidgets(Plugin $plugin, Config $config, array $reservedIds): array {
        $widgets = [];
        $candidate = null;
        $id = '';

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name constant of Extension\Registry, prefixed rrze_msm_.
        foreach ((array)apply_filters(self::WIDGETS_FILTER, []) as $candidate) {
            if (!$candidate instanceof WidgetInterface) {
                self::reject('widget', 'not an Extension\WidgetInterface');
                continue;
            }

            $id = $candidate->getId();
            if (preg_match(Config::EXTENSION_ID_PATTERN, $id) !== 1 || in_array($id, $reservedIds, true) || isset($widgets[$id])) {
                self::reject('widget', 'invalid, reserved or duplicate ID', $id);
                continue;
            }

            $widgets[$id] = new ExtensionWidget($plugin, $config, $candidate);
        }

        return $widgets;
    }

    /**
     * Registers the pages of the subplugins as submenu pages of the MSM.
     * Pages with super_admin_only (default) only for super admins.
     *
     * @return array<int, string> page hook suffixes
     */
    public static function registerPages(string $parentSlug, string $capability, bool $isSuperAdmin): array {
        $hooks = [];
        $page = [];

        foreach (self::getPages() as $page) {
            if ($page['super_admin_only'] && !$isSuperAdmin) {
                continue;
            }

            $hooks[] = (string)add_submenu_page(
                $parentSlug,
                $page['page_title'],
                $page['menu_title'],
                $capability,
                $page['slug'],
                $page['callback']
            );
        }

        return $hooks;
    }

    /**
     * Valid page definitions of the subplugins.
     *
     * @return array<int, array{slug: string, page_title: string, menu_title: string, callback: callable, super_admin_only: bool}>
     */
    public static function getPages(): array {
        $pages = [];
        $slugs = [];
        $definition = null;
        $slug = '';

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name constant of Extension\Registry, prefixed rrze_msm_.
        foreach ((array)apply_filters(self::PAGES_FILTER, []) as $definition) {
            $slug = is_array($definition) ? (string)($definition['slug'] ?? '') : '';

            if (
                preg_match(Config::EXTENSION_ID_PATTERN, $slug) !== 1
                || str_starts_with($slug, Config::EXTENSION_RESERVED_SLUG_PREFIX)
                || isset($slugs[$slug])
                || trim((string)($definition['menu_title'] ?? '')) === ''
                || !is_callable($definition['callback'] ?? null)
            ) {
                self::reject('page', 'invalid, reserved or duplicate slug, missing menu title or callback', $slug);
                continue;
            }

            $slugs[$slug] = true;
            $pages[] = [
                'slug' => $slug,
                'page_title' => (string)($definition['page_title'] ?? $definition['menu_title']),
                'menu_title' => (string)$definition['menu_title'],
                'callback' => $definition['callback'],
                'super_admin_only' => (bool)($definition['super_admin_only'] ?? true),
            ];
        }

        return $pages;
    }

    /**
     * Dashboard views of the subplugins. The widget IDs are checked against
     * the available widgets by the ViewManager.
     *
     * @param array<int, string> $reservedSlugs slugs of the MSM views
     * @return array<int, array{slug: string, label: string, widgets: array<int, string>, widths: array<string, string>}>
     */
    public static function getViews(array $reservedSlugs): array {
        $views = [];
        $slugs = [];
        $definition = null;
        $slug = '';

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name constant of Extension\Registry, prefixed rrze_msm_.
        foreach ((array)apply_filters(self::VIEWS_FILTER, []) as $definition) {
            $slug = is_array($definition) ? (string)($definition['slug'] ?? '') : '';

            if (
                preg_match(Config::EXTENSION_ID_PATTERN, $slug) !== 1
                || in_array($slug, $reservedSlugs, true)
                || isset($slugs[$slug])
                || trim((string)($definition['label'] ?? '')) === ''
                || !is_array($definition['widgets'] ?? null)
            ) {
                self::reject('view', 'invalid, reserved or duplicate slug, missing label or widget list', $slug);
                continue;
            }

            $slugs[$slug] = true;
            $views[] = [
                'slug' => $slug,
                'label' => (string)$definition['label'],
                'widgets' => array_values(array_map('strval', $definition['widgets'])),
                'widths' => is_array($definition['widths'] ?? null) ? $definition['widths'] : [],
            ];
        }

        return $views;
    }

    /**
     * Settings tabs of the subplugins, keyed by slug. Slugs of the MSM tabs
     * and duplicates are skipped.
     *
     * @return array<string, SettingsTabInterface>
     */
    public static function getSettingsTabs(): array {
        $tabs = [];
        $candidate = null;
        $slug = '';

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name constant of Extension\Registry, prefixed rrze_msm_.
        foreach ((array)apply_filters(self::SETTINGS_TABS_FILTER, []) as $candidate) {
            if (!$candidate instanceof SettingsTabInterface) {
                self::reject('settings tab', 'not an Extension\SettingsTabInterface');
                continue;
            }

            $slug = $candidate->getSlug();
            if (preg_match(Config::EXTENSION_ID_PATTERN, $slug) !== 1 || in_array($slug, Config::EXTENSION_RESERVED_SETTINGS_TABS, true) || isset($tabs[$slug])) {
                self::reject('settings tab', 'invalid, reserved or duplicate slug', $slug);
                continue;
            }

            $tabs[$slug] = $candidate;
        }

        return $tabs;
    }

    /**
     * Adds the processes the subplugins report to the running and waiting
     * rows of the monitoring (group "extension").
     *
     * @param array{running: array<int, array<string, string>>, waiting: array<int, array<string, string>>} $activity
     */
    public static function addProcesses(array &$activity): void {
        $row = null;
        $state = '';
        $kind = '';

        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Hook name constant of Extension\Registry, prefixed rrze_msm_.
        foreach ((array)apply_filters(self::PROCESSES_FILTER, []) as $row) {
            $state = is_array($row) ? (string)($row['state'] ?? '') : '';
            $kind = is_array($row) ? trim((string)($row['kind'] ?? '')) : '';

            if ($kind === '' || !in_array($state, Config::EXTENSION_PROCESS_STATES, true)) {
                self::reject('process', 'missing kind or unknown state', $kind);
                continue;
            }

            $activity[$state][] = [
                'kind' => $kind,
                'kind_url' => esc_url_raw((string)($row['kind_url'] ?? '')),
                'group' => 'extension',
                'detail' => (string)($row['detail'] ?? ''),
                'target' => trim((string)($row['target'] ?? '')) !== '' ? (string)$row['target'] : __('Network-wide', 'rrze-multisite-manager'),
                'target_url' => esc_url_raw((string)($row['target_url'] ?? '')),
            ];
        }
    }

    private static function reject(string $type, string $reason, string $id = ''): void {
        LoggingService::warning('RRZE-MSM: Extension entry ignored', [
            'type' => $type,
            'id' => $id,
            'reason' => $reason,
        ]);
    }
}
