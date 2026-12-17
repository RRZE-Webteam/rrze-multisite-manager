<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

class BlockedSitesWidget extends Widgets {
    public function getId(): string {
        return 'blocked_sites';
    }

    public function getContentType(): string {
        return 'table';
    }

    public function getTitle(): string {
        return __('Blocked websites', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Websites with status "Blocked", including timestamp, executing user, and note.', 'rrze-multisite-manager');
    }

    protected function getTemplateName(): string {
        return 'blocked-sites-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $overview = is_array($dashboardData['site_overview'] ?? null) ? $dashboardData['site_overview'] : [];
        $sites = SiteLists::limit(SiteLists::filterByFlag($overview, 'is_spam'));

        return [
            'sites' => $sites,
            'default_per_page' => (int)($dashboardData['site_table_default_limit'] ?? 10),
        ];
    }
}
