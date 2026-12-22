<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * Website overview: the dashboard widget and the website table with logo,
 * status, dates, users, content and storage that the website overview page,
 * the plugin details and the theme details show. The table and its search
 * live here because only this widget renders them; the other website tables
 * (status, problem sites, monitoring alerts) stay in Widgets.
 */
class SiteOverviewWidget extends Widgets {
    public function getId(): string {
        return 'site_overview';
    }

    public function getContentType(): string {
        return 'table';
    }

    public function getTitle(): string {
        return __('Site overview', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Extended overview of sites, users, content, and storage usage.', 'rrze-multisite-manager');
    }

    public function getDefaultWidth(): string {
        return 'full';
    }

    // The table needs the full width; it cannot become narrower.
    public function getAvailableWidths(): array {
        return ['full'];
    }

    protected function getTemplateName(): string {
        return 'site-overview-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        return [
            'sites' => $dashboardData['site_overview'] ?? [],
            'default_per_page' => (int)($dashboardData['site_table_default_limit'] ?? 10),
        ];
    }

    public function renderTable(array $dashboardData): string {
        return $this->renderSiteOverviewTable(
            $dashboardData['site_overview'] ?? [],
            [
                'table_id' => 'site-overview-page',
                'default_per_page' => (int)($dashboardData['site_table_default_limit'] ?? 10),
                'sort_key' => 'registered',
                'sort_direction' => 'desc',
            ]
        );
    }

    /**
     * Website table with server-side sorting and pagination.
     *
     * Options: table_id, default_per_page, sort_key, sort_direction,
     * top_controls_html, show_archived_at, show_deleted_at, and search: with
     * search = true, a search field above the table filters the websites by
     * domain (URL) or title before sorting and pagination. The term is read
     * from the query parameter rrze_msm_<table_id>_search, so every table on
     * a page keeps its own search, and the other query arguments of the page
     * (theme, sort order, rows per page) are kept.
     *
     * @param array<int, array<string, mixed>> $sites
     * @param array<string, mixed> $args
     */
    public function renderSiteOverviewTable(array $sites, array $args = []): string {
        $site = [];
        $tableId = sanitize_key((string)($args['table_id'] ?? 'site-overview'));
        $defaultPerPage = max(1, (int)($args['default_per_page'] ?? 10));
        $sortKey = $this->normalizeSiteTableSortKey((string)($args['sort_key'] ?? 'name'));
        $sortDirection = strtolower((string)($args['sort_direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $topControlsHtml = (string)($args['top_controls_html'] ?? '');
        $showArchivedAt = !empty($args['show_archived_at']);
        $showDeletedAt = !empty($args['show_deleted_at']);
        $searchParameter = 'rrze_msm_' . $tableId . '_search';
        $search = '';
        $serverPagination = [];
        $perPage = 0;

        if (!empty($args['search'])) {
            $search = $this->getSiteSearchTerm($searchParameter);
            $sites = $this->filterSitesBySearch($sites, $search);
            $topControlsHtml = $this->renderTableSearchControl($tableId, $searchParameter, $search) . $topControlsHtml;
        }

        $serverPagination = $this->getServerPaginatedSiteRows($sites, $tableId, $defaultPerPage, $sortKey, $sortDirection);
        $sites = $serverPagination['sites'];
        $perPage = $serverPagination['per_page'];
        $sortKey = $serverPagination['sort_key'];
        $sortDirection = $serverPagination['sort_direction'];

        if (empty($sites)) {
            // The wrapper keeps the anchor of the search form, so the page
            // returns to the table and the search can be changed or reset.
            return '<div id="rrze-msm-site-table-' . esc_attr($tableId) . '" class="rrze-msm-site-table-empty" tabindex="-1">'
                . ($topControlsHtml !== '' ? '<div class="tablenav top rrze-msm-site-table-controls">' . $topControlsHtml . '</div>' : '')
                . $this->renderNotice($search !== ''
                    ? sprintf(
                        /* translators: %s: search term. */
                        __('No websites match “%s”.', 'rrze-multisite-manager'),
                        $search
                    )
                    : __('No entries available.', 'rrze-multisite-manager'))
                . '</div>';
        }

        ob_start();
        echo '<div id="rrze-msm-site-table-' . esc_attr($tableId) . '" class="rrze-msm-site-table-wrap rrze-msm-server-paginated rrze-msm-server-sorted rrze-msm-site-overview-wrap" data-table-id="' . esc_attr($tableId) . '" data-default-per-page="' . esc_attr((string)$defaultPerPage) . '" data-current-page="1" data-sort-key="' . esc_attr($sortKey) . '" data-sort-direction="' . esc_attr($sortDirection) . '" tabindex="-1">';
        echo '<div class="tablenav top rrze-msm-site-table-controls">';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Search control from SiteOverviewWidget::renderSiteSearchControl() (set by Dashboard); it escapes all values.
        echo $topControlsHtml;
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteTablePerPageControl() escapes all values.
        echo $this->renderSiteTablePerPageControl($tableId, 'rrze-msm-overview-per-page-' . $tableId, $defaultPerPage, $perPage);
        echo '</div>';
        echo '<table class="widefat striped rrze-msm-table rrze-msm-site-overview-table rrze-msm-site-hover-actions-table"><caption class="screen-reader-text">' . esc_html((string)($args['caption'] ?? __('Websites', 'rrze-multisite-manager'))) . '</caption>';
        echo '<thead><tr>';
        echo '<th class="rrze-msm-site-branding-column">' . esc_html__('Logo', 'rrze-multisite-manager') . '</th>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteTableSortButton() escapes all values.
        echo '<th>' . $this->renderSiteTableSortButton('name', __('Site', 'rrze-multisite-manager')) . '</th>';
        echo '<th>' . esc_html__('Operational status', 'rrze-multisite-manager') . '</th>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteTableSortButton() escapes all values.
        echo '<th>' . $this->renderSiteTableSortButton('registered', __('Registered', 'rrze-multisite-manager')) . '</th>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteTableSortButton() escapes all values.
        echo '<th>' . $this->renderSiteTableSortButton('last-updated', __('Last updated', 'rrze-multisite-manager')) . '</th>';
        if ($showArchivedAt) {
            echo '<th>' . esc_html__('Archived since', 'rrze-multisite-manager') . '</th>';
        }
        if ($showDeletedAt) {
            echo '<th>' . esc_html__('Marked for deletion since', 'rrze-multisite-manager') . '</th>';
        }
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteTableSortButton() escapes all values.
        echo '<th>' . $this->renderSiteTableSortButton('admin-email', __('Admin email', 'rrze-multisite-manager')) . '</th>';
        echo '<th>' . esc_html__('Users', 'rrze-multisite-manager') . '</th>';
        echo '<th>' . esc_html__('Content', 'rrze-multisite-manager') . '</th>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteTableSortButton() escapes all values.
        echo '<th class="rrze-msm-col-numeric">' . $this->renderSiteTableSortButton('storage', __('Storage', 'rrze-multisite-manager')) . '</th>';
        echo '</tr></thead><tbody>';

        foreach ($sites as $site) {
            $rowClasses = [$this->getSiteRowStatusClass($site)];

            if (!empty($site['storage']['warn_level']) && (string)$site['storage']['warn_level'] === 'critical') {
                $rowClasses[] = 'rrze-msm-site-row-capacity-critical';
            }

            echo '<tr class="' . esc_attr(implode(' ', $rowClasses)) . '"';
            echo ' data-sort-name="' . esc_attr($this->getSiteSortText($site)) . '"';
            echo ' data-sort-registered="' . esc_attr((string)($site['registered_timestamp'] ?? 0)) . '"';
            echo ' data-sort-last-updated="' . esc_attr((string)($site['last_updated_timestamp'] ?? 0)) . '"';
            echo ' data-sort-admin-email="' . esc_attr((string)($site['admin_email_sort'] ?? strtolower((string)($site['admin_email'] ?? '')))) . '"';
            echo ' data-sort-storage="' . esc_attr((string)($site['storage']['used_bytes'] ?? 0)) . '"';
            echo '>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteBranding() escapes all values.
            echo '<td class="rrze-msm-site-branding-cell">' . $this->renderSiteBranding((array)($site['branding'] ?? []), (string)$site['name']) . '</td>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteOverviewTitleAndUrl() escapes all values.
            echo '<td class="rrze-msm-site-overview-site">' . $this->renderSiteOverviewTitleAndUrl($site) . '</td>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderWebsiteOverviewOperationalStatusBadges() escapes all values.
            echo '<td>' . $this->renderWebsiteOverviewOperationalStatusBadges($site) . '</td>';
            echo '<td>' . esc_html($this->formatSiteTimestamp((int)($site['registered_timestamp'] ?? 0))) . '</td>';
            echo '<td>' . esc_html($this->formatSiteTimestamp((int)($site['last_updated_timestamp'] ?? 0))) . '</td>';
            if ($showArchivedAt) {
                echo '<td>' . esc_html($this->formatStatusMetaDate((string)($site['archived_at'] ?? ''))) . '</td>';
            }
            if ($showDeletedAt) {
                echo '<td>' . esc_html($this->formatStatusMetaDate((string)($site['deleted_at'] ?? ''))) . '</td>';
            }
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteAdminEmail() escapes all values.
            echo '<td>' . $this->renderSiteAdminEmail((string)($site['admin_email'] ?? '')) . '</td>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderRoleCounts() escapes all values.
            echo '<td>' . $this->renderRoleCounts((int)($site['id'] ?? 0), (array)($site['role_counts'] ?? [])) . '</td>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderContentCounts() escapes all values.
            echo '<td>' . $this->renderContentCounts((array)($site['content_counts'] ?? [])) . '</td>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderStorageUsage() escapes all values.
            echo '<td class="' . esc_attr(trim('rrze-msm-col-numeric ' . $this->getStorageCellClass((array)($site['storage'] ?? [])))) . '">' . $this->renderStorageUsage((array)($site['storage'] ?? [])) . '</td>';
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

    protected function renderRoleCounts(int $siteId, array $roleCounts): string {
        $admins = (int)($roleCounts['admins'] ?? 0);
        $editors = (int)($roleCounts['editors'] ?? 0);
        $others = (int)($roleCounts['others'] ?? 0);

        return '<div class="rrze-msm-site-meta rrze-msm-role-counts">'
            . $this->renderMetaCount('admin-users', $admins, __('Admins', 'rrze-multisite-manager'), $this->getSiteUsersUrl($siteId, 'administrator'))
            . $this->renderMetaCount('welcome-write-blog', $editors, __('Editors', 'rrze-multisite-manager'), $this->getSiteUsersUrl($siteId, 'editor'))
            . $this->renderMetaCount('groups', $others, __('Other roles', 'rrze-multisite-manager'), $this->getSiteUsersUrl($siteId))
            . '</div>';
    }

    protected function renderContentCounts(array $contentCounts): string {
        $pages = (int)($contentCounts['pages'] ?? 0);
        $posts = (int)($contentCounts['posts'] ?? 0);
        $media = (int)($contentCounts['media'] ?? 0);

        return '<div class="rrze-msm-site-meta rrze-msm-content-counts">'
            . $this->renderMetaCount('media-document', $pages, __('Pages', 'rrze-multisite-manager'))
            . $this->renderMetaCount('admin-post', $posts, __('Posts', 'rrze-multisite-manager'))
            . $this->renderMetaCount('format-image', $media, __('Media', 'rrze-multisite-manager'))
            . '</div>';
    }

    protected function renderMetaCount(string $icon, int $count, string $label, string $url = ''): string {
        $content = '<span class="dashicons dashicons-' . esc_attr($icon) . '" aria-hidden="true"></span><span class="rrze-msm-meta-count-value">' . esc_html(number_format_i18n($count)) . '</span><span class="screen-reader-text">' . esc_html($label . ': ' . number_format_i18n($count)) . '</span>';

        if ($url !== '') {
            return '<a class="rrze-msm-meta-count" href="' . esc_url($url) . '" title="' . esc_attr($label . ': ' . number_format_i18n($count)) . '">' . $content . '</a>';
        }

        return '<span class="rrze-msm-meta-count" title="' . esc_attr($label . ': ' . number_format_i18n($count)) . '">' . $content . '</span>';
    }

    protected function renderStorageUsage(array $storage): string {
        $usedLabel = (string)($storage['used_label'] ?? __('Unknown', 'rrze-multisite-manager'));
        $maxLabel = (string)($storage['max_label'] ?? '');
        $percent = isset($storage['percent']) && is_int($storage['percent']) ? $storage['percent'] : null;
        $html = '<div class="rrze-msm-storage-usage"><strong>' . esc_html($usedLabel) . '</strong>';

        if ($maxLabel !== '') {
            $html .= '<br><span>' . esc_html(sprintf(/* translators: %s: storage limit, shown below the used storage (e.g. "2 GB"). */ __('Limit: %s', 'rrze-multisite-manager'), $maxLabel)) . '</span>';
        }

        if ($percent !== null) {
            /* translators: %d: storage usage percentage. */
            $html .= '<br><span>' . esc_html(sprintf(__('%d%% used', 'rrze-multisite-manager'), $percent)) . '</span>';
        }

        $html .= '</div>';

        return $html;
    }

    protected function getStorageCellClass(array $storage): string {
        $warnLevel = (string)($storage['warn_level'] ?? '');

        if ($warnLevel === 'critical') {
            return 'rrze-msm-storage-cell rrze-msm-storage-cell-critical';
        }

        if ($warnLevel === 'warning') {
            return 'rrze-msm-storage-cell rrze-msm-storage-cell-warning';
        }

        return 'rrze-msm-storage-cell';
    }

    protected function getSiteUsersUrl(int $siteId, string $role = ''): string {
        $args = [
            'role' => $role,
        ];

        if ($role === '') {
            unset($args['role']);
        }

        return add_query_arg($args, get_admin_url($siteId, 'users.php'));
    }

    /**
     * Search term from the query parameter; terms shorter than
     * Config::SITE_TABLE_SEARCH_MIN_LENGTH are ignored.
     */
    public function getSiteSearchTerm(string $parameter): string {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only: navigation, filter and notice parameters, each sanitized or checked against known values; at most one-time notices of the current user are removed. Changes go through admin-post/AJAX handlers with nonce checks.
        $search = isset($_GET[$parameter])
            ? trim(sanitize_text_field(wp_unslash((string)$_GET[$parameter])))
            : '';

        return mb_strlen($search) >= Config::SITE_TABLE_SEARCH_MIN_LENGTH ? $search : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /**
     * Websites whose URL (domain and path) or title contains the search
     * term, ignoring case. An empty term keeps all websites.
     *
     * @param array<int, mixed> $sites
     * @return array<int, array<string, mixed>>
     */
    public function filterSitesBySearch(array $sites, string $search): array {
        $matches = [];
        $site = [];

        if ($search === '') {
            return array_values(array_filter($sites, 'is_array'));
        }

        foreach ($sites as $site) {
            if (!is_array($site)) {
                continue;
            }

            if (mb_stripos((string)($site['url'] ?? ''), $search) !== false || mb_stripos((string)($site['name'] ?? ''), $search) !== false) {
                $matches[] = $site;
            }
        }

        return $matches;
    }

    /**
     * Search form (GET) for a website table. $hiddenArgs are the query
     * arguments the form sends along so the page stays the same; $resetUrl,
     * if given, is shown as "Reset search" while a term is active.
     *
     * @param array<string, string> $hiddenArgs
     */
    public function renderSiteSearchControl(string $inputId, string $parameter, string $search, array $hiddenArgs, string $action = '', string $resetUrl = ''): string {
        $html = '';
        $key = '';
        $value = '';

        $html = '<div class="rrze-msm-site-overview-search"><form method="get" action="' . esc_url($action !== '' ? $action : admin_url('admin.php')) . '">';

        foreach ($hiddenArgs as $key => $value) {
            $html .= '<input type="hidden" name="' . esc_attr((string)$key) . '" value="' . esc_attr((string)$value) . '">';
        }

        $html .= '<label for="' . esc_attr($inputId) . '">' . esc_html__('Search website', 'rrze-multisite-manager') . '</label> '
            . '<input type="search" id="' . esc_attr($inputId) . '" name="' . esc_attr($parameter) . '" value="' . esc_attr($search) . '" minlength="' . esc_attr((string)Config::SITE_TABLE_SEARCH_MIN_LENGTH) . '" placeholder="' . esc_attr__('Domain or title', 'rrze-multisite-manager') . '" required> '
            . '<button type="submit" class="button">' . esc_html__('Search', 'rrze-multisite-manager') . '</button>';

        if ($search !== '' && $resetUrl !== '') {
            $html .= ' <a class="button button-link" href="' . esc_url($resetUrl) . '">' . esc_html__('Reset search', 'rrze-multisite-manager') . '</a>';
        }

        return $html . '</form></div>';
    }

    /**
     * Search form of a website table with the option search = true. It keeps
     * all other query arguments of the current page except the page number of
     * this table, so a new search starts on page 1, and returns to the table.
     */
    protected function renderTableSearchControl(string $tableId, string $parameter, string $search): string {
        $queryArgs = $this->getCurrentQueryArgs([$parameter, 'rrze_msm_' . $tableId . '_page']);
        $anchor = '#' . rawurlencode('rrze-msm-site-table-' . $tableId);

        return $this->renderSiteSearchControl(
            'rrze-msm-site-search-' . $tableId,
            $parameter,
            $search,
            $queryArgs,
            admin_url('admin.php') . $anchor,
            add_query_arg($queryArgs, admin_url('admin.php')) . $anchor
        );
    }

    /**
     * Scalar query arguments of the current request without $exclude,
     * sanitized for reuse in links and hidden form fields.
     *
     * @param array<int, string> $exclude
     * @return array<string, string>
     */
    protected function getCurrentQueryArgs(array $exclude): array {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only: navigation, filter and notice parameters, each sanitized or checked against known values; at most one-time notices of the current user are removed. Changes go through admin-post/AJAX handlers with nonce checks.
        $queryArgs = [];
        $key = '';
        $value = null;

        foreach ($_GET as $key => $value) {
            $key = sanitize_key((string)$key);

            if ($key === '' || !is_scalar($value) || in_array($key, $exclude, true)) {
                continue;
            }

            $queryArgs[$key] = sanitize_text_field(wp_unslash((string)$value));
        }

        return $queryArgs;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }
}
