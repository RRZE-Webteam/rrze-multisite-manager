<?php

namespace RRZE\MultisiteManager;

defined('ABSPATH') || exit;

class ViewManager {
    protected const OPTION_KEY = 'rrze_multisite_manager_dashboard_views';
    protected const MONITORING_WIDGET_DEFAULTS_VERSION_OPTION = 'rrze_multisite_manager_monitoring_widget_defaults_version';
    protected const MONITORING_WIDGET_DEFAULTS_VERSION = 2;

    public function getViews(array $availableWidgetIds): array {
        $defaults = $this->getDefaultViews($availableWidgetIds);
        $storedViews = get_site_option(self::OPTION_KEY, []);
        $views = $defaults;
        $slug = '';
        $view = [];

        if (!is_array($storedViews)) {
            return $defaults;
        }

        $storedViews = $this->addMonitoringWidgetsToStoredWebsitesView($storedViews, $availableWidgetIds);

        foreach ($storedViews as $slug => $view) {
            $slug = sanitize_key((string)$slug);

            if ($slug === '') {
                continue;
            }

            if (isset($defaults[$slug])) {
                if ($slug === 'all_widgets') {
                    $views[$slug]['widgets'] = $availableWidgetIds;
                    continue;
                }

                $views[$slug]['widgets'] = $this->sanitizeWidgets(
                    $view['widgets'] ?? $defaults[$slug]['widgets'],
                    $availableWidgetIds
                );
                continue;
            }

            $views[$slug] = [
                'slug' => $slug,
                'label' => sanitize_text_field((string)($view['label'] ?? $slug)),
                'widgets' => $this->sanitizeWidgets($view['widgets'] ?? $availableWidgetIds, $availableWidgetIds),
                'system' => false,
            ];
        }

        return $views;
    }

    /**
     * Adds newly introduced monitoring widgets once to the persisted Websites
     * system view. Existing widget choices remain untouched afterwards.
     *
     * @param array<string, mixed> $storedViews
     * @param array<int, string>   $availableWidgetIds
     * @return array<string, mixed>
     */
    protected function addMonitoringWidgetsToStoredWebsitesView(array $storedViews, array $availableWidgetIds): array {
        if ((int)get_site_option(self::MONITORING_WIDGET_DEFAULTS_VERSION_OPTION, 0) >= self::MONITORING_WIDGET_DEFAULTS_VERSION) {
            return $storedViews;
        }

        $widgetIds = ['storage_analysis_monitoring', 'shortcode_block_monitoring'];
        $websitesView = $storedViews['websites'] ?? null;
        $changed = false;

        if (is_array($websitesView) && is_array($websitesView['widgets'] ?? null)) {
            $widgets = $this->sanitizeWidgets($websitesView['widgets'], $availableWidgetIds);

            foreach ($widgetIds as $widgetId) {
                if (in_array($widgetId, $availableWidgetIds, true) && !in_array($widgetId, $widgets, true)) {
                    $widgets[] = $widgetId;
                    $changed = true;
                }
            }

            if ($changed) {
                $storedViews['websites']['widgets'] = $widgets;
            }
        }

        if ($changed) {
            update_site_option(self::OPTION_KEY, $storedViews);
        }

        update_site_option(self::MONITORING_WIDGET_DEFAULTS_VERSION_OPTION, self::MONITORING_WIDGET_DEFAULTS_VERSION);

        return $storedViews;
    }

    public function getCurrentView(array $views, string $fallback = 'default'): array {
        $slug = isset($_GET['view']) ? sanitize_key((string)$_GET['view']) : $fallback;

        if ($slug !== '' && isset($views[$slug])) {
            return $views[$slug];
        }

        if (isset($views[$fallback])) {
            return $views[$fallback];
        }

        return reset($views);
    }

    public function saveViews(mixed $submittedViews, array $availableWidgetIds, string $newViewName): void {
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
                'label' => !empty($view['system'])
                    ? (string)$view['label']
                    : $this->sanitizeViewLabel((string)($submittedView['label'] ?? (string)$view['label'])),
                'widgets' => $slug === 'all_widgets'
                    ? $availableWidgetIds
                    : $this->sanitizeWidgets($submittedWidgets, $availableWidgetIds),
                'system' => !empty($view['system']),
            ];
        }

        if ($newViewName !== '') {
            $slug = $this->generateUniqueSlug($newViewName, $storedViews);
            $storedViews[$slug] = [
                'label' => $this->sanitizeViewLabel($newViewName),
                'widgets' => $availableWidgetIds,
                'system' => false,
            ];
        }

        update_site_option(self::OPTION_KEY, $storedViews);
    }

    public function getViewsSlug(): string {
        return 'rrze-multisite-manager-views';
    }

    protected function getDefaultViews(array $availableWidgetIds): array {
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
                    'site_overview',
                    'status',
                    'operational_status',
                    'network_storage_usage',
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
                    'summary',
                    'website_status',
                    'status',
                    'operational_status',
                    'network_storage_usage',
                    'system_storage_usage',
                    'storage_analysis_monitoring',
                    'storage_analysis_batch_performance',
                    'shortcode_block_monitoring',
                    'new_monitoring_alerts',
                    'problem_sites',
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
