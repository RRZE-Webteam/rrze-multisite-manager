<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

use RRZE\MultisiteManager\Support\WidgetMarkup;

defined('ABSPATH') || exit;

/**
 * Tab "Storage distribution": top-level folders of the uploads directory
 * with share bars, then the largest files (FileTable). Both tables sort and
 * paginate in the browser (rrze-msm-site-table-wrap).
 */
class DistributionTab {
    protected PageContext $context;
    protected FileTable $fileTable;

    public function __construct(PageContext $context, FileTable $fileTable) {
        $this->context = $context;
        $this->fileTable = $fileTable;
    }

    public function render(): string {
        if (!$this->context->isAnalysisReady()) {
            return '';
        }

        return '<div class="rrze-msm-grid">'
            . '<section class="rrze-msm-widget rrze-msm-widget-w-full" id="rrze-msm-storage-folders">'
            . '<header class="rrze-msm-widget-header"><h2>' . esc_html__('Top-level folders in the uploads directory', 'rrze-multisite-manager') . '</h2>'
            . '<p>' . esc_html__('Shows which top-level folders in the uploads area consume how much storage.', 'rrze-multisite-manager') . '</p></header>'
            . $this->renderFolderTable()
            . '</section>'
            . '<section class="rrze-msm-widget rrze-msm-widget-w-full" id="rrze-msm-storage-largest-files">'
            . '<header class="rrze-msm-widget-header"><h2>' . esc_html__('Largest files', 'rrze-multisite-manager') . '</h2>'
            . '<p>' . esc_html__('Files in the uploads folder with the highest storage consumption.', 'rrze-multisite-manager') . '</p></header>'
            . $this->renderLargestFiles()
            . '</section>'
            . '</div>';
    }

    protected function renderSortHeader(string $key, string $label, string $direction, bool $isNumeric = false): string {
        return '<th scope="col"' . ($isNumeric ? ' class="rrze-msm-col-numeric"' : '') . '>'
            . '<button type="button" class="rrze-msm-site-table-sort" data-sort-key="' . esc_attr($key) . '" data-sort-direction="' . esc_attr($direction) . '">'
            . '<span>' . esc_html($label) . '</span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>';
    }

    protected function renderPagination(): string {
        return '<div class="tablenav bottom"><div class="tablenav-pages rrze-msm-site-table-pagination" aria-label="' . esc_attr__('Pagination', 'rrze-multisite-manager') . '"></div></div>';
    }

    protected function renderFolderTable(): string {
        $directories = (array)($this->context->getAnalysis()['top_level_directories'] ?? []);
        $rows = '';
        $directory = [];
        $percent = 0;

        if (empty($directories)) {
            return WidgetMarkup::notice(__('No usable folder data was found in the uploads directory.', 'rrze-multisite-manager'));
        }

        foreach ($directories as $directory) {
            $percent = max(0, min(100, (int)($directory['percent'] ?? 0)));
            $rows .= '<tr data-sort-name="' . esc_attr(mb_strtolower((string)($directory['path'] ?? ''))) . '" data-sort-files="' . esc_attr((string)(int)($directory['file_count'] ?? 0)) . '" data-sort-size="' . esc_attr((string)(int)($directory['size_bytes'] ?? 0)) . '" data-sort-share="' . esc_attr((string)$percent) . '">'
                . '<td><code>' . esc_html((string)($directory['path'] ?? '')) . '</code>' . $this->renderFolderLabels((array)$directory) . '</td>'
                . '<td class="rrze-msm-col-numeric">' . esc_html(number_format_i18n((int)($directory['file_count'] ?? 0))) . '</td>'
                . '<td class="rrze-msm-col-numeric">' . esc_html((string)($directory['size_label'] ?? '')) . '</td>'
                . '<td class="rrze-msm-col-numeric rrze-msm-share-cell">'
                . '<span class="rrze-msm-share-bar" aria-hidden="true"><span class="rrze-msm-share-bar-fill" style="width: ' . esc_attr((string)$percent) . '%;"></span></span>'
                /* translators: %d: directory storage percentage. */
                . '<span class="rrze-msm-share-value">' . esc_html(sprintf(__('%d%%', 'rrze-multisite-manager'), $percent)) . '</span>'
                . '</td></tr>';
        }

        return '<div class="rrze-msm-site-table-wrap" data-table-id="top-level-directories" data-remember-state="1" data-default-per-page="20" data-current-page="1" data-sort-key="size" data-sort-direction="desc">'
            . '<table class="widefat striped rrze-msm-table"><caption class="screen-reader-text">' . esc_html__('Top-level folders in the uploads directory', 'rrze-multisite-manager') . '</caption><thead><tr>'
            . $this->renderSortHeader('name', __('Folders', 'rrze-multisite-manager'), 'asc')
            . $this->renderSortHeader('files', __('Files', 'rrze-multisite-manager'), 'desc', true)
            . $this->renderSortHeader('size', __('Size', 'rrze-multisite-manager'), 'desc', true)
            . $this->renderSortHeader('share', __('Share', 'rrze-multisite-manager'), 'desc', true)
            . '</tr></thead><tbody>' . $rows . '</tbody></table>'
            . $this->renderPagination()
            . '</div>';
    }

    protected function renderFolderLabels(array $directory): string {
        $html = '';

        if (!empty($directory['plugin_label'])) {
            /* translators: %s: plugin name(s). */
            $html .= ' <span class="rrze-msm-plugin-folder-label">' . esc_html(sprintf(__('Plugin: %s', 'rrze-multisite-manager'), (string)$directory['plugin_label'])) . '</span>';
        }

        if (!empty($directory['protected_label'])) {
            /* translators: %s: plugin name. */
            $html .= ' <span class="rrze-msm-plugin-folder-label">' . esc_html(sprintf(__('Protected files (%s)', 'rrze-multisite-manager'), (string)$directory['protected_label'])) . '</span>';
        }

        return $html;
    }

    protected function renderLargestFiles(): string {
        $files = (array)($this->context->getAnalysis()['largest_files'] ?? []);

        if (empty($files)) {
            return WidgetMarkup::notice(__('No files were found.', 'rrze-multisite-manager'));
        }

        return $this->fileTable->render($files, [
            'id' => 'largest-files',
            'caption' => __('Largest files', 'rrze-multisite-manager'),
            'columns' => ['id', 'file', 'folder', 'type', 'author', 'size', 'modified'],
            'actions' => ['details', 'edit', 'open', 'google'],
            'filters' => true,
        ]);
    }
}
