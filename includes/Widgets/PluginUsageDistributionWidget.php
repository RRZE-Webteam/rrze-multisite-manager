<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

class PluginUsageDistributionWidget extends Widgets {
    public function getId(): string {
        return 'plugin_usage_distribution';
    }

    public function getContentType(): string {
        return 'chart';
    }

    public function getTitle(): string {
        return __('Plugin usage', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Percentage distribution of how often plugins are used across all websites in the network.', 'rrze-multisite-manager');
    }

    /** Chart widgets are 33 % wide by default in every view (user decision 11.12.2026). */
    public function getDefaultWidth(): string {
        return 'third';
    }

    public function getAvailableWidths(): array {
        return ['full', 'half', 'third'];
    }

    protected function getTemplateName(): string {
        return 'plugin-usage-distribution-widget';
    }

    /**
     * The metrics store the plugin file (e.g. "rrze-faq/rrze-faq.php") as
     * label; show the plugin name from its header instead, like the plugin
     * overview does at render time. Unknown files keep their label.
     */
    protected function withPluginNames(array $items): array {
        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        $plugins = get_plugins();
        $index = 0;
        $item = [];
        $label = '';
        $name = '';

        foreach ($items as $index => $item) {
            $label = (string)($item['label'] ?? '');
            $name = trim(wp_strip_all_tags((string)($plugins[$label]['Name'] ?? '')));

            if ($name !== '') {
                $items[$index]['label'] = $name;
            }
        }

        return $items;
    }

    protected function getTemplateData(array $dashboardData): array {
        $pluginUsage = is_array($dashboardData['plugin_usage'] ?? null) ? $dashboardData['plugin_usage'] : [];

        return [
            'items' => $this->withPluginNames(is_array($pluginUsage['distribution'] ?? null) ? $pluginUsage['distribution'] : []),
            'empty_message' => __('No plugin usage data available.', 'rrze-multisite-manager'),
        ];
    }
}
