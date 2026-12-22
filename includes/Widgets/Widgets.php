<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Plugin;
use RRZE\MultisiteManager\Template;
use RRZE\MultisiteManager\Support\WidgetMarkup;

defined('ABSPATH') || exit;

abstract class Widgets {
    protected string $siteRowSortKey = 'name';
    protected bool $siteRowSortDescending = false;
    protected Plugin $plugin;
    protected Config $config;

    public function __construct(Plugin $plugin, Config $config) {
        $this->plugin = $plugin;
        $this->config = $config;
    }

    /**
     * @param string $width     width to show (see resolveWidth()); empty: default width
     * @param string $viewWidth width the current view sets; the width icons
     *                          drop the personal choice when it is picked again
     */
    public function render(Template $template, array $dashboardData, string $width = '', string $viewWidth = ''): string {
        $width = $this->resolveWidth($width);
        $viewWidth = $this->resolveWidth($viewWidth);
        $data = $this->getTemplateData($dashboardData);
        $info = $this->renderInfoPanel($this->getDescription(), $this->getInfoDetails($data));

        return $template->render(
            'widgets/' . $this->getTemplateName(),
            array_merge(
                [
                    'widget_id' => $this->getId(),
                    'widget_title' => $this->getTitle(),
                    'widget_description' => $this->getDescription(),
                    'widget_info' => $info,
                    'widget_classes' => 'rrze-msm-widget-w-' . $width,
                    'widget_controls' => $this->renderControls($width, $viewWidth, $info !== ''),
                ],
                $data
            ),
            $this
        );
    }

    /**
     * Widths this widget can be shown in, keys of Config::WIDGET_WIDTHS,
     * widest first. A widget whose content cannot become narrower returns
     * only ['full'].
     *
     * @return array<int, string>
     */
    public function getAvailableWidths(): array {
        return ['full', 'half'];
    }

    /** Width without a choice of the view or the user. */
    public function getDefaultWidth(): string {
        return 'half';
    }

    /**
     * First of the given widths that this widget supports; otherwise its
     * default width, or its widest width if the default is not available.
     */
    public function resolveWidth(string ...$candidates): string {
        $available = $this->getAvailableWidths();
        $candidate = '';

        foreach ($candidates as $candidate) {
            if ($candidate !== '' && in_array($candidate, $available, true) && isset(Config::WIDGET_WIDTHS[$candidate])) {
                return $candidate;
            }
        }

        return in_array($this->getDefaultWidth(), $available, true) ? $this->getDefaultWidth() : (string)($available[0] ?? 'full');
    }

    /** Label of a width, e.g. "50 %". */
    public static function getWidthLabel(string $width): string {
        $labels = [
            /* translators: Width of a dashboard widget. */
            'full' => __('100 %', 'rrze-multisite-manager'),
            /* translators: Width of a dashboard widget. */
            'half' => __('50 %', 'rrze-multisite-manager'),
            /* translators: Width of a dashboard widget (one third). */
            'third' => __('33 %', 'rrze-multisite-manager'),
            /* translators: Width of a dashboard widget. */
            'quarter' => __('25 %', 'rrze-multisite-manager'),
        ];

        return $labels[$width] ?? $width;
    }

    /**
     * Further explanations shown below the description in the info panel,
     * e.g. what each status means: list of ['label' => ..., 'text' => ...].
     *
     * @param array<string, mixed> $templateData data from getTemplateData()
     * @return array<int, array{label: string, text: string}>
     */
    // Default without details; subclasses use $templateData.
    // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
    protected function getInfoDetails(array $templateData): array {
        return [];
    }

    /** ID of the info panel of this widget (one widget per id on a page). */
    protected function getInfoPanelId(): string {
        return 'rrze-msm-widget-info-' . sanitize_html_class($this->getId());
    }

    /**
     * Info panel below the title (user decision 11.12.2026): the description
     * and further explanations are hidden until the info button in the
     * controls opens them, so they no longer take up space on every visit.
     * Empty without description and details; then there is no info button.
     *
     * @param array<int, array<string, string>> $details
     */
    public function renderInfoPanel(string $description, array $details): string {
        $html = '';
        $detail = [];

        if (trim($description) !== '') {
            $html .= '<p>' . esc_html($description) . '</p>';
        }

        if ($details !== []) {
            $html .= '<dl class="rrze-msm-widget-info-details">';

            foreach ($details as $detail) {
                $html .= '<dt>' . esc_html((string)($detail['label'] ?? '')) . '</dt><dd>' . esc_html((string)($detail['text'] ?? '')) . '</dd>';
            }

            $html .= '</dl>';
        }

        if ($html === '') {
            return '';
        }

        return '<div class="rrze-msm-widget-info" id="' . esc_attr($this->getInfoPanelId()) . '" hidden>' . $html . '</div>';
    }

    /**
     * Controls at the top right of every dashboard widget: the info button
     * (if the widget has an info panel), one icon per available width (only
     * if there is a choice) and the two move buttons.
     */
    public function renderControls(string $width, string $viewWidth, bool $hasInfo = false): string {
        $widths = array_values(array_filter($this->getAvailableWidths(), static fn(string $key): bool => isset(Config::WIDGET_WIDTHS[$key])));
        $html = '<div class="rrze-msm-widget-controls" data-width-count="' . (count($widths) > 1 ? count($widths) : 0) . '" data-has-info="' . ($hasInfo ? '1' : '0') . '">';
        $key = '';

        if ($hasInfo) {
            $html .= '<button type="button" class="rrze-msm-widget-info-toggle" aria-expanded="false" aria-controls="' . esc_attr($this->getInfoPanelId()) . '" title="' . esc_attr__('About this widget', 'rrze-multisite-manager') . '">'
                . $this->getInfoIcon()
                . '<span class="screen-reader-text">' . esc_html(sprintf(
                    /* translators: %s: widget title. */
                    __('About this widget: %s', 'rrze-multisite-manager'),
                    $this->getTitle()
                )) . '</span></button>';
        }

        if (count($widths) > 1) {
            $html .= '<div class="rrze-msm-widget-widths" role="group" aria-label="' . esc_attr__('Widget width', 'rrze-multisite-manager') . '" data-view-width="' . esc_attr($viewWidth) . '">';

            foreach ($widths as $key) {
                $html .= '<button type="button" class="rrze-msm-widget-width" data-width="' . esc_attr($key) . '" aria-pressed="' . ($key === $width ? 'true' : 'false') . '" title="' . esc_attr(sprintf(
                    /* translators: %s: width, e.g. "50 %". */
                    __('Width: %s', 'rrze-multisite-manager'),
                    self::getWidthLabel($key)
                )) . '">' . $this->getWidthIcon($key) . '<span class="screen-reader-text">' . esc_html(sprintf(
                    /* translators: %s: width, e.g. "50 %". */
                    __('Width: %s', 'rrze-multisite-manager'),
                    self::getWidthLabel($key)
                )) . '</span></button>';
            }

            $html .= '</div>';
        }

        $html .= '<button type="button" class="rrze-msm-widget-move rrze-msm-widget-move-up" data-direction="up" aria-label="' . esc_attr__('Move widget up', 'rrze-multisite-manager') . '">' . $this->getMoveIcon('up') . '</button>';
        $html .= '<button type="button" class="rrze-msm-widget-move rrze-msm-widget-move-down" data-direction="down" aria-label="' . esc_attr__('Move widget down', 'rrze-multisite-manager') . '">' . $this->getMoveIcon('down') . '</button>';

        return $html . '</div>';
    }

    /**
     * Key figures as stat tiles in the style of the StatTile of the RRZE
     * WordPress Design System, without trend (delta) and sparkline: label in
     * small capitals, value large. Tiles: label, value (numbers are
     * formatted), optional detail line and key_class (status colour shown as
     * a small key before the label, never on the value).
     */
    public function renderStatTiles(array $tiles): string {
        return WidgetMarkup::statTiles($tiles);
    }

    /**
     * Message inside a widget in the style of the Notice of the RRZE WordPress
     * Design System (@wordpress/components Notice): coloured surface, frame
     * and text per status, 12px padding, 8px radius, text 13/20. Used for
     * missing data, notes on the data, warnings and errors. Status: info
     * (default; missing data, notes), success (a good result, e.g. nothing
     * to do), warning (incomplete or noteworthy data), error (data cannot be
     * read). Warnings and errors start with a hidden "Warning:" or "Error:",
     * so the status is not conveyed by colour alone. Optional action: one
     * link (url, label) below the text, like the actions of the Notice.
     * The message is plain text and is escaped here.
     *
     * @param array{url?: string, label?: string} $action
     */
    public function renderNotice(string $message, string $status = 'info', array $action = []): string {
        return WidgetMarkup::notice($message, $status, $action);
    }

    /**
     * Kind of content the widget shows: "chart", "table", "figures" (stat
     * tiles) or "" (none of these, e.g. theme cards). Shown as information in
     * the view management only, not in the title of the widget (user decision
     * 11.12.2026): on the dashboard the content itself shows what it is.
     */
    public function getContentType(): string {
        return '';
    }

    /** Name of a content type for the view management, "" for none. */
    public static function getContentTypeLabel(string $type): string {
        if ($type === 'chart') {
            return _x('Chart', 'widget content type', 'rrze-multisite-manager');
        }

        if ($type === 'table') {
            return _x('Table', 'widget content type', 'rrze-multisite-manager');
        }

        if ($type === 'figures') {
            return _x('Key figures', 'widget content type', 'rrze-multisite-manager');
        }

        return '';
    }

    /** Fine frame with the occupied share filled, e.g. the left half for 50 %. */
    protected function getWidthIcon(string $width): string {
        $share = (Config::WIDGET_WIDTHS[$width] ?? 12) / 12;
        $inner = max(1.5, round(10 * $share, 1));

        return '<svg class="rrze-msm-widget-width-icon" viewBox="0 0 14 10" width="14" height="10" aria-hidden="true" focusable="false">'
            . '<rect x="0.6" y="0.6" width="12.8" height="8.8" rx="1.5" fill="none" stroke="currentColor" stroke-width="1.2" />'
            . '<rect x="2" y="2" width="' . esc_attr((string)$inner) . '" height="6" rx="0.5" fill="currentColor" />'
            . '</svg>';
    }

    /** Info icon: "i" in a circle, drawn as fine lines like the other controls. */
    protected function getInfoIcon(): string {
        return '<svg class="rrze-msm-widget-info-icon" viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false">'
            . '<circle cx="8" cy="8" r="6.2" fill="none" stroke="currentColor" stroke-width="1.4" />'
            . '<line x1="8" y1="7.2" x2="8" y2="11.2" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" />'
            . '<circle cx="8" cy="4.9" r="0.95" fill="currentColor" />'
            . '</svg>';
    }

    /** Thin chevron in the line style of the width icons. */
    protected function getMoveIcon(string $direction): string {
        $points = $direction === 'up' ? '3,9.5 8,4.5 13,9.5' : '3,6.5 8,11.5 13,6.5';

        return '<svg class="rrze-msm-widget-move-icon" viewBox="0 0 16 16" width="16" height="16" aria-hidden="true" focusable="false">'
            . '<polyline points="' . $points . '" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" />'
            . '</svg>';
    }

    public function getStatusBadgesHtml(array $statusItems): string {
        $html = '';
        $statusItem = [];

        foreach ($statusItems as $statusItem) {
            $url = isset($statusItem['url']) ? (string)$statusItem['url'] : '';
            $statusClass = isset($statusItem['status_class'])
                ? sanitize_html_class((string)$statusItem['status_class'])
                : '';
            $classes = 'rrze-msm-badge rrze-msm-badge-' . esc_attr((string)$statusItem['accent'])
                . ($statusClass !== '' ? ' ' . $statusClass : '');

            if ($url !== '') {
                $html .= '<a class="' . $classes . ' rrze-msm-badge-link" href="' . esc_url($url) . '">' . esc_html((string)$statusItem['label']) . '</a> ';
                continue;
            }

            $html .= '<span class="' . $classes . '">' . esc_html((string)$statusItem['label']) . '</span> ';
        }

        return trim($html);
    }

    public function renderActionsForSite(array $site, string $displayMode = 'text'): string {
        return $this->renderSiteActions($site, $displayMode);
    }

    protected function getSiteStatusCssClass(string $status): string {
        return Config::EXTENSION_STATUS_KEY_CLASSES[$status] ?? 'rrze-msm-status-automatic';
    }

    protected function getSiteRowStatusClass(array $site, bool $useOperationalStatus = false): string {
        if ($useOperationalStatus) {
            $operationalStatus = sanitize_key((string)($site['operational_status'] ?? ''));
            $operationalStatus = match ($operationalStatus) {
                'healthy' => 'technically_reachable',
                'unreachable' => 'technically_unreachable',
                'not_scheduled' => 'automatic',
                default => $operationalStatus,
            };

            return $this->getSiteStatusCssClass($operationalStatus);
        }

        if (!empty($site['is_deleted'])) {
            return $this->getSiteStatusCssClass('deleted');
        }

        if (!empty($site['is_spam'])) {
            return $this->getSiteStatusCssClass('blocked');
        }

        if (!empty($site['is_archived'])) {
            return $this->getSiteStatusCssClass('archived');
        }

        if (array_key_exists('is_public', $site) && empty($site['is_public'])) {
            return $this->getSiteStatusCssClass('active_private');
        }

        return $this->getSiteStatusCssClass('active_public');
    }

    public function renderThemeCard(array $theme, array $args = []): string {
        $linkTitle = !isset($args['link_title']) || !empty($args['link_title']);
        $showSites = !isset($args['show_sites']) || !empty($args['show_sites']);
        $title = (string)($theme['name'] ?? '');
        $detailUrl = $linkTitle ? $this->getThemeDetailsPageUrl((string)($theme['stylesheet'] ?? '')) : '';
        $themeUrl = (string)($theme['theme_uri'] ?? '');
        $author = (string)($theme['author'] ?? '');
        $authorUrl = (string)($theme['author_url'] ?? '');
        $siteCount = (int)($theme['site_count'] ?? 0);
        $html = '';

        $html .= '<div class="rrze-msm-site-theme-card">';
        $html .= '<div class="rrze-msm-site-theme-screenshot">';

        if (!empty($theme['screenshot'])) {
            $html .= '<img src="' . esc_url((string)$theme['screenshot']) . '" alt="' . esc_attr($title) . '">';
        } else {
            $html .= '<span class="rrze-msm-site-branding-empty">' . esc_html__('No screenshot available', 'rrze-multisite-manager') . '</span>';
        }

        $html .= '</div>';
        $html .= '<div class="rrze-msm-site-theme-details">';

        if ($detailUrl !== '') {
            $html .= '<h3><a href="' . esc_url($detailUrl) . '">' . esc_html($title) . '</a></h3>';
        } else {
            $html .= '<h3>' . esc_html($title) . '</h3>';
        }

        if (!empty($theme['version'])) {
            $html .= '<p><strong>' . esc_html__('Version:', 'rrze-multisite-manager') . '</strong> ' . esc_html((string)$theme['version']) . '</p>';
        }

        if (!empty($theme['description'])) {
            $html .= '<p>' . esc_html((string)$theme['description']) . '</p>';
        }

        if (!empty($theme['status']) && is_array($theme['status'])) {
            $html .= '<div class="rrze-msm-theme-badges">' . $this->getStatusBadgesHtml((array)$theme['status']) . '</div>';
        }

        if ($author !== '') {
            $html .= '<p><strong>' . esc_html__('Author:', 'rrze-multisite-manager') . '</strong> ';

            if ($authorUrl !== '') {
                $html .= '<a href="' . esc_url($authorUrl) . '">' . esc_html($author) . '</a>';
            } else {
                $html .= esc_html($author);
            }

            $html .= '</p>';
        }

        if ($themeUrl !== '') {
            $html .= '<p><strong>' . esc_html__('Theme URL:', 'rrze-multisite-manager') . '</strong> <a href="' . esc_url($themeUrl) . '">' . esc_html($themeUrl) . '</a></p>';
        }

        if ($showSites && $siteCount > 0) {
            /* translators: %d: number of websites using the theme. */
            $html .= '<p><strong>' . esc_html(sprintf(_n('%d website uses this theme.', '%d websites use this theme.', $siteCount, 'rrze-multisite-manager'), $siteCount)) . '</strong></p>';
            $html .= $this->renderThemeSitesHtml($theme);
        }

        $html .= '</div>';
        $html .= '</div>';

        return $html;
    }

    public function renderSiteTable(array $sites, array $args = []): string {
        $site = [];
        $tableId = sanitize_key((string)($args['table_id'] ?? 'sites'));
        $defaultPerPage = max(1, (int)($args['default_per_page'] ?? 10));
        $sortKey = $this->normalizeSiteTableSortKey((string)($args['sort_key'] ?? 'name'));
        $sortDirection = strtolower((string)($args['sort_direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        // Rows are sorted on the server across all pages; sorting only the
        // rows of the current page in the browser would show a wrong order.
        $serverPagination = $this->getServerPaginatedSiteRows($sites, $tableId, $defaultPerPage, $sortKey, $sortDirection);
        $sites = $serverPagination['sites'];
        $perPage = $serverPagination['per_page'];
        $sortKey = $serverPagination['sort_key'];
        $sortDirection = $serverPagination['sort_direction'];

        if (empty($sites)) {
            return $this->renderNotice(__('No entries available.', 'rrze-multisite-manager'));
        }

        ob_start();
        echo '<div id="rrze-msm-site-table-' . esc_attr($tableId) . '" class="rrze-msm-site-table-wrap rrze-msm-server-paginated rrze-msm-server-sorted" data-table-id="' . esc_attr($tableId) . '" data-default-per-page="' . esc_attr((string)$defaultPerPage) . '" data-current-page="1" data-sort-key="' . esc_attr($sortKey) . '" data-sort-direction="' . esc_attr($sortDirection) . '" tabindex="-1">';
        echo '<div class="tablenav top">';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteTablePerPageControl() escapes all values.
        echo $this->renderSiteTablePerPageControl($tableId, 'rrze-msm-per-page-' . $tableId, $defaultPerPage, $perPage);
        echo '</div>';
        echo '<table class="widefat striped rrze-msm-table rrze-msm-site-hover-actions-table"><caption class="screen-reader-text">' . esc_html((string)($args['caption'] ?? __('Websites', 'rrze-multisite-manager'))) . '</caption>';
        echo '<thead><tr>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteTableSortButton() escapes all values.
        echo '<th>' . $this->renderSiteTableSortButton('name', __('Site', 'rrze-multisite-manager')) . '</th>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteTableSortButton() escapes all values.
        echo '<th>' . $this->renderSiteTableSortButton('registered', __('Registered', 'rrze-multisite-manager')) . '</th>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteTableSortButton() escapes all values.
        echo '<th>' . $this->renderSiteTableSortButton('last-updated', __('Last updated', 'rrze-multisite-manager')) . '</th>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteTableSortButton() escapes all values.
        echo '<th>' . $this->renderSiteTableSortButton('admin-email', __('Admin email', 'rrze-multisite-manager')) . '</th>';
        echo '</tr></thead><tbody>';

        foreach ($sites as $site) {
            $rowClasses = [$this->getSiteRowStatusClass($site)];

            if (!empty($site['highlight_inactive'])) {
                $rowClasses[] = 'rrze-msm-site-row-inactive';
            }

            echo '<tr class="' . esc_attr(implode(' ', $rowClasses)) . '"';
            echo ' data-sort-name="' . esc_attr($this->getSiteSortText($site)) . '"';
            echo ' data-sort-registered="' . esc_attr((string)($site['registered_timestamp'] ?? 0)) . '"';
            echo ' data-sort-last-updated="' . esc_attr((string)($site['last_updated_timestamp'] ?? 0)) . '"';
            echo ' data-sort-admin-email="' . esc_attr((string)($site['admin_email_sort'] ?? strtolower((string)($site['admin_email'] ?? '')))) . '"';
            echo '>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteOverviewTitleAndUrl() escapes all values.
            echo '<td class="rrze-msm-site-overview-site">' . $this->renderSiteOverviewTitleAndUrl($site) . '</td>';
            echo '<td>' . esc_html($this->formatSiteTimestamp((int)($site['registered_timestamp'] ?? 0))) . '</td>';
            echo '<td>' . esc_html($this->formatSiteTimestamp((int)($site['last_updated_timestamp'] ?? 0))) . '</td>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteAdminEmail() escapes all values.
            echo '<td>' . $this->renderSiteAdminEmail((string)($site['admin_email'] ?? '')) . '</td>';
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

    /**
     * Returns the HTML elements used by the internally generated site tables.
     *
     * @return array<string, array<string, bool>>
     */
    protected function getWidgetTableAllowedHtml(): array {
        $allowedHtml = wp_kses_allowed_html('post');

        $allowedHtml['div'] = [
            'class' => true,
            'id' => true,
            'data-*' => true,
            'aria-*' => true,
            'tabindex' => true,
        ];
        $allowedHtml['table'] = ['class' => true];
        $allowedHtml['thead'] = ['class' => true];
        $allowedHtml['tbody'] = ['class' => true];
        // data-sort-* carries the sort values of the row; without it the
        // script falls back to the visible cell text.
        $allowedHtml['tr'] = ['class' => true, 'data-*' => true];
        $allowedHtml['th'] = ['class' => true, 'scope' => true];
        $allowedHtml['td'] = ['class' => true, 'colspan' => true, 'rowspan' => true];
        $allowedHtml['select'] = ['class' => true, 'id' => true, 'aria-label' => true];
        $allowedHtml['option'] = ['value' => true, 'selected' => true];
        $allowedHtml['form'] = ['class' => true, 'method' => true, 'action' => true];
        $allowedHtml['input'] = ['type' => true, 'class' => true, 'name' => true, 'value' => true];
        $allowedHtml['button'] = [
            'type' => true,
            'class' => true,
            'data-*' => true,
            'aria-*' => true,
            'disabled' => true,
        ];
        $allowedHtml['a'] = [
            'class' => true,
            'href' => true,
            'title' => true,
            'aria-label' => true,
            'target' => true,
            'rel' => true,
            'data-*' => true,
        ];
        $allowedHtml['span'] = [
            'class' => true,
            'title' => true,
            'aria-hidden' => true,
        ];

        return $allowedHtml;
    }

    public function renderStatusSiteTable(array $sites, array $args = []): string {
        $site = [];
        $tableId = sanitize_key((string)($args['table_id'] ?? 'status-sites'));
        $defaultPerPage = max(1, (int)($args['default_per_page'] ?? 10));
        $statusType = (string)($args['status_type'] ?? 'archive');
        $sortKey = $this->normalizeSiteTableSortKey((string)($args['sort_key'] ?? 'last-updated'));
        $sortDirection = strtolower((string)($args['sort_direction'] ?? 'desc')) === 'asc' ? 'asc' : 'desc';
        $statusDefinitions = [
            'archive' => [__('Archived since', 'rrze-multisite-manager'), 'archived_at'],
            'spam' => [__('Blocked since', 'rrze-multisite-manager'), 'spam_at'],
            'deleted' => [__('Marked for deletion since', 'rrze-multisite-manager'), 'deleted_at'],
        ];
        [$statusLabel, $statusMetaKey] = $statusDefinitions[$statusType] ?? $statusDefinitions['archive'];
        $serverPagination = $this->getServerPaginatedSiteRows($sites, $tableId, $defaultPerPage, $sortKey, $sortDirection);
        $sites = $serverPagination['sites'];
        $perPage = $serverPagination['per_page'];
        $sortKey = $serverPagination['sort_key'];
        $sortDirection = $serverPagination['sort_direction'];

        if (empty($sites)) {
            return $this->renderNotice(__('No entries available.', 'rrze-multisite-manager'));
        }

        ob_start();
        echo '<div id="rrze-msm-site-table-' . esc_attr($tableId) . '" class="rrze-msm-site-table-wrap rrze-msm-server-paginated rrze-msm-server-sorted rrze-msm-status-site-table-wrap" data-table-id="' . esc_attr($tableId) . '" data-default-per-page="' . esc_attr((string)$defaultPerPage) . '" data-current-page="1" data-sort-key="' . esc_attr($sortKey) . '" data-sort-direction="' . esc_attr($sortDirection) . '" tabindex="-1">';
        echo '<div class="tablenav top">';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteTablePerPageControl() escapes all values.
        echo $this->renderSiteTablePerPageControl($tableId, 'rrze-msm-status-per-page-' . $tableId, $defaultPerPage, $perPage);
        echo '</div>';
        echo '<table class="widefat striped rrze-msm-table rrze-msm-status-site-table rrze-msm-site-hover-actions-table"><caption class="screen-reader-text">' . esc_html((string)($args['caption'] ?? __('Websites', 'rrze-multisite-manager'))) . '</caption>';
        echo '<thead><tr>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteTableSortButton() escapes all values.
        echo '<th>' . $this->renderSiteTableSortButton('name', __('Site', 'rrze-multisite-manager')) . '</th>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteTableSortButton() escapes all values.
        echo '<th>' . $this->renderSiteTableSortButton('registered', __('Registered', 'rrze-multisite-manager')) . '</th>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteTableSortButton() escapes all values.
        echo '<th>' . $this->renderSiteTableSortButton('last-updated', __('Last updated', 'rrze-multisite-manager')) . '</th>';
        echo '<th>' . esc_html($statusLabel) . '</th>';
        echo '<th>' . esc_html__('By', 'rrze-multisite-manager') . '</th>';
        echo '<th>' . esc_html__('Note', 'rrze-multisite-manager') . '</th>';
        echo '</tr></thead><tbody>';

        foreach ($sites as $site) {
            echo '<tr class="' . esc_attr($this->getSiteRowStatusClass($site)) . '"';
            echo ' data-sort-name="' . esc_attr($this->getSiteSortText($site)) . '"';
            echo ' data-sort-registered="' . esc_attr((string)($site['registered_timestamp'] ?? 0)) . '"';
            echo ' data-sort-last-updated="' . esc_attr((string)($site['last_updated_timestamp'] ?? 0)) . '"';
            echo ' data-sort-admin-email=""';
            echo '>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteOverviewTitleAndUrl() escapes all values.
            echo '<td class="rrze-msm-site-overview-site">' . $this->renderSiteOverviewTitleAndUrl($site) . '</td>';
            echo '<td>' . esc_html($this->formatSiteTimestamp((int)($site['registered_timestamp'] ?? 0))) . '</td>';
            echo '<td>' . esc_html($this->formatSiteTimestamp((int)($site['last_updated_timestamp'] ?? 0))) . '</td>';
            echo '<td>' . esc_html($this->formatStatusMetaDate((string)($site[$statusMetaKey] ?? ''))) . '</td>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderStatusUser() escapes all values.
            echo '<td>' . $this->renderStatusUser((int)($site['status_user_id'] ?? 0)) . '</td>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderStatusNote() escapes all values.
            echo '<td>' . $this->renderStatusNote((string)($site['status_note'] ?? '')) . '</td>';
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

    public function renderOperationalStatusSiteTable(array $sites, array $args = []): string {
        $site = [];
        $tableId = sanitize_key((string)($args['table_id'] ?? 'operational-status-sites'));
        $defaultPerPage = max(1, (int)($args['default_per_page'] ?? 10));
        $sortKey = $this->normalizeSiteTableSortKey((string)($args['sort_key'] ?? 'name'));
        $sortDirection = strtolower((string)($args['sort_direction'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $topControlsHtml = (string)($args['top_controls_html'] ?? '');
        // Both columns show when the website entered its current operational
        // status (MonitoringService sets the date on every status change).
        $statusSinceLabel = '';

        if (!empty($args['show_dns_missing_since'])) {
            $statusSinceLabel = __('DNS missing since', 'rrze-multisite-manager');
        } elseif (!empty($args['show_status_since'])) {
            $statusSinceLabel = __('Status since', 'rrze-multisite-manager');
        }

        $serverPagination = $this->getServerPaginatedSiteRows($sites, $tableId, $defaultPerPage);
        $sites = $serverPagination['sites'];
        $perPage = $serverPagination['per_page'];

        if (empty($sites)) {
            return ($topControlsHtml !== '' ? '<div class="tablenav top rrze-msm-site-table-controls">' . $topControlsHtml . '</div>' : '')
                . $this->renderNotice(__('No problematic websites found.', 'rrze-multisite-manager'), 'success');
        }

        ob_start();
        echo '<div id="rrze-msm-site-table-' . esc_attr($tableId) . '" class="rrze-msm-site-table-wrap rrze-msm-server-paginated rrze-msm-status-site-table-wrap" data-table-id="' . esc_attr($tableId) . '" data-default-per-page="' . esc_attr((string)$defaultPerPage) . '" data-current-page="1" data-sort-key="' . esc_attr($sortKey) . '" data-sort-direction="' . esc_attr($sortDirection) . '" tabindex="-1">';
        echo '<div class="tablenav top rrze-msm-site-table-controls">';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Search control from SiteOverviewWidget::renderSiteSearchControl() (set by Dashboard); it escapes all values.
        echo $topControlsHtml;
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteTablePerPageControl() escapes all values.
        echo $this->renderSiteTablePerPageControl($tableId, 'rrze-msm-operational-per-page-' . $tableId, $defaultPerPage, $perPage);
        echo '</div>';
        echo '<table class="widefat striped rrze-msm-table rrze-msm-status-site-table rrze-msm-site-hover-actions-table"><caption class="screen-reader-text">' . esc_html((string)($args['caption'] ?? __('Websites', 'rrze-multisite-manager'))) . '</caption>';
        echo '<thead><tr>';
        echo '<th class="rrze-msm-site-branding-column">' . esc_html__('Logo', 'rrze-multisite-manager') . '</th>';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteTableSortButton() escapes all values.
        echo '<th>' . $this->renderSiteTableSortButton('name', __('Site', 'rrze-multisite-manager')) . '</th>';
        echo '<th>' . esc_html__('Operational status', 'rrze-multisite-manager') . '</th>';
        echo '<th>' . esc_html__('DNS', 'rrze-multisite-manager') . '</th>';
        echo '<th>' . esc_html__('HTTP', 'rrze-multisite-manager') . '</th>';
        echo '<th>' . esc_html__('Last check', 'rrze-multisite-manager') . '</th>';
        if ($statusSinceLabel !== '') {
            echo '<th>' . esc_html($statusSinceLabel) . '</th>';
        }
        echo '<th>' . esc_html__('Note', 'rrze-multisite-manager') . '</th>';
        echo '</tr></thead><tbody>';

        foreach ($sites as $site) {
            echo '<tr class="' . esc_attr($this->getSiteRowStatusClass($site, true)) . '"';
            echo ' data-sort-name="' . esc_attr($this->getSiteSortText($site)) . '"';
            echo ' data-sort-registered="0"';
            echo ' data-sort-last-updated="' . esc_attr((string)$this->getStatusMetaTimestamp((string)($site['last_availability_check'] ?? ''))) . '"';
            echo ' data-sort-admin-email=""';
            echo '>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteBranding() escapes all values.
            echo '<td class="rrze-msm-site-branding-cell">' . $this->renderSiteBranding((array)($site['branding'] ?? []), (string)$site['name']) . '</td>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderSiteOverviewTitleAndUrl() escapes all values.
            echo '<td class="rrze-msm-site-overview-site">' . $this->renderSiteOverviewTitleAndUrl($site) . '</td>';
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderWebsiteOverviewOperationalStatusBadges() escapes all values.
            echo '<td>' . $this->renderWebsiteOverviewOperationalStatusBadges($site) . '</td>';
            echo '<td>' . esc_html((string)($site['dns_status_label'] ?? __('Not set', 'rrze-multisite-manager'))) . '</td>';
            echo '<td>' . esc_html((string)($site['http_status_label'] ?? __('Not set', 'rrze-multisite-manager'))) . '</td>';
            echo '<td>' . esc_html($this->formatStatusMetaDate((string)($site['last_availability_check'] ?? ''))) . '</td>';
            if ($statusSinceLabel !== '') {
                echo '<td>' . esc_html($this->formatStatusMetaDate((string)($site['operational_status_changed_at'] ?? ''))) . '</td>';
            }
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderStatusNote() escapes all values.
            echo '<td>' . $this->renderStatusNote((string)($site['monitoring_note'] ?? '')) . '</td>';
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

    /**
     * Ring chart in the style of the PieChart of the RRZE WordPress Design
     * System (variant "donut"): SVG ring (inner radius 60 %) with 2px gaps in
     * surface colour, start at 12 o'clock, clockwise, share inside a slice
     * from 8 %, total with unit and label in the centre, legend with key,
     * name, absolute value and share. Slices are focusable; hover or focus
     * highlights the matching legend row and vice versa (initPieCharts()).
     *
     * The colours and the number of slices stay with the widgets (status
     * colours, own palettes); the limit of the design system to four series
     * colours is deliberately not adopted (decision of the user).
     *
     * Args: aggregate_small_items (default true), website_counts (values are numbers of websites, all rows
     * including "Other" are labelled "12 websites"),
     * center_title/center_value (centre of the ring; without them the centre
     * shows the sum of the values as "Total").
     */
    public function renderPieChart(array $items, string $emptyMessage, array $args = []): string {
        $layout = Config::PIE_CHART_LAYOUT;
        $size = (int)$layout['size'];
        $radius = (float)$layout['radius'];
        $innerRadius = $radius * (float)$layout['inner_radius'];
        $center = $size / 2;
        $totalTitle = trim((string)($args['center_title'] ?? ''));
        $totalValue = trim((string)($args['center_value'] ?? ''));
        $item = [];
        $index = 0;
        $total = 0;
        $angle = -M_PI / 2;
        $sweep = 0.0;
        $percents = [];
        $colors = [];
        $parts = [];
        $label = '';
        $valueLabel = '';
        $percent = 0;
        $position = [];
        $slices = '';
        $labels = '';
        $legend = '';
        $style = '';

        if (!array_key_exists('aggregate_small_items', $args) || !empty($args['aggregate_small_items'])) {
            $items = $this->normalizePieChartItems($items);
        }

        $items = array_values(array_filter($items, static fn($entry): bool => is_array($entry) && (int)($entry['value'] ?? 0) > 0));
        $items = $this->assignCategoryColors($items);

        if (!empty($args['website_counts'])) {
            $items = $this->formatWebsiteUsageItems($items);
        }

        foreach ($items as $item) {
            $total += (int)$item['value'];
        }

        if ($total <= 0) {
            return $this->renderNotice($emptyMessage, (string)($args['empty_status'] ?? 'info'));
        }

        $percents = $this->getPieDisplayPercents($items);

        foreach ($items as $index => $item) {
            $colors = $this->getPieItemColors($item);
            $label = (string)($item['label'] ?? '');
            $valueLabel = (string)($item['value_label'] ?? number_format_i18n((int)$item['value']));
            $percent = (int)($percents[$index] ?? 0);
            $sweep = ((int)$item['value'] / $total) * 2 * M_PI;
            $style = '--rrze-msm-series:' . $colors['light'] . ';--rrze-msm-series-dark:' . $colors['dark']
                . ';--rrze-msm-ink:' . $this->getPieInkColor($colors['light']) . ';--rrze-msm-ink-dark:' . $this->getPieInkColor($colors['dark']);
            $parts[] = $label . ' ' . $percent . ' %';

            $slices .= '<path d="' . esc_attr((int)$item['value'] >= $total
                    ? $this->getRingPath($center, $radius, $innerRadius)
                    : $this->getRingSlicePath($center, $radius, $innerRadius, $angle, $angle + $sweep)) . '"'
                . ((int)$item['value'] >= $total ? ' fill-rule="evenodd"' : '')
                . ' class="rrze-msm-pie-slice rrze-msm-trend-series" style="' . esc_attr($style) . '" data-pie-index="' . $index . '" tabindex="0" role="img" aria-label="' . esc_attr(sprintf(
                    /* translators: 1: name of a pie slice, 2: its value, 3: its share in percent. */
                    __('%1$s: %2$s, %3$s %%', 'rrze-multisite-manager'),
                    $label,
                    $valueLabel,
                    number_format_i18n($percent)
                )) . '" />';

            if ($percent >= (int)$layout['label_min_percent']) {
                $position = $this->getPiePoint($center, $radius * (float)$layout['label_radius'], $angle + $sweep / 2);
                // HTML above the SVG instead of SVG text, so the share keeps
                // its font size however large the circle is drawn.
                $labels .= '<span class="rrze-msm-pie-slice-label rrze-msm-trend-series" style="' . esc_attr($style . ';left:' . round($position[0] / $size * 100, 2) . '%;top:' . round($position[1] / $size * 100, 2) . '%') . '" aria-hidden="true">' . esc_html(number_format_i18n($percent) . ' %') . '</span>';
            }

            if (empty($item['hide_legend'])) {
                $legend .= '<li data-pie-index="' . $index . '">'
                    . '<span class="rrze-msm-pie-key rrze-msm-trend-series" style="' . esc_attr($style) . '" aria-hidden="true"></span>'
                    . '<span class="rrze-msm-pie-name">' . esc_html($label) . '</span>'
                    . '<span class="rrze-msm-pie-value">' . esc_html($valueLabel) . '</span>'
                    . '<span class="rrze-msm-pie-share">' . esc_html(number_format_i18n($percent) . ' %') . '</span>'
                    . '</li>';
            }

            $angle += $sweep;
        }

        // Centre of the ring: total with unit and its label. Without values
        // from the widget the sum of the slices, as website count if the
        // values are websites.
        if ($totalTitle === '' && $totalValue === '') {
            $totalTitle = __('Total', 'rrze-multisite-manager');
            $totalValue = !empty($args['website_counts'])
                ? (string)($this->formatWebsiteUsageItems([['value' => $total]])[0]['value_label'] ?? number_format_i18n($total))
                : number_format_i18n($total);
        }

        $centerHtml = '<div class="rrze-msm-pie-center">'
            . '<span class="rrze-msm-pie-center-value">' . esc_html($totalValue) . '</span>'
            . ($totalTitle !== '' ? '<span class="rrze-msm-pie-center-title">' . esc_html($totalTitle) . '</span>' : '')
            . '</div>';

        return '<div class="rrze-msm-pie rrze-msm-pie-donut">'
            . '<div class="rrze-msm-pie-figure">'
            . '<svg viewBox="0 0 ' . $size . ' ' . $size . '" role="group" aria-label="' . esc_attr(sprintf(
                /* translators: %s: list of slices with their share, e.g. "Active 80 %, Archived 20 %". */
                __('Shares: %s', 'rrze-multisite-manager'),
                implode(', ', $parts)
            )) . '" focusable="false">' . $slices . '</svg>' . $centerHtml . $labels
            . '</div>'
            . '<ul class="rrze-msm-pie-legend" aria-label="' . esc_attr__('Legend with values', 'rrze-multisite-manager') . '">' . $legend . '</ul>'
            . '</div>';
    }

    /**
     * Colours categories without a status meaning from
     * Config::CATEGORY_CHART_COLORS. "series-N" names a fixed slot; "category"
     * (and the older "theme-N" of cached dashboard data) takes the next slot
     * in the given order. Categories beyond the last slot join "Other", so
     * no colour is used twice.
     */
    protected function assignCategoryColors(array $items): array {
        $light = Config::CATEGORY_CHART_COLORS['light'];
        $dark = Config::CATEGORY_CHART_COLORS['dark'];
        $result = [];
        $position = 0;
        $slot = 0;
        $overflow = 0;
        $accent = '';
        $matches = [];
        $otherIndex = null;

        foreach ($items as $item) {
            $accent = (string)($item['accent'] ?? '');
            $slot = 0;

            if (!empty($item['is_other']) || !empty($item['status_key']) || !empty($item['color'])) {
                $result[] = $item;
                continue;
            }

            if (preg_match('/^series-([1-9])$/', $accent, $matches) === 1) {
                $slot = (int)$matches[1];
            } elseif ($accent === 'category' || preg_match('/^theme-\d+$/', $accent) === 1) {
                $slot = ++$position;
            }

            if ($slot === 0) {
                $result[] = $item;
                continue;
            }

            if ($slot > count($light)) {
                $overflow += (int)($item['value'] ?? 0);
                continue;
            }

            $item['color'] = $light[$slot - 1];
            $item['color_dark'] = $dark[$slot - 1];
            $result[] = $item;
        }

        if ($overflow <= 0) {
            return $result;
        }

        foreach ($result as $index => $item) {
            if (!empty($item['is_other'])) {
                $otherIndex = $index;
            }
        }

        if ($otherIndex === null) {
            $result[] = $this->getPieOtherItem($overflow);
            return $result;
        }

        $result[$otherIndex]['value'] = (int)$result[$otherIndex]['value'] + $overflow;
        $result[$otherIndex]['value_label'] = number_format_i18n((int)$result[$otherIndex]['value']);

        return $result;
    }

    /**
     * Rows of the two monitoring ring charts in one order: shared batches
     * small to large, individual schedule, no schedule.
     *
     * @param array<string, int> $counts Keys as in getActiveSiteAssignmentCounts().
     */
    protected function getAssignmentChartItems(array $counts, string $unassignedLabel): array {
        $labels = [
            'small-batch' => __('Small shared batch', 'rrze-multisite-manager'),
            'medium-batch' => __('Medium shared batch', 'rrze-multisite-manager'),
            'large-batch' => __('Large shared batch', 'rrze-multisite-manager'),
            'site' => __('Individual schedule', 'rrze-multisite-manager'),
            'unassigned' => $unassignedLabel,
        ];
        $items = [];

        foreach ($labels as $key => $label) {
            $items[] = [
                'label' => $label,
                'value' => (int)($counts[$key] ?? 0),
                'color' => Config::MONITORING_ASSIGNMENT_COLORS[$key]['light'],
                'color_dark' => Config::MONITORING_ASSIGNMENT_COLORS[$key]['dark'],
            ];
        }

        return $items;
    }

    protected function getPieOtherItem(int $value): array {
        return [
            'label' => __('Other', 'rrze-multisite-manager'),
            'value' => $value,
            'value_label' => number_format_i18n($value),
            'color' => Config::PIE_CHART_COLORS['other'][0],
            'color_dark' => Config::PIE_CHART_COLORS['other'][1],
            'is_other' => true,
        ];
    }

    /**
     * Colour of a slice in light and dark mode: status colour, explicit
     * colour (with optional dark variant) or accent colour.
     *
     * @return array{light: string, dark: string}
     */
    protected function getPieItemColors(array $item): array {
        $light = $this->getPieItemColor($item);
        $dark = is_string($item['color_dark'] ?? null) && preg_match('/^#[0-9a-f]{6}$/i', (string)$item['color_dark']) === 1
            ? (string)$item['color_dark']
            : $light;

        if (preg_match('/^#[0-9a-f]{6}$/i', $light) !== 1) {
            $light = Config::PIE_CHART_COLORS['other'][0];
            $dark = Config::PIE_CHART_COLORS['other'][1];
        }

        return ['light' => $light, 'dark' => $dark];
    }

    /**
     * Text colour for a share inside a slice: the one of the two text
     * colours of the design system with the higher contrast to the slice.
     */
    protected function getPieInkColor(string $hex): string {
        $luminance = $this->getRelativeLuminance($hex);
        $dark = Config::PIE_CHART_COLORS['ink_dark'];
        $light = Config::PIE_CHART_COLORS['ink_light'];
        $contrastDark = ($luminance + 0.05) / ($this->getRelativeLuminance($dark) + 0.05);
        $contrastLight = ($this->getRelativeLuminance($light) + 0.05) / ($luminance + 0.05);

        return $contrastDark >= $contrastLight ? $dark : $light;
    }

    protected function getRelativeLuminance(string $hex): float {
        $hex = ltrim($hex, '#');
        $channels = [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
        $linear = [];
        $channel = 0;

        foreach ($channels as $channel) {
            $channel = $channel / 255;
            $linear[] = $channel <= 0.03928 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
        }

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }

    /** @return array{0: float, 1: float} */
    protected function getPiePoint(float $center, float $radius, float $angle): array {
        return [$center + $radius * cos($angle), $center + $radius * sin($angle)];
    }

    /**
     * Ring segment: outer arc clockwise, inner arc back.
     */
    protected function getRingSlicePath(float $center, float $radius, float $innerRadius, float $start, float $end): string {
        $large = $end - $start > M_PI ? 1 : 0;
        $outerFrom = $this->getPiePoint($center, $radius, $start);
        $outerTo = $this->getPiePoint($center, $radius, $end);
        $innerFrom = $this->getPiePoint($center, $innerRadius, $end);
        $innerTo = $this->getPiePoint($center, $innerRadius, $start);

        return 'M' . round($outerFrom[0], 3) . ' ' . round($outerFrom[1], 3)
            . 'A' . $radius . ' ' . $radius . ' 0 ' . $large . ' 1 ' . round($outerTo[0], 3) . ' ' . round($outerTo[1], 3)
            . 'L' . round($innerFrom[0], 3) . ' ' . round($innerFrom[1], 3)
            . 'A' . round($innerRadius, 3) . ' ' . round($innerRadius, 3) . ' 0 ' . $large . ' 0 ' . round($innerTo[0], 3) . ' ' . round($innerTo[1], 3)
            . 'Z';
    }

    /**
     * Whole ring for a single part (two circles, drawn with fill-rule
     * evenodd so the centre stays empty).
     */
    protected function getRingPath(float $center, float $radius, float $innerRadius): string {
        $inner = round($innerRadius, 3);

        return 'M' . $center . ' ' . ($center - $radius)
            . 'A' . $radius . ' ' . $radius . ' 0 1 1 ' . $center . ' ' . ($center + $radius)
            . 'A' . $radius . ' ' . $radius . ' 0 1 1 ' . $center . ' ' . ($center - $radius) . 'Z'
            . 'M' . $center . ' ' . round($center - $innerRadius, 3)
            . 'A' . $inner . ' ' . $inner . ' 0 1 0 ' . $center . ' ' . round($center + $innerRadius, 3)
            . 'A' . $inner . ' ' . $inner . ' 0 1 0 ' . $center . ' ' . round($center - $innerRadius, 3) . 'Z';
    }

    protected function formatWebsiteUsageItems(array $items): array {
        $item = [];
        $value = 0;

        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                continue;
            }

            $value = max(0, (int)($item['value'] ?? 0));
            $items[$index]['value_label'] = sprintf(
                /* translators: %d: number of websites. */
                _nx('%d website', '%d websites', $value, 'website count in usage chart', 'rrze-multisite-manager'),
                number_format_i18n($value)
            );
        }

        return $items;
    }

    /**
     * Combines small chart segments so a large network does not create an
     * unreadable pie chart or an excessively long legend.
     */
    protected function normalizePieChartItems(array $items): array {
        $totalValue = 0;
        $otherValue = 0;
        $normalizedItems = [];
        $item = [];
        $value = 0;

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $totalValue += max(0, (int)($item['value'] ?? 0));
        }

        if ($totalValue <= 0) {
            return $items;
        }

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $value = max(0, (int)($item['value'] ?? 0));

            if ($value <= 0) {
                continue;
            }

            if (!empty($item['hide_legend']) || ($value / $totalValue) > 0.05) {
                $normalizedItems[] = $item;
                continue;
            }

            $otherValue += $value;
        }

        if ($otherValue > 0) {
            $normalizedItems[] = $this->getPieOtherItem($otherValue);
        }

        return $normalizedItems;
    }

    protected function renderSiteTablePerPageControl(string $tableId, string $controlId, int $defaultPerPage, int $perPage): string {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only: navigation, filter and notice parameters, each sanitized or checked against known values; at most one-time notices of the current user are removed. Changes go through admin-post/AJAX handlers with nonce checks.
        $pageKey = 'rrze_msm_' . $tableId . '_page';
        $perPageKey = 'rrze_msm_' . $tableId . '_per_page';
        $tableAnchor = 'rrze-msm-site-table-' . $tableId;
        $html = '<div class="alignleft actions">';
        $html .= '<form method="get" action="' . esc_url(admin_url('admin.php') . '#' . $tableAnchor) . '" class="rrze-msm-site-table-per-page-form">';

        foreach ($_GET as $key => $value) {
            $key = sanitize_key((string)$key);

            if ($key === '' || $key === $pageKey || $key === $perPageKey || !is_scalar($value)) {
                continue;
            }

            $html .= '<input type="hidden" name="' . esc_attr($key) . '" value="' . esc_attr(sanitize_text_field(wp_unslash($value))) . '">';
        }

        $html .= '<select class="rrze-msm-site-table-per-page" id="' . esc_attr($controlId) . '" name="' . esc_attr($perPageKey) . '">';

        foreach ($this->getSiteTablePerPageOptions($defaultPerPage) as $option) {
            $html .= '<option value="' . esc_attr((string)$option) . '"' . selected($option, $perPage, false) . '>';
            $html .= $option === $defaultPerPage
                ? esc_html(sprintf(/* translators: %d: number of rows shown by default. */ __('Default (%d)', 'rrze-multisite-manager'), $option))
                : esc_html((string)$option);
            $html .= '</option>';
        }

        $html .= '</select> ';
        $html .= '<input type="submit" class="button" value="' . esc_attr__('Apply', 'rrze-multisite-manager') . '">';
        $html .= '</form></div>';

        return $html;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /** @return array{sites: array<int, array<string, mixed>>, html: string, per_page: int} */
    /**
     * Sorts (optionally) and slices the rows of a server-paginated table.
     * With a sort key, the requested order (URL parameters
     * rrze_msm_<table>_sort and rrze_msm_<table>_order) applies to all rows
     * before slicing, so every page continues the same order. Without it,
     * the caller's row order is kept.
     */
    protected function getServerPaginatedSiteRows(array $sites, string $tableId, int $perPage, string $sortKey = '', string $sortDirection = 'asc'): array {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only: navigation, filter and notice parameters, each sanitized or checked against known values; at most one-time notices of the current user are removed. Changes go through admin-post/AJAX handlers with nonce checks.
        $pageKey = 'rrze_msm_' . $tableId . '_page';
        $sortParameter = 'rrze_msm_' . $tableId . '_sort';
        $orderParameter = 'rrze_msm_' . $tableId . '_order';

        if ($sortKey !== '') {
            $sortKey = isset($_GET[$sortParameter]) ? $this->normalizeSiteTableSortKey((string)wp_unslash($_GET[$sortParameter])) : $this->normalizeSiteTableSortKey($sortKey);
            $sortDirection = isset($_GET[$orderParameter]) ? (string)wp_unslash($_GET[$orderParameter]) : $sortDirection;
            $sortDirection = strtolower($sortDirection) === 'desc' ? 'desc' : 'asc';
            $sites = $this->sortSiteOverviewRows($sites, $sortKey, $sortDirection);
        }

        $perPageKey = 'rrze_msm_' . $tableId . '_per_page';
        $page = isset($_GET[$pageKey]) ? max(1, absint(wp_unslash($_GET[$pageKey]))) : 1;
        $defaultPerPage = max(1, $perPage);
        $perPageOptions = $this->getSiteTablePerPageOptions($defaultPerPage);
        $requestedPerPage = isset($_GET[$perPageKey]) ? absint(wp_unslash($_GET[$perPageKey])) : $defaultPerPage;
        $perPage = in_array($requestedPerPage, $perPageOptions, true) ? $requestedPerPage : $defaultPerPage;
        $total = count($sites);
        $totalPages = max(1, (int)ceil($total / $perPage));
        $page = min($page, $totalPages);
        $html = '';

        $queryArgs = [];

        foreach ($_GET as $key => $value) {
            if (!is_scalar($value)) {
                continue;
            }

            $queryArgs[sanitize_key((string)$key)] = sanitize_text_field(wp_unslash($value));
        }

        $tableAnchor = 'rrze-msm-site-table-' . $tableId;
        $getPageUrl = static function (int $requestedPage) use ($queryArgs, $pageKey, $tableAnchor): string {
            if ($requestedPage > 1) {
                $queryArgs[$pageKey] = $requestedPage;
            } else {
                unset($queryArgs[$pageKey]);
            }

            return add_query_arg($queryArgs, admin_url('admin.php')) . '#' . rawurlencode($tableAnchor);
        };

        $html = '<div class="tablenav-pages rrze-msm-site-table-pagination' . ($totalPages <= 1 ? ' one-page' : '') . '" aria-label="' . esc_attr__('Pagination', 'rrze-multisite-manager') . '">';
        /* translators: %s: number of websites. */
        $html .= '<span class="displaying-num">' . esc_html(sprintf(_n('%s website', '%s websites', $total, 'rrze-multisite-manager'), number_format_i18n($total))) . '</span>';
        $html .= '<span class="pagination-links">';

        if ($page > 1) {
            $html .= '<a class="first-page button" href="' . esc_url($getPageUrl(1)) . '"><span class="screen-reader-text">' . esc_html__('First page', 'rrze-multisite-manager') . '</span><span aria-hidden="true">«</span></a>';
            $html .= '<a class="prev-page button" href="' . esc_url($getPageUrl($page - 1)) . '"><span class="screen-reader-text">' . esc_html__('Previous page', 'rrze-multisite-manager') . '</span><span aria-hidden="true">‹</span></a>';
        } else {
            $html .= '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">«</span>';
            $html .= '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">‹</span>';
        }

        /* translators: 1: current page number, 2: total page count. */
        $html .= '<span class="paging-input"><span class="tablenav-paging-text">' . esc_html(sprintf(__('Page %1$s of %2$s', 'rrze-multisite-manager'), $page, $totalPages)) . '</span></span>';

        if ($page < $totalPages) {
            $html .= '<a class="next-page button" href="' . esc_url($getPageUrl($page + 1)) . '"><span class="screen-reader-text">' . esc_html__('Next page', 'rrze-multisite-manager') . '</span><span aria-hidden="true">›</span></a>';
            $html .= '<a class="last-page button" href="' . esc_url($getPageUrl($totalPages)) . '"><span class="screen-reader-text">' . esc_html__('Last page', 'rrze-multisite-manager') . '</span><span aria-hidden="true">»</span></a>';
        } else {
            $html .= '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">›</span>';
            $html .= '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">»</span>';
        }

        $html .= '</span></div>';

        return [
            'sites' => array_slice($sites, ($page - 1) * $perPage, $perPage),
            'html' => $html,
            'per_page' => $perPage,
            'sort_key' => $sortKey,
            'sort_direction' => $sortDirection,
        ];
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /** Site-overview row order on the server; ties are ordered by name. */
    protected function sortSiteOverviewRows(array $sites, string $sortKey, string $sortDirection): array {
        $this->siteRowSortKey = $sortKey;
        $this->siteRowSortDescending = $sortDirection === 'desc';
        usort($sites, [$this, 'compareSiteOverviewRows']);

        return $sites;
    }

    protected function compareSiteOverviewRows(array $left, array $right): int {
        $comparison = 0;

        if ($this->siteRowSortKey === 'name' || $this->siteRowSortKey === 'admin-email') {
            $comparison = strnatcasecmp($this->getSiteOverviewRowSortText($left, $this->siteRowSortKey), $this->getSiteOverviewRowSortText($right, $this->siteRowSortKey));
        } else {
            $comparison = $this->getSiteOverviewRowSortNumber($left) <=> $this->getSiteOverviewRowSortNumber($right);
        }

        if ($comparison === 0) {
            $comparison = strnatcasecmp($this->getSiteOverviewRowSortText($left, 'name'), $this->getSiteOverviewRowSortText($right, 'name'));
        }

        if ($comparison === 0) {
            $comparison = strnatcasecmp((string)($left['name_sort'] ?? ''), (string)($right['name_sort'] ?? ''));
        }

        return $this->siteRowSortDescending ? -$comparison : $comparison;
    }

    /** Same values as the data-sort-* attributes of renderSiteOverviewTable(). */
    protected function getSiteOverviewRowSortText(array $site, string $sortKey): string {
        if ($sortKey === 'admin-email') {
            return (string)($site['admin_email_sort'] ?? strtolower((string)($site['admin_email'] ?? '')));
        }

        return $this->getSiteSortText($site);
    }

    /**
     * Sort text of the column "Site": the website address without scheme
     * (domain and path), so the column sorts by domain; the title only
     * without an address.
     */
    protected function getSiteSortText(array $site): string {
        $url = strtolower(trim((string)($site['url'] ?? '')));

        if ($url !== '') {
            return (string)preg_replace('#^[a-z][a-z0-9+.-]*://#', '', $url);
        }

        return (string)($site['name_sort'] ?? strtolower((string)($site['name'] ?? '')));
    }

    protected function getSiteOverviewRowSortNumber(array $site): float {
        if ($this->siteRowSortKey === 'registered') {
            return (float)($site['registered_timestamp'] ?? 0);
        }

        if ($this->siteRowSortKey === 'last-updated') {
            return (float)($site['last_updated_timestamp'] ?? 0);
        }

        return (float)($site['storage']['used_bytes'] ?? 0);
    }

    abstract public function getId(): string;
    abstract public function getTitle(): string;
    abstract public function getDescription(): string;
    abstract protected function getTemplateName(): string;
    abstract protected function getTemplateData(array $dashboardData): array;

    protected function getPieItemColor(array $item): string {
        $statusKey = sanitize_key((string)($item['status_key'] ?? $item['color_key'] ?? ''));

        if ($statusKey !== '') {
            $statusColor = $this->config->getSiteStatusColor($statusKey, '');

            if (preg_match('/^#[0-9a-f]{6}$/i', $statusColor) === 1) {
                return $statusColor;
            }
        }

        if (!empty($item['color']) && is_string($item['color'])) {
            return (string)$item['color'];
        }

        return $this->getAccentColor((string)($item['accent'] ?? 'neutral'));
    }

    protected function getAccentColor(string $accent): string {
        $colors = [
            'positive' => '#28a745',
            'active' => '#28a745',
            'warning' => '#ffc107',
            'archive' => '#ffc107',
            'danger' => '#dc3545',
            'delete' => '#dc3545',
            'info' => '#17a2b8',
            'blocked' => '#8a94a0',
            'neutral' => '#343a40',
            'free-storage' => '#d0d5dd',
        ];

        return $colors[$accent] ?? '#343a40';
    }

    protected function getPieDisplayPercents(array $items): array {
        $percents = [];
        $remainders = [];
        $totalValue = 0;
        $item = [];
        $itemValue = 0;
        $rawPercent = 0.0;
        $assignedTotal = 0;
        $remaining = 0;

        foreach ($items as $item) {
            $itemValue = (int)($item['value'] ?? 0);

            if ($itemValue <= 0) {
                continue;
            }

            $totalValue += $itemValue;
        }

        if ($totalValue <= 0) {
            return [];
        }

        foreach ($items as $index => $item) {
            $itemValue = (int)($item['value'] ?? 0);

            if ($itemValue <= 0) {
                $percents[$index] = 0;
                continue;
            }

            $rawPercent = ($itemValue / $totalValue) * 100;
            $percents[$index] = (int)floor($rawPercent);
            $remainders[$index] = $rawPercent - $percents[$index];
            $assignedTotal += $percents[$index];
        }

        $remaining = max(0, 100 - $assignedTotal);

        if ($remaining > 0 && !empty($remainders)) {
            arsort($remainders, SORT_NUMERIC);

            foreach (array_keys($remainders) as $index) {
                if ($remaining <= 0) {
                    break;
                }

                $percents[$index] = (int)($percents[$index] ?? 0) + 1;
                $remaining--;
            }
        }

        ksort($percents);

        return $percents;
    }

    protected function renderSiteAdminEmail(string $email): string {
        if ($email === '') {
            return esc_html__('Unknown', 'rrze-multisite-manager');
        }

        return '<a href="mailto:' . esc_attr($email) . '">' . esc_html($email) . '</a>';
    }

    protected function currentUserCanUseNetworkAdminFeatures(): bool {
        return is_super_admin();
    }

    protected function isNetworkAdminUrl(string $url): bool {
        return str_contains($url, '/wp-admin/network/');
    }

    protected function renderSiteActions(array $site, string $displayMode = 'icon', bool $includeNavigation = true): string {
        $siteId = (int)($site['id'] ?? 0);
        $isMainSite = !empty($site['is_main_site']);
        $isArchived = !empty($site['is_archived']);
        $isSpam = !empty($site['is_spam']);
        $isDeleted = !empty($site['is_deleted']);
        $isNormal = !$isArchived && !$isSpam && !$isDeleted;
        $isRestricted = $isArchived || $isSpam;
        $actions = [];

        if ($siteId <= 0) {
            return '';
        }

        if ($includeNavigation && $this->currentUserCanUseNetworkAdminFeatures()) {
            $actions[] = $this->renderSiteActionLink(
                network_admin_url('site-info.php?id=' . $siteId),
                __('Edit', 'rrze-multisite-manager'),
                'edit',
                $displayMode
            );
        }

        if ($includeNavigation && !$this->isTechnicallyUnavailableSite($site)) {
            $actions[] = $this->renderSiteActionLink(
                get_admin_url($siteId),
                __('Dashboard', 'rrze-multisite-manager'),
                'dashboard',
                $displayMode
            );
            $actions[] = $this->renderSiteActionLink(
                (string)($site['url'] ?? ''),
                __('Open', 'rrze-multisite-manager'),
                'visibility',
                $displayMode
            );
        }

        if ($isMainSite) {
            return $includeNavigation ? '<div class="rrze-msm-site-actions">' . implode('', $actions) . '</div>' : '';
        }

        if ($this->currentUserCanUseNetworkAdminFeatures() && $isNormal) {
            $actions[] = $this->renderSiteActionLink(
                $this->getSiteStatusPageUrl($siteId, 'archive'),
                __('Archive', 'rrze-multisite-manager'),
                'archive',
                $displayMode
            );
            $actions[] = $this->renderSiteActionLink(
                $this->getSiteStatusPageUrl($siteId, 'spam'),
                __('Block', 'rrze-multisite-manager'),
                'lock',
                $displayMode
            );
        }

        if ($this->currentUserCanUseNetworkAdminFeatures() && $isDeleted) {
            $actions[] = $this->renderSiteActionLink(
                $this->getSiteStatusSubmitUrl($siteId, 'restore'),
                __('Restore', 'rrze-multisite-manager'),
                'backup',
                $displayMode
            );
            $actions[] = $this->renderPermanentDeleteSiteAction($site, $displayMode);
        } elseif ($this->currentUserCanUseNetworkAdminFeatures() && $isRestricted) {
            $actions[] = $this->renderSiteActionLink(
                $this->getSiteStatusSubmitUrl($siteId, 'restore'),
                __('Restore', 'rrze-multisite-manager'),
                'backup',
                $displayMode
            );
            $actions[] = $this->renderSiteActionLink(
                $this->getSiteStatusSubmitUrl($siteId, 'delete'),
                __('Mark for deletion', 'rrze-multisite-manager'),
                'trash',
                $displayMode
            );
        }

        return '<div class="rrze-msm-site-actions">' . implode('', $actions) . '</div>';
    }

    protected function renderSiteOverviewTitleAndUrl(array $site): string {
        $siteId = (int)($site['id'] ?? 0);
        $siteName = (string)($site['name'] ?? '');
        $siteUrl = (string)($site['url'] ?? '');
        $actions = [];
        $html = '<strong>' . esc_html($siteName) . '</strong>';

        if ($siteUrl !== '') {
            $html .= '<br><span>' . esc_html($siteUrl) . '</span>';
        }

        if ($siteId <= 0) {
            return $html;
        }

        $actions[] = '<span class="rrze-msm-row-action-details"><a href="' . esc_url($this->getSiteDetailsPageUrl($siteId)) . '"><span class="dashicons dashicons-admin-site-alt3" aria-hidden="true"></span>' . esc_html__('Details', 'rrze-multisite-manager') . '</a></span>';

        if ($this->currentUserCanUseNetworkAdminFeatures()) {
            $actions[] = '<span class="rrze-msm-row-action-edit"><a href="' . esc_url(network_admin_url('site-info.php?id=' . $siteId)) . '"><span class="dashicons dashicons-edit" aria-hidden="true"></span>' . esc_html__('Edit', 'rrze-multisite-manager') . '</a></span>';
        }

        if (!$this->isTechnicallyUnavailableSite($site)) {
            $actions[] = '<span class="rrze-msm-row-action-dashboard"><a href="' . esc_url(get_admin_url($siteId)) . '"><span class="dashicons dashicons-dashboard" aria-hidden="true"></span>' . esc_html__('Dashboard', 'rrze-multisite-manager') . '</a></span>';

            if ($siteUrl !== '') {
                $actions[] = '<span class="rrze-msm-row-action-open"><a href="' . esc_url($siteUrl) . '"><span class="dashicons dashicons-external" aria-hidden="true"></span>' . esc_html__('Open', 'rrze-multisite-manager') . '</a></span>';
            }
        }

        $actions = array_merge($actions, $this->getSiteStatusRowActions($site));

        return $html . '<div class="row-actions">' . implode(' | ', $actions) . '</div>';
    }

    protected function getSiteStatusRowActions(array $site): array {
        $siteId = (int)($site['id'] ?? 0);
        $isMainSite = !empty($site['is_main_site']);
        $isArchived = !empty($site['is_archived']);
        $isSpam = !empty($site['is_spam']);
        $isDeleted = !empty($site['is_deleted']);
        $isNormal = !$isArchived && !$isSpam && !$isDeleted;
        $isRestricted = $isArchived || $isSpam;

        if ($siteId <= 0 || $isMainSite || !$this->currentUserCanUseNetworkAdminFeatures()) {
            return [];
        }

        if ($isNormal) {
            return [
                $this->renderSiteRowActionLink($this->getSiteStatusPageUrl($siteId, 'archive'), __('Archive', 'rrze-multisite-manager'), 'archive'),
                $this->renderSiteRowActionLink($this->getSiteStatusPageUrl($siteId, 'spam'), __('Block', 'rrze-multisite-manager'), 'lock'),
            ];
        }

        if ($isDeleted) {
            return [
                $this->renderSiteRowActionLink($this->getSiteStatusSubmitUrl($siteId, 'restore'), __('Restore', 'rrze-multisite-manager'), 'backup'),
                $this->renderPermanentDeleteSiteRowAction($site),
            ];
        }

        if ($isRestricted) {
            return [
                $this->renderSiteRowActionLink($this->getSiteStatusSubmitUrl($siteId, 'restore'), __('Restore', 'rrze-multisite-manager'), 'backup'),
                $this->renderSiteRowActionLink($this->getSiteStatusSubmitUrl($siteId, 'delete'), __('Mark for deletion', 'rrze-multisite-manager'), 'trash', 'delete'),
            ];
        }

        return [];
    }

    protected function renderSiteRowActionLink(string $url, string $label, string $icon, string $rowActionClass = ''): string {
        $classes = trim('rrze-msm-row-action-status ' . $rowActionClass);

        return '<span class="' . esc_attr($classes) . '"><a href="' . esc_url($url) . '"><span class="dashicons dashicons-' . esc_attr($icon) . '" aria-hidden="true"></span>' . esc_html($label) . '</a></span>';
    }

    protected function renderPermanentDeleteSiteRowAction(array $site): string {
        $siteId = (int)($site['id'] ?? 0);
        $siteName = (string)($site['name'] ?? '');
        $url = $this->getSitePermanentDeleteUrl($siteId);
        $label = __('Permanently delete site', 'rrze-multisite-manager');

        if ($siteId <= 0 || $url === '') {
            return '';
        }

        return '<span class="delete rrze-msm-row-action-status"><a class="rrze-msm-open-site-delete-modal" href="' . esc_url($url) . '" data-site-name="' . esc_attr($siteName) . '" data-delete-url="' . esc_url($url) . '"><span class="dashicons dashicons-warning" aria-hidden="true"></span>' . esc_html($label) . '</a></span>';
    }

    protected function renderSiteActionLink(string $url, string $label, string $icon, string $displayMode = 'icon'): string {
        $accentClass = $this->getSiteActionAccentClass($icon);
        $modeClass = $displayMode === 'text' ? 'rrze-msm-site-action-text' : 'rrze-msm-site-action-icon';

        if ($displayMode === 'text') {
            return '<a class="button button-small rrze-msm-site-action ' . esc_attr($accentClass . ' ' . $modeClass) . '" href="' . esc_url($url) . '" title="' . esc_attr($label) . '" aria-label="' . esc_attr($label) . '"><span class="rrze-msm-site-action-label">' . esc_html($label) . '</span></a>';
        }

        return '<a class="button button-small rrze-msm-site-action ' . esc_attr($accentClass . ' ' . $modeClass) . '" href="' . esc_url($url) . '" title="' . esc_attr($label) . '" aria-label="' . esc_attr($label) . '"><span class="dashicons dashicons-' . esc_attr($icon) . '" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html($label) . '</span></a>';
    }

    protected function renderPermanentDeleteSiteAction(array $site, string $displayMode = 'icon'): string {
        $siteId = (int)($site['id'] ?? 0);
        $siteName = (string)($site['name'] ?? '');
        $url = $this->getSitePermanentDeleteUrl($siteId);
        $label = __('Permanently delete site', 'rrze-multisite-manager');
        $modeClass = $displayMode === 'text' ? 'rrze-msm-site-action-text' : 'rrze-msm-site-action-icon';

        if ($siteId <= 0 || $url === '') {
            return '';
        }

        if ($displayMode === 'text') {
            return '<button type="button" class="button button-small rrze-msm-site-action rrze-msm-site-action-danger rrze-msm-site-action-text rrze-msm-open-site-delete-modal" data-site-name="' . esc_attr($siteName) . '" data-delete-url="' . esc_url($url) . '" title="' . esc_attr($label) . '" aria-label="' . esc_attr($label) . '"><span class="rrze-msm-site-action-label">' . esc_html($label) . '</span></button>';
        }

        return '<button type="button" class="button button-small rrze-msm-site-action rrze-msm-site-action-danger rrze-msm-open-site-delete-modal ' . esc_attr($modeClass) . '" data-site-name="' . esc_attr($siteName) . '" data-delete-url="' . esc_url($url) . '" title="' . esc_attr($label) . '" aria-label="' . esc_attr($label) . '"><span class="dashicons dashicons-warning" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html($label) . '</span></button>';
    }

    protected function renderStatusUser(int $userId): string {
        $user = null;

        if ($userId <= 0) {
            return '<span class="rrze-msm-site-note-empty">' . esc_html__('Unknown', 'rrze-multisite-manager') . '</span>';
        }

        $user = get_userdata($userId);

        if (!$user instanceof \WP_User) {
            return '<span class="rrze-msm-site-note-empty">' . esc_html(sprintf(/* translators: %d: user ID. */ __('User-ID %d', 'rrze-multisite-manager'), $userId)) . '</span>';
        }

        return '<div class="rrze-msm-status-user"><strong>' . esc_html($user->display_name) . '</strong><br><span>' . esc_html($user->user_email) . '</span></div>';
    }

    protected function renderStatusNote(string $note): string {
        if (trim($note) === '') {
            return '<span class="rrze-msm-site-note-empty">' . esc_html__('No note', 'rrze-multisite-manager') . '</span>';
        }

        return '<div class="rrze-msm-status-note">' . nl2br(esc_html($note)) . '</div>';
    }

    protected function renderOperationalStatusBadge(string $label, string $status, string $url = ''): string {
        $accent = 'neutral';

        if ($status === 'healthy') {
            $accent = 'positive';
        } elseif ($status === 'provisioning') {
            $accent = 'info';
        } elseif ($status === 'dns_missing') {
            $accent = 'danger';
        } elseif ($status === 'unreachable') {
            $accent = 'warning';
        }

        if (trim($label) === '') {
            $label = __('Not set', 'rrze-multisite-manager');
        }

        $classes = 'rrze-msm-badge rrze-msm-badge-' . esc_attr($accent);

        if ($url !== '') {
            return '<a class="' . $classes . ' rrze-msm-badge-link" href="' . esc_url($url) . '">' . esc_html($label) . '</a>';
        }

        return '<span class="' . $classes . '">' . esc_html($label) . '</span>';
    }

    /**
     * Renders the status pills used in the website overview.
     *
     * A healthy technical check is deliberately represented by the Core
     * status: an active website is useful information, while a second green
     * "technically reachable" pill merely repeats that fact. An HTTP-level
     * outage keeps its technical warning visible alongside the Core status.
     * "Not public" is shown only when that Core flag is actually set.
     *
     * @param array<string, mixed> $site
     */
    protected function renderWebsiteOverviewOperationalStatusBadges(array $site): string {
        $operationalStatus = sanitize_key((string)($site['operational_status'] ?? ''));
        $isCoreActive = empty($site['is_archived']) && empty($site['is_spam']) && empty($site['is_deleted']);
        $coreBadges = [];

        if (!empty($site['is_archived'])) {
            $coreBadges[] = [
                'label' => __('Archived', 'rrze-multisite-manager'),
                'accent' => 'warning',
                'color' => $this->config->getSiteStatusColor('archived'),
                'url' => $this->getWebsiteOverviewStatusUrl('archived'),
            ];
        }

        if (!empty($site['is_deleted'])) {
            $coreBadges[] = [
                'label' => __('Delete', 'rrze-multisite-manager'),
                'accent' => 'danger',
                'color' => $this->config->getSiteStatusColor('deleted'),
                'url' => $this->getWebsiteOverviewStatusUrl('deleted'),
            ];
        }

        if (!empty($site['is_spam'])) {
            $coreBadges[] = [
                'label' => __('Blocked', 'rrze-multisite-manager'),
                'accent' => 'neutral',
                'color' => $this->config->getSiteStatusColor('blocked'),
                'url' => $this->getWebsiteOverviewStatusUrl('blocked'),
            ];
        }

        if ($isCoreActive) {
            $coreBadges[] = [
                'label' => __('Active', 'rrze-multisite-manager'),
                'accent' => 'positive',
                'color' => $this->config->getSiteStatusColor('active'),
                'url' => $this->getWebsiteOverviewStatusUrl('active'),
                'status_class' => 'rrze-msm-badge-status-active',
            ];
            $coreBadges[] = !empty($site['is_public'])
                ? [
                    'label' => __('Public', 'rrze-multisite-manager'),
                    'accent' => 'info',
                    'color' => $this->config->getSiteStatusColor('public'),
                    'url' => $this->getWebsiteOverviewStatusUrl('public'),
                    'status_class' => 'rrze-msm-badge-status-active',
                ]
                : [
                    'label' => __('Not public', 'rrze-multisite-manager'),
                    'accent' => 'info',
                    'color' => $this->config->getSiteStatusColor('active_private'),
                    'url' => $this->getWebsiteOverviewStatusUrl('not-public'),
                    'status_class' => 'rrze-msm-badge-status-active-nobots',
                ];
        }

        if ($operationalStatus === 'healthy' && $isCoreActive) {
            return $this->getStatusBadgesHtml($coreBadges);
        }

        if ($operationalStatus === 'unreachable' && $isCoreActive) {
            $unreachableBadges = [$coreBadges[0]];

            if (empty($site['is_public'])) {
                $unreachableBadges[] = $coreBadges[1];
            }

            return $this->getStatusBadgesHtml($unreachableBadges) . ' ' . $this->renderOperationalStatusBadge(
                (string)($site['operational_status_label'] ?? ''),
                $operationalStatus,
                $this->getWebsiteOverviewStatusUrl($operationalStatus)
            );
        }

        $operationalBadge = $this->renderOperationalStatusBadge(
            (string)($site['operational_status_label'] ?? ''),
            $operationalStatus,
            $this->getWebsiteOverviewStatusUrl($operationalStatus)
        );

        if (!empty($coreBadges)) {
            return $operationalBadge . ' ' . $this->getStatusBadgesHtml($coreBadges);
        }

        if ($isCoreActive && empty($site['is_public'])) {
            return $operationalBadge . ' ' . $this->getStatusBadgesHtml([
                $coreBadges[1],
            ]);
        }

        return $operationalBadge;
    }

    protected function getWebsiteOverviewStatusUrl(string $status): string {
        $status = sanitize_key($status);
        $tabMap = [
            'active' => 'active',
            'archived' => 'archived',
            'blocked' => 'blocked',
            'deleted' => 'deleted',
            'provisioning' => 'provisioning',
            'dns_missing' => 'dns-missing',
            'unreachable' => 'unreachable',
        ];
        $statusFilters = ['public', 'not-public', 'automatic', 'retired'];

        if (!isset($tabMap[$status]) && !in_array($status, $statusFilters, true)) {
            return '';
        }

        $args = [
            'page' => (string)($this->config->getMenuSettings()['site_overview_slug'] ?? 'rrze-multisite-manager-site-overview'),
            'tab' => $tabMap[$status] ?? 'all',
        ];

        if (!isset($tabMap[$status])) {
            $args['site_status'] = $status;
        }

        return add_query_arg($args, admin_url('admin.php'));
    }

    protected function isTechnicallyUnavailableSite(array $site): bool {
        $operationalStatus = (string)($site['operational_status'] ?? '');

        return in_array($operationalStatus, ['dns_missing', 'unreachable'], true);
    }

    protected function renderSiteBranding(array $branding, string $siteName): string {
        $url = (string)($branding['url'] ?? '');
        $type = (string)($branding['type'] ?? '');

        if ($url === '') {
            return '<span class="rrze-msm-site-branding-empty">' . esc_html__('No logo', 'rrze-multisite-manager') . '</span>';
        }

        return '<img class="rrze-msm-site-branding-image rrze-msm-site-branding-image-' . esc_attr($type) . '" src="' . esc_url($url) . '" alt="' . esc_attr($siteName) . '">';
    }

    protected function formatStatusMetaDate(string $dateValue): string {
        if ($dateValue === '' || $dateValue === '0000-00-00 00:00:00') {
            return __('Unknown', 'rrze-multisite-manager');
        }

        return get_date_from_gmt($dateValue, 'd.m.Y H:i');
    }

    protected function formatSiteTimestamp(int $timestamp): string {
        if ($timestamp <= 0) {
            return __('Unknown', 'rrze-multisite-manager');
        }

        return wp_date('d.m.Y H:i', $timestamp);
    }

    protected function getStatusMetaTimestamp(string $dateValue): int {
        if ($dateValue === '' || $dateValue === '0000-00-00 00:00:00') {
            return 0;
        }

        return (int)strtotime($dateValue . ' GMT');
    }

    protected function getSiteActionAccentClass(string $icon): string {
        if ($icon === 'archive') {
            return 'rrze-msm-site-action-warning';
        }

        if ($icon === 'lock') {
            return 'rrze-msm-site-action-blocked';
        }

        if ($icon === 'trash') {
            return 'rrze-msm-site-action-danger';
        }

        if ($icon === 'backup') {
            return 'rrze-msm-site-action-positive';
        }

        return '';
    }

    protected function getSiteStatusPageUrl(int $siteId, string $statusAction): string {
        return add_query_arg(
            array_filter(
                [
                    'page' => (string)($this->config->getMenuSettings()['site_status_slug'] ?? 'rrze-multisite-manager-site-status'),
                    'site_id' => $siteId,
                    'status_action' => $statusAction,
                    'tab' => $this->getCurrentSiteOverviewTab(),
                ],
                'strlen'
            ),
            admin_url('admin.php')
        );
    }

    protected function getSiteStatusSubmitUrl(int $siteId, string $statusAction): string {
        return wp_nonce_url(
            add_query_arg(
                array_filter(
                    [
                        'site_id' => $siteId,
                        'status_action' => $statusAction,
                        'tab' => $this->getCurrentSiteOverviewTab(),
                    ],
                    'strlen'
                ),
                add_query_arg(
                    [
                        'action' => 'rrze_multisite_manager_site_status',
                    ],
                    admin_url('admin-post.php')
                )
            ),
            'rrze_multisite_manager_site_status_' . $statusAction . '_' . $siteId
        );
    }

    protected function getSiteDetailsPageUrl(int $siteId): string {
        return add_query_arg(
            [
                'page' => (string)($this->config->getMenuSettings()['site_details_slug'] ?? 'rrze-multisite-manager-site-details'),
                'site_id' => $siteId,
            ],
            admin_url('admin.php')
        );
    }

    protected function getPluginDetailsPageUrl(string $pluginFile): string {
        $args = [
            'page' => (string)($this->config->getMenuSettings()['plugin_details_slug'] ?? 'rrze-multisite-manager-plugin-details'),
        ];

        if (trim($pluginFile) !== '') {
            $args['plugin'] = $pluginFile;
        }

        return add_query_arg($args, admin_url('admin.php'));
    }

    protected function getThemeDetailsPageUrl(string $stylesheet): string {
        $args = [
            'page' => (string)($this->config->getMenuSettings()['theme_details_slug'] ?? 'rrze-multisite-manager-theme-details'),
        ];

        if (trim($stylesheet) !== '') {
            $args['theme'] = $stylesheet;
        }

        return add_query_arg($args, admin_url('admin.php'));
    }

    protected function renderThemeSitesHtml(array $theme): string {
        $activeSites = is_array($theme['active_sites'] ?? null) ? $theme['active_sites'] : [];
        $siteCount = (int)($theme['site_count'] ?? count($activeSites));
        $site = [];
        $perPage = 20;
        $isTruncated = !empty($theme['active_sites_truncated']) || count($activeSites) > $perPage;
        $activeSites = array_slice($activeSites, 0, $perPage);
        $totalPages = (int)ceil(count($activeSites) / $perPage);
        $index = 0;
        $page = 1;
        $siteId = 0;
        $siteDetailsUrl = '';
        $toggleId = 'rrze-msm-theme-sites-' . sanitize_html_class(md5((string)($theme['stylesheet'] ?? (string)($theme['name'] ?? 'theme'))));

        if (empty($activeSites)) {
            return '';
        }

        ob_start();
        echo '<div class="rrze-msm-plugin-sites-inline" data-plugin-sites-id="' . esc_attr($toggleId) . '">';
        echo '<p class="rrze-msm-plugin-sites-collapsed"><button type="button" class="button-link rrze-msm-plugin-sites-toggle-text" data-plugin-sites-id="' . esc_attr($toggleId) . '" aria-expanded="false">▼ ' . esc_html__('Show websites', 'rrze-multisite-manager') . '</button></p>';
        echo '<div class="rrze-msm-plugin-sites-details" hidden>';
        echo '<p class="rrze-msm-plugin-sites-toggle-row"><button type="button" class="button-link rrze-msm-plugin-sites-toggle-text" data-plugin-sites-id="' . esc_attr($toggleId) . '" aria-expanded="true">▲ ' . esc_html__('Hide websites', 'rrze-multisite-manager') . '</button></p>';

        if ($isTruncated) {
            echo '<p class="description">';
            echo esc_html(
                sprintf(
                    /* translators: 1: number of previewed websites, 2: total number of websites. */ __('A preview of the first %1$s of %2$s websites is shown.', 'rrze-multisite-manager'),
                    number_format_i18n(count($activeSites)),
                    number_format_i18n($siteCount)
                )
            );
            echo '</p>';
        }

        echo '<ul class="rrze-msm-plugin-sites-list">';

        foreach ($activeSites as $site) {
            $page = (int)floor($index / $perPage) + 1;
            $siteId = (int)($site['id'] ?? 0);
            $siteDetailsUrl = $siteId > 0 ? $this->getSiteDetailsPageUrl($siteId) : '';
            echo '<li data-page="' . esc_attr((string)$page) . '"' . ($page > 1 ? ' hidden' : '') . '>';
            echo '<strong>';

            if ($siteDetailsUrl !== '') {
                echo '<a href="' . esc_url($siteDetailsUrl) . '">' . esc_html((string)($site['name'] ?? '')) . '</a>';
            } else {
                echo esc_html((string)($site['name'] ?? ''));
            }

            echo '</strong> <span class="rrze-msm-plugin-site-sep">|</span> ';
            echo '<a href="' . esc_url((string)($site['url'] ?? '')) . '">' . esc_html((string)($site['url'] ?? '')) . '</a>';
            echo '</li>';
            $index++;
        }

        echo '</ul>';

        if ($totalPages > 1) {
            echo '<div class="rrze-msm-plugin-sites-pagination" data-current-page="1" data-total-pages="' . esc_attr((string)$totalPages) . '">';
            echo '<button type="button" class="button button-small rrze-msm-plugin-sites-page" data-direction="prev" disabled aria-disabled="true"><span aria-hidden="true">‹</span><span class="screen-reader-text">' . esc_html__('Previous page', 'rrze-multisite-manager') . '</span></button>';
            echo '<span class="rrze-msm-plugin-sites-page-label">' . esc_html(sprintf(
                /* translators: 1: current page number, 2: total page count. */
                __('Page %1$s of %2$s', 'rrze-multisite-manager'),
                1,
                $totalPages
            )) . '</span>';
            echo '<button type="button" class="button button-small rrze-msm-plugin-sites-page" data-direction="next"><span aria-hidden="true">›</span><span class="screen-reader-text">' . esc_html__('Next page', 'rrze-multisite-manager') . '</span></button>';
            echo '</div>';
        }

        echo '</div>';
        echo '</div>';

        return (string)ob_get_clean();
    }

    protected function getSitePermanentDeleteUrl(int $siteId): string {
        if ($siteId <= 0) {
            return '';
        }

        return wp_nonce_url(
            add_query_arg(
                array_filter(
                    [
                        'action' => 'rrze_multisite_manager_site_permanent_delete',
                        'site_id' => $siteId,
                        'tab' => $this->getCurrentSiteOverviewTab(),
                    ],
                    'strlen'
                ),
                admin_url('admin-post.php')
            ),
            'deleteblog_' . $siteId
        );
    }

    protected function getCurrentSiteOverviewTab(): string {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only: navigation, filter and notice parameters, each sanitized or checked against known values; at most one-time notices of the current user are removed. Changes go through admin-post/AJAX handlers with nonce checks.
        $page = isset($_GET['page']) ? sanitize_key((string)wp_unslash($_GET['page'])) : '';
        $tab = isset($_GET['tab']) ? sanitize_key((string)wp_unslash($_GET['tab'])) : '';
        $siteOverviewSlug = (string)($this->config->getMenuSettings()['site_overview_slug'] ?? 'rrze-multisite-manager-site-overview');
        $allowedTabs = ['all', 'active', 'archived', 'blocked', 'deleted', 'provisioning', 'dns-missing', 'unreachable'];

        if ($page !== $siteOverviewSlug) {
            return '';
        }

        if (!in_array($tab, $allowedTabs, true)) {
            return 'all';
        }

        return $tab;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    protected function renderSiteTableSortButton(string $key, string $label): string {
        return '<button type="button" class="rrze-msm-site-table-sort" data-sort-key="' . esc_attr($key) . '" data-sort-direction="asc"><span>' . esc_html($label) . '</span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button>';
    }

    protected function getSiteTablePerPageOptions(int $defaultPerPage): array {
        $sourceOptions = [$defaultPerPage, 10, 30, 50, 100];
        $options = [];
        $value = 0;

        foreach ($sourceOptions as $value) {
            $value = (int)$value;

            if (!$this->isValidPerPageOption($value) || in_array($value, $options, true)) {
                continue;
            }

            $options[] = $value;
        }

        return $options;
    }

    protected function isValidPerPageOption(int $value): bool {
        return $value > 0;
    }

    protected function normalizeSiteTableSortKey(string $sortKey): string {
        $sortKey = str_replace('_', '-', sanitize_key($sortKey));

        if (!in_array($sortKey, ['name', 'registered', 'last-updated', 'admin-email', 'storage'], true)) {
            return 'name';
        }

        return $sortKey;
    }
}
