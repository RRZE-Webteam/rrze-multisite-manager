<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

/**
 * Key figures of the plugins as stat tiles (StatTile of the RRZE WordPress
 * Design System, without trends): installed plugins, network plugins,
 * active and inactive plugins, drop-ins and must-use plugins.
 *
 * "Active" means used anywhere (network active or active on at least one
 * website), "inactive" the rest, the same rule as the widget "Inactive
 * plugins" (InactivePluginsWidget::filterUnusedPlugins()). Active and
 * inactive therefore add up to the installed plugins.
 */
class PluginKeyFiguresWidget extends Widgets {
    public function getId(): string {
        return 'plugin_key_figures';
    }

    public function getContentType(): string {
        return 'figures';
    }

    public function getTitle(): string {
        return __('Plugin key figures', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Number of installed plugins in the network and how they are used.', 'rrze-multisite-manager');
    }

    public function getAvailableWidths(): array {
        return ['full', 'half', 'third'];
    }

    protected function getTemplateName(): string {
        return 'plugin-key-figures-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $pluginUsage = is_array($dashboardData['plugin_usage'] ?? null) ? $dashboardData['plugin_usage'] : [];
        $usageKnown = array_key_exists('plugins', $pluginUsage);
        $plugins = (new PluginUsageWidget($this->plugin, $this->config))->hydrateRuntimeState((array)($pluginUsage['plugins'] ?? []));
        $inactive = count(InactivePluginsWidget::filterUnusedPlugins($plugins));
        $network = count(array_filter($plugins, static fn($plugin): bool => is_array($plugin) && !empty($plugin['network_active'])));
        $muPlugins = function_exists('get_mu_plugins') ? count((array)get_mu_plugins()) : 0;
        $dropins = function_exists('get_dropins') ? count((array)get_dropins()) : 0;
        $pending = __('Not yet determined', 'rrze-multisite-manager');

        return [
            'tiles' => [
                [
                    'label' => __('Plugins', 'rrze-multisite-manager'),
                    'value' => count($plugins),
                ],
                [
                    'label' => __('Network plugins', 'rrze-multisite-manager'),
                    'value' => $network,
                ],
                [
                    'label' => _x('Active plugins', 'plugin key figure', 'rrze-multisite-manager'),
                    'value' => $usageKnown ? count($plugins) - $inactive : '–',
                    'detail' => $usageKnown ? '' : $pending,
                ],
                [
                    'label' => _x('Inactive plugins', 'plugin key figure', 'rrze-multisite-manager'),
                    'value' => $usageKnown ? $inactive : '–',
                    'detail' => $usageKnown ? '' : $pending,
                ],
                [
                    'label' => __('Drop-ins', 'rrze-multisite-manager'),
                    'value' => $dropins,
                ],
                [
                    'label' => __('MU plugins', 'rrze-multisite-manager'),
                    'value' => $muPlugins,
                ],
            ],
        ];
    }
}
