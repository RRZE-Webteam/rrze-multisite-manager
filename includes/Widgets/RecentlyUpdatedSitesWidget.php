<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

class RecentlyUpdatedSitesWidget extends Widgets {
    public function getId(): string {
        return 'recently_updated_sites';
    }

    public function getContentType(): string {
        return 'table';
    }

    public function getTitle(): string {
        return __('Recently updated sites', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Sites with the most recently changed posts, pages, or media.', 'rrze-multisite-manager');
    }

    protected function getTemplateName(): string {
        return 'recently-updated-sites-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $overview = is_array($dashboardData['site_overview'] ?? null) ? $dashboardData['site_overview'] : [];
        $threshold = (int)strtotime('-' . $this->config->getInactiveHighlightMonths() . ' months');
        $sites = SiteLists::limit(SiteLists::sortByActivity($overview, false, $threshold));

        return [
            'sites' => $sites,
            'default_per_page' => (int)($dashboardData['site_table_default_limit'] ?? 10),
        ];
    }
}
