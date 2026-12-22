<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

use RRZE\MultisiteManager\Support\WidgetMarkup;

defined('ABSPATH') || exit;

/**
 * Tab "Missing metadata": status of the metadata check (part of the
 * scheduled storage analysis) and one table per media category with the
 * entries whose alternative text, caption or description is missing.
 * The tables sort and paginate in the browser (rrze-msm-site-table-wrap).
 */
class MetadataTab {
    protected PageContext $context;

    public function __construct(PageContext $context) {
        $this->context = $context;
    }

    public function render(): string {
        $analysis = $this->getMetadataAnalysis();
        $status = (string)($analysis['status'] ?? 'idle');
        $counts = is_array($analysis['counts'] ?? null) ? $analysis['counts'] : [];
        $results = is_array($analysis['results'] ?? null) ? $analysis['results'] : [];
        $html = $this->renderTruncatedNotice($analysis)
            . '<section class="rrze-msm-widget rrze-msm-widget-span-12">'
            . '<header class="rrze-msm-widget-header"><h2>' . esc_html__('Missing metadata', 'rrze-multisite-manager') . '</h2>'
            . '<p>' . esc_html__('Checks media library entries for missing accessibility and descriptive metadata.', 'rrze-multisite-manager') . '</p></header>'
            . $this->renderStatus($status, !empty($analysis['is_updating']))
            . '</section>';
        $category = '';
        $table = [];

        if ($status !== 'complete') {
            return $html;
        }

        foreach ($this->getTables() as $category => $table) {
            if ((int)($counts[$category] ?? 0) <= 0) {
                continue;
            }

            $html .= '<section class="rrze-msm-widget rrze-msm-widget-span-12">'
                . '<header class="rrze-msm-widget-header"><h2>' . esc_html((string)$table['title']) . '</h2></header>'
                . (empty($results[$category])
                    ? '<p>' . esc_html__('No incomplete metadata was found.', 'rrze-multisite-manager') . '</p>'
                    : $this->renderTable($category, (array)$table['fields'], (array)$results[$category]))
                . '</section>';
        }

        return $html;
    }

    /** @return array<string, mixed> */
    protected function getMetadataAnalysis(): array {
        $analysis = $this->context->get('media_metadata_analysis', []);

        return is_array($analysis) ? $analysis : [];
    }

    /** @return array<string, array{title: string, fields: array<string, string>}> */
    protected function getTables(): array {
        $shortFields = [
            'caption' => __('Short description', 'rrze-multisite-manager'),
            'description' => __('Description', 'rrze-multisite-manager'),
        ];

        return [
            'images' => [
                'title' => __('Images with missing metadata', 'rrze-multisite-manager'),
                'fields' => [
                    'alt' => __('Alternative text', 'rrze-multisite-manager'),
                    'caption' => __('Caption', 'rrze-multisite-manager'),
                    'description' => __('Description', 'rrze-multisite-manager'),
                ],
            ],
            'documents' => ['title' => __('Documents with missing metadata', 'rrze-multisite-manager'), 'fields' => $shortFields],
            'spreadsheets' => ['title' => __('Spreadsheets with missing metadata', 'rrze-multisite-manager'), 'fields' => $shortFields],
            'audio_video' => ['title' => __('Audio and video files with missing metadata', 'rrze-multisite-manager'), 'fields' => $shortFields],
        ];
    }

    protected function renderTruncatedNotice(array $analysis): string {
        if (empty($analysis['result_truncated'])) {
            return '';
        }

        return WidgetMarkup::notice(
            !empty($analysis['requires_reanalysis'])
                ? __('The stored analysis exceeded its storage limit. Run the analysis again to restore its details.', 'rrze-multisite-manager')
                : __('Some analysis details were shortened or omitted. Summary totals are unchanged.', 'rrze-multisite-manager'),
            'warning'
        );
    }

    /**
     * Only while the check is pending; date and completion are in the status
     * line under the title. While a new check runs, the last results stay
     * visible below the notice.
     */
    protected function renderStatus(string $status, bool $isUpdating): string {
        if ($status === 'running' || $isUpdating) {
            return WidgetMarkup::notice($this->context->getUpdatingText());
        }

        if ($status !== 'complete') {
            return '<p>' . esc_html__('Missing metadata will be checked with the next scheduled storage analysis.', 'rrze-multisite-manager') . '</p>';
        }

        return '';
    }

    protected function renderSortHeader(string $key, string $label, string $direction): string {
        return '<th scope="col"><button type="button" class="rrze-msm-site-table-sort" data-sort-key="' . esc_attr($key) . '" data-sort-direction="' . esc_attr($direction) . '">'
            . '<span>' . esc_html($label) . '</span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>';
    }

    /** @param array<string, string> $fields */
    protected function renderTable(string $category, array $fields, array $entries): string {
        $head = '';
        $rows = '';
        $label = '';
        $entry = [];

        if ($category === 'images') {
            $head .= '<th scope="col">' . esc_html__('Preview', 'rrze-multisite-manager') . '</th>';
        } elseif ($category === 'documents') {
            $head .= '<th scope="col" class="rrze-msm-media-metadata-document-type"><span class="screen-reader-text">' . esc_html__('Document type', 'rrze-multisite-manager') . '</span></th>';
        }

        $head .= $this->renderSortHeader('name', __('Name', 'rrze-multisite-manager'), 'asc');

        foreach ($fields as $label) {
            $head .= '<th scope="col" class="rrze-msm-media-metadata-status">' . esc_html($label) . '</th>';
        }

        $head .= $this->renderSortHeader('modified', __('Last modified', 'rrze-multisite-manager'), 'desc');

        foreach ($entries as $entry) {
            $rows .= $this->renderRow($category, array_keys($fields), (array)$entry);
        }

        return '<div class="rrze-msm-site-table-wrap" data-table-id="media-metadata-' . esc_attr($category) . '" data-remember-state="1" data-default-per-page="20" data-current-page="1" data-sort-key="missing" data-sort-direction="desc">'
            . '<table class="widefat striped rrze-msm-table rrze-msm-media-metadata-table"><caption class="screen-reader-text">' . esc_html((string)($this->getTables()[$category]['title'] ?? '')) . '</caption><thead><tr>' . $head . '</tr></thead><tbody>' . $rows . '</tbody></table>'
            . '<div class="tablenav bottom"><div class="tablenav-pages rrze-msm-site-table-pagination" aria-label="' . esc_attr__('Pagination', 'rrze-multisite-manager') . '"></div></div>'
            . '</div>';
    }

    /** @param list<string> $fieldNames */
    protected function renderRow(string $category, array $fieldNames, array $entry): string {
        $title = (string)($entry['title'] ?? '');
        $html = '<tr data-sort-name="' . esc_attr(mb_strtolower($title)) . '" data-sort-missing="' . esc_attr((string)(int)($entry['missing_count'] ?? 0)) . '" data-sort-modified="' . esc_attr((string)(int)($entry['modified_timestamp'] ?? 0)) . '">';
        $fieldName = '';

        if ($category === 'images') {
            $html .= '<td>' . (!empty($entry['preview_url']) ? '<img class="rrze-msm-media-metadata-preview" src="' . esc_url((string)$entry['preview_url']) . '" alt="">' : '') . '</td>';
        } elseif ($category === 'documents') {
            $html .= '<td class="rrze-msm-media-metadata-document-type"><span class="dashicons dashicons-media-document" aria-hidden="true"></span>'
                . '<span class="screen-reader-text">' . esc_html((string)($entry['mime_type'] ?? __('Document', 'rrze-multisite-manager'))) . '</span></td>';
        }

        $html .= '<td class="rrze-msm-media-metadata-name"><strong>' . esc_html($title) . '</strong>' . $this->renderRowActions($entry) . '</td>';

        foreach ($fieldNames as $fieldName) {
            $html .= '<td class="rrze-msm-media-metadata-status">' . (!empty($entry['fields'][$fieldName])
                ? '<span class="dashicons dashicons-yes-alt rrze-msm-media-metadata-present"><span class="screen-reader-text">' . esc_html__('Available', 'rrze-multisite-manager') . '</span></span>'
                : '<span class="dashicons dashicons-dismiss rrze-msm-media-metadata-missing"><span class="screen-reader-text">' . esc_html__('Missing', 'rrze-multisite-manager') . '</span></span>') . '</td>';
        }

        return $html . '<td>' . esc_html((string)($entry['modified_label'] ?? '')) . '</td></tr>';
    }

    protected function renderRowActions(array $entry): string {
        $attachmentId = absint($entry['attachment_id'] ?? 0);
        $siteId = $this->context->getSiteId();
        $detailsUrl = $this->context->getFileDetailsUrl($attachmentId, 'metadata');
        $editUrl = $attachmentId > 0 && $siteId > 0
            ? get_admin_url($siteId, 'post.php?post=' . $attachmentId . '&action=edit')
            : (string)($entry['media_edit_url'] ?? '');
        $actions = [];

        if ($detailsUrl !== '') {
            $actions[] = '<span class="media-details"><a href="' . esc_url($detailsUrl) . '">' . esc_html__('Media file details', 'rrze-multisite-manager') . '</a></span>';
        }

        if ($editUrl !== '') {
            $actions[] = '<span class="edit"><a href="' . esc_url($editUrl) . '">' . esc_html__('Edit', 'rrze-multisite-manager') . '</a></span>';
        }

        return empty($actions) ? '' : '<div class="row-actions">' . implode(' | ', $actions) . '</div>';
    }
}
