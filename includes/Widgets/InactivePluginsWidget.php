<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

class InactivePluginsWidget extends Widgets {
    public function getId(): string {
        return 'inactive_plugins';
    }

    public function getContentType(): string {
        return 'table';
    }

    public function getTitle(): string {
        return __('Inactive plugins', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Installed plugins that are not actively used on any website in the network.', 'rrze-multisite-manager');
    }

    public function getAvailableWidths(): array {
        return ['full', 'half', 'third'];
    }

    protected function getTemplateName(): string {
        return 'inactive-plugins-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $pluginUsage = is_array($dashboardData['plugin_usage'] ?? null) ? $dashboardData['plugin_usage'] : [];
        $items = is_array($pluginUsage['inactive_plugins'] ?? null) ? $pluginUsage['inactive_plugins'] : [];
        $index = 0;
        $item = [];

        // Only the plugins from the stored list; without the second argument
        // hydrateRuntimeState() returns every installed plugin.
        if (!empty($items)) {
            $items = (new PluginUsageWidget($this->plugin, $this->config))->hydrateRuntimeState($items, true);
        }

        $items = self::filterUnusedPlugins($items);

        // The plugin name links to the plugin details page.
        foreach ($items as $index => $item) {
            $items[$index]['details_url'] = trim((string)($item['file'] ?? '')) !== ''
                ? $this->getPluginDetailsPageUrl((string)$item['file'])
                : '';
        }

        return [
            'items' => $items,
        ];
    }

    /**
     * Keeps only plugins that are used nowhere: not active on any website
     * (site_count 0) and not network active. Network activation is read from
     * the current runtime state, because the stored site_count does not count
     * it.
     */
    public static function filterUnusedPlugins(array $items): array {
        return array_values(array_filter($items, static function ($item): bool {
            return is_array($item)
                && (int)($item['site_count'] ?? 0) === 0
                && empty($item['network_active']);
        }));
    }
}
