<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

/**
 * Shared base of the widgets of the view "System environment": each shows
 * one or more sections of the Environment page as a single key/value table,
 * with the warnings that belong to them and optional link lines. The
 * sections are collected by the widget itself when it is rendered; only the
 * requested sections are built. Super admins only, because the tables name
 * servers, paths and limits.
 */
abstract class SystemEnvironmentWidget extends Widgets {
    /**
     * @return array{sections: array<int, array<string, mixed>>, warnings: string[], links: array<int, array{label: string, links: array<int, array{label: string, url: string}>}>}
     */
    abstract protected function collectSections(): array;

    public function getContentType(): string {
        return 'table';
    }

    public function getAvailableWidths(): array {
        return ['full', 'half'];
    }

    public function getDefaultWidth(): string {
        return 'half';
    }

    protected function getTemplateName(): string {
        return 'system-environment-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $collected = [];
        $rows = [];
        $section = [];
        $siteHealthLinks = [];
        $linkGroups = [];

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            return [
                'rows' => [],
                'warnings' => [],
                'link_groups' => [],
                'empty_message' => __('Only super admins can see this information.', 'rrze-multisite-manager'),
            ];
        }

        $collected = $this->collectSections();

        foreach ((array)($collected['sections'] ?? []) as $section) {
            $rows = array_merge($rows, array_values(array_filter((array)($section['rows'] ?? []), [self::class, 'isVisibleRow'])));

            if (!empty($section['site_health_links']) && is_array($section['site_health_links'])) {
                $siteHealthLinks = array_merge($siteHealthLinks, $section['site_health_links']);
            }
        }

        // Site Health links of the sections first, then those of the widget.
        if ($siteHealthLinks !== []) {
            $linkGroups[] = ['label' => __('More in Site Health of the main site:', 'rrze-multisite-manager'), 'links' => $siteHealthLinks];
        }

        $linkGroups = array_merge($linkGroups, (array)($collected['links'] ?? []));

        return [
            'rows' => $rows,
            'warnings' => array_values(array_filter(array_map('strval', (array)($collected['warnings'] ?? [])))),
            'link_groups' => $linkGroups,
            'empty_message' => __('No values available.', 'rrze-multisite-manager'),
        ];
    }

    /**
     * Rows flagged page_hidden (e.g. ALTERNATE_WP_CRON while off) are left
     * out; the JSON export of the Environment page keeps them.
     */
    protected static function isVisibleRow($row): bool {
        return is_array($row) && empty($row['page_hidden']);
    }
}
