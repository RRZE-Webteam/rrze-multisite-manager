<?php

namespace RRZE\MultisiteManager;

defined('ABSPATH') || exit;

class ViewManager {
    // Public for Extension\Views (export and transfer of the saved views).
    public const OPTION_KEY = 'rrze_multisite_manager_dashboard_views';
    // Version of the one-time widget additions to saved system views. The
    // option name is kept from the first addition (monitoring widgets), so
    // installations that already got version 2 do not get it again.
    protected const WIDGET_DEFAULTS_VERSION_OPTION = 'rrze_multisite_manager_monitoring_widget_defaults_version';
    protected const WIDGET_DEFAULTS_VERSION = 10;
    // Widgets added once to saved system views: version => view => anchor
    // widget ("after", or "before" to insert in front of it), new widgets
    // and optional view widths ("widths", only where none is stored yet;
    // "unset_widths", only while the stored width still has that value).
    protected const WIDGET_DEFAULT_ADDITIONS = [
        2 => [
            'websites' => ['after' => '', 'widgets' => ['storage_analysis_monitoring', 'shortcode_block_monitoring']],
        ],
        3 => [
            'websites' => ['after' => 'website_status', 'widgets' => ['website_status_history', 'storage_history']],
            'monitoring' => ['after' => 'system_storage_usage', 'widgets' => ['website_status_history', 'storage_history']],
        ],
        4 => [
            'plugins' => ['before' => 'plugin_usage', 'widgets' => ['plugin_key_figures']],
        ],
        // For installations that saved the views while "System environment"
        // still had only the three configuration widgets.
        5 => [
            'system_environment' => ['after' => 'php_fpm_pool', 'widgets' => ['system_storage_usage', 'operational_status', 'storage_history']],
        ],
        6 => [
            'system_environment' => ['after' => 'php_fpm_pool', 'widgets' => ['overdue_cron_events']],
        ],
        // Chart widgets default to 33 % everywhere: drop the 50 % that
        // version 5 set for Storage development, if it is still that value.
        7 => [
            'system_environment' => ['widgets' => [], 'unset_widths' => ['storage_history' => 'half']],
        ],
        // Ranked bars of the largest websites (11.12.2026).
        8 => [
            'websites' => ['after' => 'network_storage_usage', 'widgets' => ['top_storage_sites', 'top_pages_sites', 'top_posts_sites']],
        ],
        // Segmented bars of the websites with the most content (11.12.2026).
        9 => [
            'websites' => ['after' => 'top_posts_sites', 'widgets' => ['top_content_sites']],
        ],
        // Running and waiting background processes at the top of Monitoring (15.12.2026).
        10 => [
            'monitoring' => ['before' => 'summary', 'widgets' => ['running_processes', 'waiting_processes']],
        ],
    ];

    /**
     * All views with their widgets and widget widths. "widths" holds only
     * the widths the view sets differently from a widget's default width
     * (widget id => key of Config::WIDGET_WIDTHS); the dashboard checks them
     * against the widths each widget supports.
     */
    public function getViews(array $availableWidgetIds): array {
        $defaults = $this->getDefaultViews($availableWidgetIds);
        $storedViews = get_site_option(self::OPTION_KEY, []);
        $slug = '';
        $view = [];

        foreach ($defaults as $slug => $view) {
            $defaults[$slug]['widths'] = $this->sanitizeWidths($view['widths'] ?? [], $availableWidgetIds);
        }

        $views = $defaults;

        if (!is_array($storedViews)) {
            return $defaults;
        }

        $storedViews = $this->addNewWidgetsToStoredSystemViews($storedViews, $availableWidgetIds);

        foreach ($storedViews as $slug => $view) {
            $slug = sanitize_key((string)$slug);

            if ($slug === '' || !is_array($view)) {
                continue;
            }

            if (isset($defaults[$slug])) {
                $views[$slug]['widths'] = $this->sanitizeWidths($view['widths'] ?? [], $availableWidgetIds);

                if ($slug === 'all_widgets') {
                    $views[$slug]['widgets'] = $availableWidgetIds;
                    continue;
                }

                $views[$slug]['widgets'] = $this->sanitizeWidgets(
                    !empty($defaults[$slug]['extension'])
                        ? $this->addNewExtensionViewWidgets($view, $defaults[$slug]['default_widgets'])
                        : ($view['widgets'] ?? $defaults[$slug]['widgets']),
                    $availableWidgetIds
                );
                continue;
            }

            // Saved view of a subplugin that is inactive now: hidden, but kept
            // in the option (saveViews()) for its reactivation.
            if (!empty($view['extension'])) {
                continue;
            }

            $views[$slug] = [
                'slug' => $slug,
                'label' => sanitize_text_field((string)($view['label'] ?? $slug)),
                'widgets' => $this->sanitizeWidgets($view['widgets'] ?? $availableWidgetIds, $availableWidgetIds),
                'widths' => $this->sanitizeWidths($view['widths'] ?? [], $availableWidgetIds),
                'system' => false,
            ];
        }

        return $views;
    }

    /**
     * Adds newly introduced widgets once to the persisted system views, in
     * the order of the versions in WIDGET_DEFAULT_ADDITIONS. A version is
     * applied only while the stored version is lower; afterwards the
     * administrator's choice stays untouched, so removing a widget again is
     * permanent. Views that were never saved use getDefaultViews() anyway.
     * New widgets are inserted after the anchor widget if the view has it,
     * otherwise appended; with "before" in front of the anchor, otherwise at
     * the start.
     *
     * @param array<string, mixed> $storedViews
     * @param array<int, string>   $availableWidgetIds
     * @return array<string, mixed>
     */
    /**
     * Widgets of a saved view of a subplugin plus the widgets its subplugin
     * has added to the view since it was saved ("known_widgets" holds the
     * subplugin's widget list at that time). Widgets the administrator
     * removed stay removed.
     *
     * @param array<string, mixed> $storedView
     * @param array<int, string>   $defaultWidgets current widgets of the subplugin's view
     * @return array<int, string>
     */
    protected function addNewExtensionViewWidgets(array $storedView, array $defaultWidgets): array {
        $widgets = is_array($storedView['widgets'] ?? null) ? array_values($storedView['widgets']) : $defaultWidgets;
        $known = is_array($storedView['known_widgets'] ?? null) ? $storedView['known_widgets'] : [];
        $widgetId = '';

        foreach ($defaultWidgets as $widgetId) {
            if (!in_array($widgetId, $known, true) && !in_array($widgetId, $widgets, true)) {
                $widgets[] = $widgetId;
            }
        }

        return $widgets;
    }

    protected function addNewWidgetsToStoredSystemViews(array $storedViews, array $availableWidgetIds): array {
        $storedVersion = (int)get_site_option(self::WIDGET_DEFAULTS_VERSION_OPTION, 0);
        $changed = false;
        $version = 0;
        $additions = [];
        $slug = '';
        $addition = [];
        $widgets = [];
        $widgetId = '';
        $position = 0;

        if ($storedVersion >= self::WIDGET_DEFAULTS_VERSION) {
            return $storedViews;
        }

        foreach (self::WIDGET_DEFAULT_ADDITIONS as $version => $additions) {
            if ($version <= $storedVersion) {
                continue;
            }

            foreach ($additions as $slug => $addition) {
                if (!is_array($storedViews[$slug] ?? null) || !is_array($storedViews[$slug]['widgets'] ?? null)) {
                    continue;
                }

                $widgets = $this->sanitizeWidgets($storedViews[$slug]['widgets'], $availableWidgetIds);
                if (isset($addition['before'])) {
                    $position = array_search($addition['before'], $widgets, true);
                    $position = $position === false ? 0 : $position;
                } else {
                    $position = array_search($addition['after'] ?? '', $widgets, true);
                    $position = $position === false ? count($widgets) : $position + 1;
                }

                foreach ($addition['widgets'] as $widgetId) {
                    if (in_array($widgetId, $availableWidgetIds, true) && !in_array($widgetId, $widgets, true)) {
                        array_splice($widgets, $position, 0, [$widgetId]);
                        $position++;
                        $changed = true;
                    }
                }

                $storedViews[$slug]['widgets'] = $widgets;

                // Optional removal of view widths, only while they still have
                // the given value (not changed by the administrator since).
                foreach ((array)($addition['unset_widths'] ?? []) as $widgetId => $width) {
                    if ((string)($storedViews[$slug]['widths'][$widgetId] ?? '') === (string)$width) {
                        unset($storedViews[$slug]['widths'][$widgetId]);
                        $changed = true;
                    }
                }

                // Optional view widths, set only where the view has none yet.
                foreach ((array)($addition['widths'] ?? []) as $widgetId => $width) {
                    if (!isset($storedViews[$slug]['widths'][$widgetId])) {
                        $storedViews[$slug]['widths'][$widgetId] = (string)$width;
                        $changed = true;
                    }
                }
            }
        }

        if ($changed) {
            update_site_option(self::OPTION_KEY, $storedViews);
        }

        update_site_option(self::WIDGET_DEFAULTS_VERSION_OPTION, self::WIDGET_DEFAULTS_VERSION);

        return $storedViews;
    }

    public function getCurrentView(array $views, string $fallback = 'default'): array {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation parameter (dashboard view), checked against the known views.
        $slug = isset($_GET['view']) ? sanitize_key((string)wp_unslash($_GET['view'])) : $fallback;

        if ($slug !== '' && isset($views[$slug])) {
            return $views[$slug];
        }

        if (isset($views[$fallback])) {
            return $views[$fallback];
        }

        return reset($views);
    }

    /**
     * @param array<string, array{available: array<int, string>, default: string}> $widthOptions
     *        per widget id the widths it supports and its default width; a
     *        submitted width outside the supported ones or equal to the
     *        default is not stored
     */
    public function saveViews(mixed $submittedViews, array $availableWidgetIds, string $newViewName, array $widthOptions = []): void {
        $existingViews = $this->getViews($availableWidgetIds);
        $storedViews = [];
        $slug = '';
        $view = [];
        $submittedView = [];
        $submittedWidgets = [];

        if (!is_array($submittedViews)) {
            $submittedViews = [];
        }

        foreach ($existingViews as $slug => $view) {
            $submittedView = isset($submittedViews[$slug]) && is_array($submittedViews[$slug]) ? $submittedViews[$slug] : [];

            if (empty($view['system']) && !empty($submittedView['delete'])) {
                continue;
            }

            $submittedWidgets = !empty($submittedView['widgets_present']) || array_key_exists('widgets', $submittedView)
                ? ($submittedView['widgets'] ?? [])
                : $view['widgets'];

            $storedViews[$slug] = [
                'widths' => !empty($submittedView['widgets_present']) || array_key_exists('widths', $submittedView)
                    ? $this->sanitizeSubmittedWidths($submittedView['widths'] ?? [], $availableWidgetIds, $widthOptions)
                    : (array)($view['widths'] ?? []),
                'label' => !empty($view['system'])
                    ? (string)$view['label']
                    : $this->sanitizeViewLabel((string)($submittedView['label'] ?? (string)$view['label'])),
                'widgets' => $slug === 'all_widgets'
                    ? $availableWidgetIds
                    : $this->sanitizeWidgets($submittedWidgets, $availableWidgetIds),
                'system' => !empty($view['system']),
            ];

            if (!empty($view['extension'])) {
                $storedViews[$slug]['extension'] = true;
                $storedViews[$slug]['known_widgets'] = (array)$view['default_widgets'];
            }
        }

        // Keep saved views of inactive subplugins (hidden in getViews()).
        foreach ((array)get_site_option(self::OPTION_KEY, []) as $slug => $view) {
            if (is_array($view) && !empty($view['extension']) && !isset($storedViews[$slug])) {
                $storedViews[$slug] = $view;
            }
        }

        if ($newViewName !== '') {
            $slug = $this->generateUniqueSlug($newViewName, $storedViews);
            $storedViews[$slug] = [
                'label' => $this->sanitizeViewLabel($newViewName),
                'widgets' => $availableWidgetIds,
                'widths' => [],
                'system' => false,
            ];
        }

        update_site_option(self::OPTION_KEY, $storedViews);
    }

    protected function getDefaultViews(array $availableWidgetIds): array {
        $views = $this->getMsmDefaultViews($availableWidgetIds);
        $allWidgets = $views['all_widgets'];
        $view = [];
        $widgets = [];
        $reservedSlugs = array_merge(array_keys($views), $this->getCustomViewSlugs());

        // Views of subplugins as system views before "All widgets".
        unset($views['all_widgets']);
        // "default_widgets" holds only available widgets, so a widget that
        // becomes available later counts as new (addNewExtensionViewWidgets()).
        foreach (Extension\Registry::getViews($reservedSlugs) as $view) {
            $widgets = $this->sanitizeWidgets($view['widgets'], $availableWidgetIds);
            $views[$view['slug']] = [
                'slug' => $view['slug'],
                'label' => $view['label'],
                'widgets' => $widgets,
                'widths' => $view['widths'],
                'system' => true,
                'extension' => true,
                'default_widgets' => $widgets,
            ];
        }
        $views['all_widgets'] = $allWidgets;

        return $views;
    }

    /**
     * Slugs of the views created by administrators; a view of a subplugin
     * may not take them over.
     *
     * @return array<int, string>
     */
    protected function getCustomViewSlugs(): array {
        $slugs = [];
        $slug = '';
        $view = null;

        foreach ((array)get_site_option(self::OPTION_KEY, []) as $slug => $view) {
            if (is_array($view) && empty($view['system']) && empty($view['extension'])) {
                $slugs[] = (string)$slug;
            }
        }

        return $slugs;
    }

    protected function getMsmDefaultViews(array $availableWidgetIds): array {
        return [
            'default' => [
                'slug' => 'default',
                'label' => __('Default', 'rrze-multisite-manager'),
                'widgets' => [
                    'summary',
                    'website_status',
                    'status',
                    'operational_status',
                    'network_storage_usage',
                    'system_storage_usage',
                    'storage_analysis_monitoring',
                    'shortcode_block_monitoring',
                    'new_monitoring_alerts',
                    'problem_sites',
                    'theme_usage',
                    'editor_usage',
                    'site_overview',
                    'blocked_sites',
                ],
                'system' => true,
            ],
            'plugins' => [
                'slug' => 'plugins',
                'label' => __('Plugins', 'rrze-multisite-manager'),
                'widgets' => [
                    'plugin_key_figures',
                    'plugin_usage',
                    'inactive_plugins',
                ],
                'system' => true,
            ],
            'themes' => [
                'slug' => 'themes',
                'label' => __('Themes', 'rrze-multisite-manager'),
                'widgets' => [
                    'theme_usage',
                    'inactive_themes',
                    'theme_overview',
                ],
                'system' => true,
            ],
            'websites' => [
                'slug' => 'websites',
                'label' => __('Websites', 'rrze-multisite-manager'),
                'widgets' => [
                    'summary',
                    'website_status',
                    'website_status_history',
                    'storage_history',
                    'site_overview',
                    'status',
                    'operational_status',
                    'network_storage_usage',
                    'top_storage_sites',
                    'top_pages_sites',
                    'top_posts_sites',
                    'top_content_sites',
                    'new_monitoring_alerts',
                    'problem_sites',
                    'recent_sites',
                    'recently_updated_sites',
                    'inactive_sites',
                    'archived_sites',
                    'blocked_sites',
                    'deleted_sites',
                ],
                'system' => true,
            ],
            'monitoring' => [
                'slug' => 'monitoring',
                'label' => __('Monitoring', 'rrze-multisite-manager'),
                'widgets' => [
                    'running_processes',
                    'waiting_processes',
                    'summary',
                    'website_status',
                    'status',
                    'operational_status',
                    'network_storage_usage',
                    'system_storage_usage',
                    'website_status_history',
                    'storage_history',
                    'storage_analysis_monitoring',
                    'storage_analysis_batch_performance',
                    'shortcode_block_monitoring',
                    'new_monitoring_alerts',
                    'problem_sites',
                ],
                'system' => true,
            ],
            // New system view (1.4.10): not in stored views yet, so it comes
            // from these defaults until the views are saved the next time.
            'system_environment' => [
                'slug' => 'system_environment',
                'label' => __('System environment', 'rrze-multisite-manager'),
                'widgets' => [
                    'multisite_configuration',
                    'database_configuration',
                    'php_fpm_pool',
                    'overdue_cron_events',
                    'system_storage_usage',
                    'operational_status',
                    'storage_history',
                ],
                'system' => true,
            ],
            'all_widgets' => [
                'slug' => 'all_widgets',
                'label' => __('All widgets', 'rrze-multisite-manager'),
                'widgets' => $availableWidgetIds,
                'system' => true,
            ],
        ];
    }

    /**
     * @return array<string, string> widget id => key of Config::WIDGET_WIDTHS
     */
    protected function sanitizeWidths(mixed $widths, array $availableWidgetIds): array {
        $sanitized = [];
        $widgetId = '';
        $width = '';

        if (!is_array($widths)) {
            return [];
        }

        foreach ($widths as $widgetId => $width) {
            $widgetId = sanitize_key((string)$widgetId);
            $width = sanitize_key((string)$width);

            if (in_array($widgetId, $availableWidgetIds, true) && isset(Config::WIDGET_WIDTHS[$width])) {
                $sanitized[$widgetId] = $width;
            }
        }

        return $sanitized;
    }

    /**
     * Submitted widths of a view: only widths the widget supports, and only
     * if they differ from its default width, so a later change of the
     * default still applies to views that never chose otherwise.
     *
     * @return array<string, string>
     */
    protected function sanitizeSubmittedWidths(mixed $widths, array $availableWidgetIds, array $widthOptions): array {
        $sanitized = $this->sanitizeWidths($widths, $availableWidgetIds);
        $widgetId = '';
        $width = '';
        $options = [];

        foreach ($sanitized as $widgetId => $width) {
            $options = is_array($widthOptions[$widgetId] ?? null) ? $widthOptions[$widgetId] : [];

            if ($options === []) {
                continue;
            }

            if (!in_array($width, (array)($options['available'] ?? []), true) || $width === (string)($options['default'] ?? '')) {
                unset($sanitized[$widgetId]);
            }
        }

        return $sanitized;
    }

    protected function sanitizeWidgets(mixed $widgetIds, array $availableWidgetIds): array {
        $sanitized = [];
        $widgetId = '';

        if (!is_array($widgetIds)) {
            return [];
        }

        foreach ($widgetIds as $widgetId) {
            $widgetId = sanitize_key((string)$widgetId);

            if (in_array($widgetId, $availableWidgetIds, true) && !in_array($widgetId, $sanitized, true)) {
                $sanitized[] = $widgetId;
            }
        }

        return $sanitized;
    }

    protected function sanitizeViewLabel(string $label): string {
        $label = sanitize_text_field($label);
        return $label === '' ? __('New view', 'rrze-multisite-manager') : $label;
    }

    protected function generateUniqueSlug(string $label, array $views): string {
        $baseSlug = sanitize_title($label);
        $slug = $baseSlug === '' ? 'view' : $baseSlug;
        $suffix = 2;
        $base = $slug;

        while (isset($views[$slug])) {
            $slug = $base . '-' . $suffix;
            $suffix++;
        }

        return $slug;
    }
}
