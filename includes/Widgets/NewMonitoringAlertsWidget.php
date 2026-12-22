<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

class NewMonitoringAlertsWidget extends Widgets {
    public function getId(): string {
        return 'new_monitoring_alerts';
    }

    public function getContentType(): string {
        return 'table';
    }

    public function getTitle(): string {
        return __('New monitoring alerts', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Websites that have newly changed to a technical problem status since the last monitoring run.', 'rrze-multisite-manager');
    }

    protected function getTemplateName(): string {
        return 'new-monitoring-alerts-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $overview = is_array($dashboardData['site_overview'] ?? null) ? $dashboardData['site_overview'] : [];
        $sites = $this->filterNewAlerts($overview, (string)get_site_option('rrze_msm_monitoring_previous_run', ''));

        return [
            'sites' => $sites,
            'default_per_page' => (int)($dashboardData['site_table_default_limit'] ?? 10),
        ];
    }

    /**
     * Websites that the automatic monitoring set to DNS missing or
     * unreachable after the previous monitoring run (GMT).
     */
    protected function filterNewAlerts(array $sites, string $previousRun): array {
        $results = [];
        $site = [];
        $previousRunTimestamp = 0;
        $changedTimestamp = 0;

        if ($previousRun === '' || $previousRun === '0000-00-00 00:00:00') {
            return [];
        }

        $previousRunTimestamp = (int)strtotime($previousRun . ' GMT');

        if ($previousRunTimestamp <= 0) {
            return [];
        }

        foreach ($sites as $site) {
            if (!is_array($site)
                || !in_array((string)($site['operational_status'] ?? ''), ['dns_missing', 'unreachable'], true)
                || (string)($site['operational_status_source'] ?? '') !== 'auto'
            ) {
                continue;
            }

            $changedTimestamp = (int)strtotime((string)($site['operational_status_changed_at'] ?? '') . ' GMT');

            if ($changedTimestamp > $previousRunTimestamp) {
                $results[] = $site;
            }
        }

        return $results;
    }

    /** Table of websites newly in a technical problem status, sortable and paginated on the server. */
    public function renderMonitoringAlertSiteTable(array $sites, array $args = []): string {
        $site = [];
        $tableId = sanitize_key((string)($args['table_id'] ?? 'monitoring-alert-sites'));
        $defaultPerPage = max(1, (int)($args['default_per_page'] ?? 10));
        $sortKey = $this->normalizeSiteTableSortKey((string)($args['sort_key'] ?? 'last-updated'));
        $sortDirection = strtolower((string)($args['sort_direction'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $serverPagination = $this->getServerPaginatedSiteRows($sites, $tableId, $defaultPerPage);
        $sites = $serverPagination['sites'];
        $perPage = $serverPagination['per_page'];

        if (empty($sites)) {
            return $this->renderNotice(__('There have been no new technical warnings since the last monitoring run.', 'rrze-multisite-manager'), 'success');
        }

        ob_start();
        echo '<div id="rrze-msm-site-table-' . esc_attr($tableId) . '" class="rrze-msm-site-table-wrap rrze-msm-server-paginated rrze-msm-status-site-table-wrap" data-table-id="' . esc_attr($tableId) . '" data-default-per-page="' . esc_attr((string)$defaultPerPage) . '" data-current-page="1" data-sort-key="' . esc_attr($sortKey) . '" data-sort-direction="' . esc_attr($sortDirection) . '" tabindex="-1">';
        echo '<div class="tablenav top">';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteTablePerPageControl() escapes all values.
        echo $this->renderSiteTablePerPageControl($tableId, 'rrze-msm-monitoring-alerts-per-page-' . $tableId, $defaultPerPage, $perPage);
        echo '</div>';
        echo '<table class="widefat striped rrze-msm-table rrze-msm-status-site-table rrze-msm-site-hover-actions-table"><caption class="screen-reader-text">' . esc_html((string)($args['caption'] ?? __('Websites', 'rrze-multisite-manager'))) . '</caption>';
        echo '<thead><tr>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteTableSortButton() escapes all values.
        echo '<th>' . $this->renderSiteTableSortButton('name', __('Site', 'rrze-multisite-manager')) . '</th>';
        echo '<th>' . esc_html__('New operational status', 'rrze-multisite-manager') . '</th>';
        echo '<th>' . esc_html__('Previous status', 'rrze-multisite-manager') . '</th>';
        echo '<th>' . esc_html__('Changed at', 'rrze-multisite-manager') . '</th>';
        echo '<th>' . esc_html__('DNS', 'rrze-multisite-manager') . '</th>';
        echo '<th>' . esc_html__('HTTP', 'rrze-multisite-manager') . '</th>';
        echo '</tr></thead><tbody>';

        foreach ($sites as $site) {
            echo '<tr class="' . esc_attr($this->getSiteRowStatusClass($site, true)) . '"';
            echo ' data-sort-name="' . esc_attr($this->getSiteSortText($site)) . '"';
            echo ' data-sort-registered="0"';
            echo ' data-sort-last-updated="' . esc_attr((string)$this->getStatusMetaTimestamp((string)($site['operational_status_changed_at'] ?? ''))) . '"';
            echo ' data-sort-admin-email=""';
            echo '>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteOverviewTitleAndUrl() escapes all values.
            echo '<td class="rrze-msm-site-overview-site">' . $this->renderSiteOverviewTitleAndUrl($site) . '</td>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderOperationalStatusBadge() escapes all values.
            echo '<td>' . $this->renderOperationalStatusBadge((string)($site['operational_status_label'] ?? ''), (string)($site['operational_status'] ?? '')) . '</td>';
            echo '<td>' . esc_html(trim((string)($site['previous_operational_status_label'] ?? '')) !== '' ? (string)$site['previous_operational_status_label'] : __('Not set', 'rrze-multisite-manager')) . '</td>';
            echo '<td>' . esc_html($this->formatStatusMetaDate((string)($site['operational_status_changed_at'] ?? ''))) . '</td>';
            echo '<td>' . esc_html((string)($site['dns_status_label'] ?? __('Not set', 'rrze-multisite-manager'))) . '</td>';
            echo '<td>' . esc_html((string)($site['http_status_label'] ?? __('Not set', 'rrze-multisite-manager'))) . '</td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
        echo '<div class="tablenav bottom">';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Pagination markup from Widgets::getServerPaginatedSiteRows(); URLs and texts are escaped there.
        echo $serverPagination['html'];
        echo '</div>';
        echo '</div>';

        return (string)ob_get_clean();
    }
}
