<?php

namespace RRZE\MultisiteManager\Presentation;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * Table with name filter, row count selection ("Show:") and pagination, the
 * markup of the MSM widget "Plugin overview" (rrze-msm-site-table-wrap). The
 * script of the MSM filters, splits into pages and draws the page
 * navigation in the browser; without script all rows are shown. Rows keep
 * the given order (rrze-msm-server-sorted). For the extension interface
 * (Api::renderFilterTable(), since 1.9.0).
 */
final class FilterTable {
    private Config $config;

    public function __construct(Config $config) {
        $this->config = $config;
    }

    /**
     * $columns: header labels; the first column holds the name. A label
     * may be ['label' => text, 'hidden' => true]: only for screen readers,
     * the header stays empty (since 1.11.0). $rows: name (filter text),
     * cells (one per column: plain text, or ['status' => ok|warning|
     * critical|info|unknown, 'label' => word, 'color' => optional status
     * key] for a status icon, since 1.11.0) and optionally url (link of the
     * first cell, http(s) only; since 1.10.0). $args: table_id,
     * filter_label, filter_placeholder. "" without columns or rows.
     */
    public function render(array $columns, array $rows, array $args): string {
        $tableId = sanitize_key((string)($args['table_id'] ?? 'extension-table'));
        $perPage = $this->getDefaultPerPage();
        $html = '';
        $label = '';
        $row = [];
        $index = 0;
        $cell = '';

        if ($columns === [] || $rows === []) {
            return '';
        }

        $html = '<div class="rrze-msm-site-table-wrap rrze-msm-server-sorted rrze-msm-extension-table" data-table-id="' . esc_attr($tableId) . '" data-default-per-page="' . esc_attr((string)$perPage) . '" data-current-page="1">'
            . '<div class="tablenav top"><div class="alignleft actions">'
            . '<label for="rrze-msm-filter-' . esc_attr($tableId) . '">' . esc_html((string)($args['filter_label'] ?? __('Filter:', 'rrze-multisite-manager'))) . '</label>'
            . '<input type="search" class="rrze-msm-site-table-search" id="rrze-msm-filter-' . esc_attr($tableId) . '" placeholder="' . esc_attr((string)($args['filter_placeholder'] ?? '')) . '">'
            . '<label for="rrze-msm-per-page-' . esc_attr($tableId) . '">' . esc_html__('Show:', 'rrze-multisite-manager') . '</label>'
            . '<select class="rrze-msm-site-table-per-page" id="rrze-msm-per-page-' . esc_attr($tableId) . '">' . $this->renderPerPageOptions($perPage) . '</select>'
            . '</div></div>'
            . '<table class="widefat striped rrze-msm-table">'
            . ((string)($args['caption'] ?? '') !== '' ? '<caption class="screen-reader-text">' . esc_html((string)$args['caption']) . '</caption>' : '')
            . '<thead><tr>';

        foreach ($columns as $label) {
            $html .= '<th scope="col">' . self::renderHeader($label) . '</th>';
        }

        $html .= '</tr></thead><tbody>';

        foreach ($rows as $row) {
            $html .= '<tr data-sort-name="' . esc_attr(mb_strtolower((string)($row['name'] ?? ''))) . '">';

            foreach (array_values((array)($row['cells'] ?? [])) as $index => $cell) {
                $html .= $index === 0
                    ? '<th scope="row">' . self::renderName((string)$cell, (string)($row['url'] ?? '')) . '</th>'
                    : self::renderCell($cell);
            }

            $html .= '</tr>';
        }

        return $html . '</tbody></table>'
            . '<div class="tablenav bottom"><div class="tablenav-pages rrze-msm-site-table-pagination" aria-label="' . esc_attr__('Pagination', 'rrze-multisite-manager') . '"></div></div>'
            . '</div>';
    }

    /** Header label; hidden ones only for screen readers. */
    private static function renderHeader($label): string {
        if (is_array($label)) {
            return !empty($label['hidden'])
                ? '<span class="screen-reader-text">' . esc_html((string)($label['label'] ?? '')) . '</span>'
                : esc_html((string)($label['label'] ?? ''));
        }

        return esc_html((string)$label);
    }

    /** Text cell, or status icon (StatusIcon) for ['status' => ..., 'label' => ...]. */
    private static function renderCell($cell): string {
        if (is_array($cell)) {
            return '<td class="rrze-msm-status-cell">' . StatusIcon::render((string)($cell['status'] ?? ''), (string)($cell['label'] ?? ''), (string)($cell['color'] ?? '')) . '</td>';
        }

        return '<td>' . esc_html((string)$cell) . '</td>';
    }

    /** Name, as link if a http(s) address is given. */
    private static function renderName(string $name, string $url): string {
        if (preg_match('#^https?://#i', $url) !== 1) {
            return esc_html($name);
        }

        return '<a href="' . esc_url($url) . '">' . esc_html($name) . '</a>';
    }

    /** Setting "Default number of rows in output tables" (Dashboard). */
    public function getDefaultPerPage(): int {
        $options = get_site_option($this->config->getOptionName(), []);

        return max(1, (int)(is_array($options) ? ($options['dashboard_activity_site_limit'] ?? 10) : 10));
    }

    /** Default first (marked), then the steps of the MSM tables. */
    private function renderPerPageOptions(int $perPage): string {
        $options = array_values(array_unique(array_merge([$perPage], Config::EXTENSION_TABLE_PER_PAGE_OPTIONS)));
        $html = '';
        $option = 0;

        foreach ($options as $option) {
            $html .= '<option value="' . esc_attr((string)$option) . '"' . ($option === $perPage ? ' selected="selected"' : '') . '>'
                . esc_html($option === $perPage ? sprintf(
                    /* translators: %d: number of rows shown by default. */
                    __('Default (%d)', 'rrze-multisite-manager'),
                    $option
                ) : (string)$option)
                . '</option>';
        }

        return $html;
    }
}
