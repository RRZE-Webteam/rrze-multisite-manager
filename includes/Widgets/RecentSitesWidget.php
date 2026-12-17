<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

class RecentSitesWidget extends Widgets {
    public function getId(): string {
        return 'recent_sites';
    }

    public function getContentType(): string {
        return 'table';
    }

    public function getTitle(): string {
        return __('Most recently created sites', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('The newest instances in the network, including status and creation date.', 'rrze-multisite-manager');
    }

    protected function getTemplateName(): string {
        return 'recent-sites-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $overview = is_array($dashboardData['site_overview'] ?? null) ? $dashboardData['site_overview'] : [];
        $sites = SiteLists::limit(SiteLists::sortByRegistered($overview));

        return [
            'sites' => $sites,
            'default_per_page' => (int)($dashboardData['site_table_default_limit'] ?? 10),
        ];
    }
}
