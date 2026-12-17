<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

class InactiveSitesWidget extends Widgets {
    public function getId(): string {
        return 'inactive_sites';
    }

    public function getContentType(): string {
        return 'table';
    }

    public function getTitle(): string {
        return __('Sites with long inactivity', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Sites with the longest inactivity for posts, pages, or media.', 'rrze-multisite-manager');
    }

    protected function getTemplateName(): string {
        return 'inactive-sites-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $overview = is_array($dashboardData['site_overview'] ?? null) ? $dashboardData['site_overview'] : [];
        $threshold = (int)strtotime('-' . $this->config->getInactiveHighlightMonths() . ' months');
        $sites = SiteLists::limit(SiteLists::sortByActivity($overview, true, $threshold));

        return [
            'sites' => $sites,
            'default_per_page' => (int)($dashboardData['site_table_default_limit'] ?? 10),
        ];
    }
}
