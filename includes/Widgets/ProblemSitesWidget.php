<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

class ProblemSitesWidget extends Widgets {
    public function getId(): string {
        return 'problem_sites';
    }

    public function getContentType(): string {
        return 'table';
    }

    public function getTitle(): string {
        return __('Problematic websites', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Websites with provisioning status, missing DNS, or technical unreachability.', 'rrze-multisite-manager');
    }

    protected function getTemplateName(): string {
        return 'problem-sites-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $overview = is_array($dashboardData['site_overview'] ?? null) ? $dashboardData['site_overview'] : [];
        $sites = $this->filterProblemSites($overview);

        return [
            'sites' => $sites,
            'default_per_page' => (int)($dashboardData['site_table_default_limit'] ?? 10),
        ];
    }

    /** Websites whose operational status is provisioning, DNS missing or unreachable. */
    protected function filterProblemSites(array $sites): array {
        $results = [];
        $site = [];

        foreach ($sites as $site) {
            if (is_array($site) && in_array((string)($site['operational_status'] ?? ''), ['provisioning', 'dns_missing', 'unreachable'], true)) {
                $results[] = $site;
            }
        }

        return $results;
    }
}
