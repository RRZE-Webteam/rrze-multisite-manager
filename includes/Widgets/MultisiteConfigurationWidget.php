<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Metrics\EnvironmentMetricsService;
use RRZE\MultisiteManager\Metrics\RuntimeDiagnosticsService;

defined('ABSPATH') || exit;

/**
 * Overview, network configuration and main-site Cron of the multisite as one
 * table, with links to the matching Site Health sections and to the
 * dashboard views for plugins, themes and websites. Formerly the first table
 * of the Environment page.
 */
class MultisiteConfigurationWidget extends SystemEnvironmentWidget {
    public function getId(): string {
        return 'multisite_configuration';
    }

    public function getTitle(): string {
        return __('Multisite configuration', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Network, WordPress and PHP version, database size, network settings and Cron of the main site.', 'rrze-multisite-manager');
    }

    protected function collectSections(): array {
        $sections = (new EnvironmentMetricsService())->getConfigurationSections();
        $cron = (new RuntimeDiagnosticsService($this->config))->collectSection('cron');

        $sections[] = $cron['section'];

        return [
            'sections' => $sections,
            'warnings' => $cron['warnings'],
            'links' => [
                ['label' => __('Plugin, theme and website figures in the dashboard:', 'rrze-multisite-manager'), 'links' => $this->getDashboardViewLinks()],
            ],
        ];
    }

    /**
     * @return array<int, array{label: string, url: string}>
     */
    protected function getDashboardViewLinks(): array {
        $dashboardUrl = add_query_arg(
            ['page' => (string)($this->config->getMenuSettings()['dashboard_slug'] ?? 'rrze-multisite-manager-dashboard')],
            get_admin_url(get_main_site_id(), 'admin.php')
        );

        return [
            ['label' => __('Plugins', 'rrze-multisite-manager'), 'url' => add_query_arg('view', 'plugins', $dashboardUrl)],
            ['label' => __('Themes', 'rrze-multisite-manager'), 'url' => add_query_arg('view', 'themes', $dashboardUrl)],
            ['label' => __('Websites', 'rrze-multisite-manager'), 'url' => add_query_arg('view', 'websites', $dashboardUrl)],
        ];
    }
}
