<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Support\WidgetMarkup;

defined('ABSPATH') || exit;

/**
 * Tab "Overview": answers how much storage is used, when the analysis ran
 * and what can be done. Key figures as stat tiles, then widgets in the
 * dashboard grid: what you can do, media library by type, largest folders,
 * largest files. Read-only; all actions link into the other tabs.
 */
class OverviewTab {
    protected PageContext $context;
    protected FileTable $fileTable;

    public function __construct(PageContext $context, FileTable $fileTable) {
        $this->context = $context;
        $this->fileTable = $fileTable;
    }

    public function render(): string {
        if (!$this->context->isAnalysisReady()) {
            return empty($this->context->getAnalysis()['error'])
                ? $this->renderWidget('', __('Storage analysis', 'rrze-multisite-manager'), WidgetMarkup::notice(__('There is no completed storage analysis for this website yet. The results appear here after the next scheduled run.', 'rrze-multisite-manager')), 'full')
                : '';
        }

        return '<div class="rrze-msm-grid rrze-msm-storage-overview">'
            . $this->renderWidget('key-figures', __('Key figures', 'rrze-multisite-manager'), WidgetMarkup::statTiles($this->getTiles()), 'full')
            . $this->renderWidget('actions', __('What you can do', 'rrze-multisite-manager'), $this->renderActions(), 'half')
            . $this->renderWidget('media-types', __('Media library by type', 'rrze-multisite-manager'), $this->renderMediaTypes(), 'half')
            . $this->renderWidget('folders', __('Largest folders', 'rrze-multisite-manager'), $this->renderFolders(), 'half')
            . $this->renderWidget('files', __('Largest files', 'rrze-multisite-manager'), $this->renderFiles(), 'half')
            . '</div>';
    }

    protected function renderWidget(string $id, string $title, string $content, string $width): string {
        return '<section class="rrze-msm-widget rrze-msm-widget-w-' . esc_attr($width) . '"' . ($id !== '' ? ' id="rrze-msm-storage-' . esc_attr($id) . '"' : '') . '>'
            . '<header class="rrze-msm-widget-header"><h2>' . esc_html($title) . '</h2></header>'
            . $content
            . '</section>';
    }

    /** @return array<int, array<string, mixed>> */
    protected function getTiles(): array {
        $analysis = $this->context->getAnalysis();
        $summary = (array)$this->context->get('site_summary', []);
        $stats = is_array($analysis['attachment_stats'] ?? null) ? $analysis['attachment_stats'] : [];
        $used = isset($analysis['actual_bytes']) ? $this->formatTileSize((int)$analysis['actual_bytes']) : (string)($analysis['actual_label'] ?? '');
        $measuredBytes = $summary['storage']['used_bytes'] ?? null;
        $differenceBytes = $analysis['difference_bytes'] ?? null;
        $usedDetail = '';
        $directoryCount = (int)($analysis['total_directories'] ?? 0);

        if ($used === '') {
            $used = (string)($summary['storage']['used_label'] ?? __('Unknown', 'rrze-multisite-manager'));
        }

        // Only super admins see the comparison with the last measurement.
        if ($this->context->getPermissions()->canSeeDiagnosis() && is_numeric($measuredBytes) && is_numeric($differenceBytes)) {
            $usedDetail = sprintf(
                /* translators: 1: last measured storage usage, 2: difference to the analysis. */
                __('Last measured: %1$s (%2$s)', 'rrze-multisite-manager'),
                $this->formatTileSize((int)$measuredBytes),
                ((int)$differenceBytes >= 0 ? '+' : '-') . $this->formatTileSize(abs((int)$differenceBytes))
            );
        } elseif ($this->context->getPermissions()->canSeeDiagnosis() && !empty($summary['storage']['used_label'])) {
            $usedDetail = sprintf(
                /* translators: 1: last measured storage usage, 2: difference to the analysis. */
                __('Last measured: %1$s (%2$s)', 'rrze-multisite-manager'),
                (string)$summary['storage']['used_label'],
                (string)($analysis['difference_label'] ?? '')
            );
        }

        return [
            ['label' => __('Used storage', 'rrze-multisite-manager'), 'value' => $used, 'detail' => $usedDetail],
            [
                'label' => __('Files', 'rrze-multisite-manager'),
                'value' => (int)($analysis['total_files'] ?? 0),
                'detail' => sprintf(
                    /* translators: %s: number of folders the files are spread over. */
                    _n('%s folder', '%s folders', $directoryCount, 'rrze-multisite-manager'),
                    number_format_i18n($directoryCount)
                ),
            ],
            [
                'label' => __('Media files', 'rrze-multisite-manager'),
                'value' => (int)($stats['attachment_count'] ?? 0),
                /* translators: %s: number of generated image variants. */
                'detail' => sprintf(__('%s generated image variants', 'rrze-multisite-manager'), number_format_i18n((int)($stats['derived_variant_count'] ?? 0))),
            ],
            $this->getSavingsTile(),
        ];
    }

    /**
     * Possible savings: files without media library entry and media library
     * files, both without detected use. The same sum as the counter of the
     * cleanup tab; plugin folders and image sizes stay out because they can
     * overlap with the files without media library entry.
     */
    protected function getSavingsTile(): array {
        $totals = $this->context->getCategoryTotals();
        $count = 0;
        $bytes = 0;
        $category = '';

        if (!isset($totals['deletable']) && !isset($totals['media-unused'])) {
            return [
                'label' => __('Possible savings', 'rrze-multisite-manager'),
                'value' => '–',
                'detail' => __('Known after the reference check', 'rrze-multisite-manager'),
            ];
        }

        foreach (['deletable', 'media-unused'] as $category) {
            $count += (int)($totals[$category]['count'] ?? 0);
            $bytes += (int)($totals[$category]['bytes'] ?? 0);
        }

        /* translators: %s: number of files. */
        $detail = _n('%s file without detected use', '%s files without detected use', $count, 'rrze-multisite-manager');

        return [
            'label' => __('Possible savings', 'rrze-multisite-manager'),
            'value' => $this->formatTileSize($bytes),
            'detail' => sprintf($detail, number_format_i18n($count)),
        ];
    }

    /**
     * Short value for a stat tile: whole numbers below one gigabyte
     * ("576 MB"), two decimals from one gigabyte on ("1.07 GB"), so the
     * value fits on one line.
     */
    protected function formatTileSize(int $bytes): string {
        return size_format(max(0, $bytes), $bytes >= GB_IN_BYTES ? 2 : 0);
    }

    /** One row per cleanup category with hits, plus metadata and file lookup. */
    protected function renderActions(): string {
        $totals = $this->context->getCategoryTotals();
        $rows = '';
        $category = '';
        $definition = [];
        $metadataCount = $this->context->getMetadataCount();

        // Only categories the user can act on; "still in use" and the diagnosis list are not actions.
        foreach (['deletable', 'media-unused', 'plugin-folders', 'variants'] as $category) {
            if (empty($totals[$category]['count'])) {
                continue;
            }

            $definition = CleanupCategories::get($category);
            $rows .= $this->renderActionRow(
                $definition['overview'],
                $definition['badge'],
                $definition['badge_type'],
                $this->formatCountAndSize($totals[$category]),
                $this->context->getUrl('cleanup', ['cleanup_filter' => $category])
            );
        }

        if ($metadataCount !== null && $metadataCount > 0) {
            $rows .= $this->renderActionRow(
                __('Media library entries with missing metadata', 'rrze-multisite-manager'),
                __('Incomplete', 'rrze-multisite-manager'),
                'info',
                number_format_i18n($metadataCount),
                $this->context->getUrl('metadata')
            );
        }

        $html = $rows !== '' ? '<ul class="rrze-msm-storage-actions">' . $rows . '</ul>' : '';

        if (!$this->context->isReferenceCheckComplete()) {
            $html .= WidgetMarkup::notice($this->context->getPendingReferenceCheckText());
        } elseif ($rows === '') {
            $html .= WidgetMarkup::notice(__('No files that may no longer be needed were found.', 'rrze-multisite-manager'), 'success');
        }

        return $html . '<p class="rrze-msm-storage-widget-link"><a href="' . esc_url($this->context->getUrl(PageContext::FILE_VIEW)) . '">' . esc_html__('Look up a media file', 'rrze-multisite-manager') . '</a></p>';
    }

    protected function renderActionRow(string $label, string $badge, string $badgeType, string $value, string $url): string {
        return '<li><span class="rrze-msm-storage-actions-label"><a href="' . esc_url($url) . '">' . esc_html($label) . '</a> '
            . '<span class="rrze-msm-badge rrze-msm-badge-' . esc_attr($badgeType) . '">' . esc_html($badge) . '</span></span>'
            . '<span class="rrze-msm-storage-actions-value">' . esc_html($value) . '</span></li>';
    }

    /** @param array{count: int, bytes: int, partial: bool} $total */
    protected function formatCountAndSize(array $total): string {
        $text = sprintf(
            /* translators: 1: number of files, 2: storage size. */
            _n('%1$s file, %2$s', '%1$s files, %2$s', (int)$total['count'], 'rrze-multisite-manager'),
            number_format_i18n((int)$total['count']),
            size_format((int)$total['bytes'])
        );

        return !empty($total['partial'])
            /* translators: %s: number of files and size of the checked files. */
            ? sprintf(__('%s (largest files checked)', 'rrze-multisite-manager'), $text)
            : $text;
    }

    /** Storage per media type; split into flagged parts by MediaTypeChart. */
    protected function renderMediaTypes(): string {
        $libraryUrl = (string)$this->context->get('site_media_library_url', '');

        return (new MediaTypeChart($this->context))->render()
            . ($libraryUrl !== '' ? '<p class="rrze-msm-storage-widget-link"><a href="' . esc_url($libraryUrl) . '">' . esc_html__('Open media library', 'rrze-multisite-manager') . '</a></p>' : '');
    }

    protected function renderFolders(): string {
        $rows = [];
        $directory = [];

        foreach (array_slice((array)($this->context->getAnalysis()['top_level_directories'] ?? []), 0, Config::STORAGE_OVERVIEW_TOP_ROWS) as $directory) {
            $rows[] = [
                'label' => (string)($directory['path'] ?? ''),
                'value' => (int)($directory['size_bytes'] ?? 0),
                'value_label' => (string)($directory['size_label'] ?? ''),
            ];
        }

        if (empty($rows)) {
            return WidgetMarkup::notice(__('No usable folder data was found in the uploads directory.', 'rrze-multisite-manager'));
        }

        return WidgetMarkup::rankedBars($rows, __('Largest folders', 'rrze-multisite-manager'))
            . $this->renderMoreLink(__('Show storage distribution', 'rrze-multisite-manager'));
    }

    protected function renderFiles(): string {
        $files = array_slice((array)($this->context->getAnalysis()['largest_files'] ?? []), 0, Config::STORAGE_OVERVIEW_TOP_ROWS);
        $html = '';
        $file = [];

        foreach ($files as $file) {
            $html .= '<tr><td class="rrze-msm-media-file-name">' . $this->fileTable->renderFileName((array)$file) . '</td>'
                . '<td class="rrze-msm-col-numeric">' . esc_html((string)($file['size_label'] ?? '')) . '</td></tr>';
        }

        if ($html === '') {
            return WidgetMarkup::notice(__('No files were found.', 'rrze-multisite-manager'));
        }

        return '<table class="widefat striped rrze-msm-table"><caption class="screen-reader-text">' . esc_html__('Largest files', 'rrze-multisite-manager') . '</caption><thead><tr>'
            . '<th scope="col">' . esc_html__('File', 'rrze-multisite-manager') . '</th>'
            . '<th scope="col" class="rrze-msm-col-numeric">' . esc_html__('Size', 'rrze-multisite-manager') . '</th>'
            . '</tr></thead><tbody>' . $html . '</tbody></table>'
            . $this->renderMoreLink(__('Show all largest files', 'rrze-multisite-manager'), '#rrze-msm-storage-largest-files');
    }

    protected function renderMoreLink(string $label, string $anchor = ''): string {
        return '<p class="rrze-msm-storage-widget-link"><a href="' . esc_url($this->context->getUrl('distribution') . $anchor) . '">' . esc_html($label) . '</a></p>';
    }
}
