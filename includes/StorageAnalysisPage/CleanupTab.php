<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Support\WidgetMarkup;

defined('ABSPATH') || exit;

/**
 * Tab "Clean up": one cleanup category at a time, chosen with filter links
 * with counters (cleanup_filter) as in WordPress list tables. Only
 * categories with entries that the user may see are offered; without a
 * valid filter the first one opens. Each category has a heading with a
 * badge, a short explanation and one FileTable configuration.
 */
class CleanupTab {
    /** Table configuration per category: analysis key, table id, columns, selection, row actions. */
    protected const TABLES = [
        'deletable' => ['orphan_files_without_content_matches', 'orphan-files-unreferenced', ['file', 'folder', 'type', 'author', 'size', 'modified'], 'file', ['open', 'google', 'delete']],
        'candidates' => ['largest_orphan_files', 'orphan-files-candidates', ['file', 'folder', 'type', 'author', 'size', 'modified'], 'file', ['open', 'google', 'delete']],
        'media-unused' => ['unused_attachment_files', 'unused-attachment-files', ['id', 'file', 'folder', 'type', 'author', 'size', 'modified'], 'attachment', ['details', 'edit', 'open', 'delete', 'google']],
        'variants' => ['largest_unregistered_image_size_variants', 'unregistered-image-size-variants', ['file', 'image-size', 'author', 'size', 'references'], '', ['details', 'edit', 'open']],
        'in-use' => ['orphan_files_found_in_content', 'orphan-files-referenced', ['file', 'folder', 'type', 'author', 'size', 'references'], '', ['open', 'google']],
        'used' => ['used_attachment_files', 'used-attachment-files', ['id', 'file', 'type', 'author', 'size', 'references'], '', ['details', 'edit', 'open']],
    ];

    protected PageContext $context;
    protected FileTable $fileTable;

    public function __construct(PageContext $context, FileTable $fileTable) {
        $this->context = $context;
        $this->fileTable = $fileTable;
    }

    public function render(): string {
        $counts = $this->getFilterCounts();
        $current = $this->resolveFilter($counts);
        $html = '<div class="rrze-msm-grid" id="rrze-msm-cleanup"><section class="rrze-msm-widget rrze-msm-widget-w-full">'
            . '<header class="rrze-msm-widget-header"><h2>' . esc_html__('Files that may no longer be needed', 'rrze-multisite-manager') . '</h2>'
            . '<p>' . esc_html__('Files without a media library entry and media library files for which the analysis found no use on this website. Review them before deleting.', 'rrze-multisite-manager') . '</p></header>'
            . '<details class="rrze-msm-storage-check-details"><summary>' . esc_html__('How was this checked?', 'rrze-multisite-manager') . '</summary>'
            . '<p>' . esc_html__('The base analysis lists all files in the uploads directory and compares them with the attachment index of the media library. The reference check then searches the content of posts and pages, blocks, templates, widgets and inspected meta fields for the file URLs. Files without a media library entry also count as used if active plugins, MU plugins or the active theme register them through register/enqueue calls.', 'rrze-multisite-manager') . '</p>'
            . '<p>' . esc_html__('Not detected: uses in theme options, in most other meta fields, on other websites of the network and in external documents or links.', 'rrze-multisite-manager') . '</p>'
            . '</details>'
            . $this->renderDeleteNotice()
            . (new PluginFolderTable($this->context))->renderNotice()
            . $this->renderFilterLinks($counts, $current);

        if ($current === '') {
            $html .= $this->context->isReferenceCheckComplete()
                ? WidgetMarkup::notice(__('No files that may no longer be needed were found.', 'rrze-multisite-manager'), 'success')
                : WidgetMarkup::notice($this->context->getPendingReferenceCheckText());
        } else {
            $html .= $this->renderCategory($current);
        }

        $html .= '</section></div>';

        if ($this->canDeleteInCategory($current)) {
            $html .= (new DeleteDialog($this->context))->render();
        }

        return $html;
    }

    /** Editors: what they can delete here and what stays with administrators. */
    protected function renderEditorNotice(string $category): string {
        if ($category !== 'media-unused' || empty($this->context->get('is_local_editor_view'))) {
            return '';
        }

        return WidgetMarkup::notice(__('You can delete the media library entries you are allowed to delete; entries of other people without this right have no checkbox. Files without a media library entry are cleaned up by the administrators of this website.', 'rrze-multisite-manager'));
    }

    /**
     * Whether the user may delete in a category at all: media library
     * entries (media-unused) also editors, files without entry administrators.
     */
    protected function canDeleteInCategory(string $category): bool {
        if ($category === 'media-unused') {
            return !empty($this->context->get('can_delete_storage_attachments'));
        }

        return in_array($category, ['deletable', 'candidates'], true) && !empty($this->context->get('can_delete_storage_files'));
    }

    /** Shown instead of the tab while no analysis result exists. */
    public static function renderMissingAnalysis(): string {
        return '<div class="rrze-msm-grid"><section class="rrze-msm-widget rrze-msm-widget-w-full">'
            . WidgetMarkup::notice(__('There is no completed storage analysis for this website yet. The results appear here after the next scheduled run.', 'rrze-multisite-manager'))
            . '</section></div>';
    }

    /**
     * Number of entries per category the user may see, in display order.
     * Plugin folders count all folders, as the table lists all of them.
     *
     * @return array<string, int>
     */
    protected function getFilterCounts(): array {
        $totals = $this->context->getCategoryTotals();
        $counts = [];
        $category = '';

        foreach (CleanupCategories::ORDER as $category) {
            if (!isset($totals[$category])) {
                continue;
            }

            $counts[$category] = $category === 'plugin-folders'
                ? count(array_filter((array)($this->context->getAnalysis()['plugin_upload_folders'] ?? []), 'is_array'))
                : (int)$totals[$category]['count'];
        }

        return array_filter($counts);
    }

    /** @param array<string, int> $counts */
    protected function resolveFilter(array $counts): string {
        $requested = $this->context->getRequestedCleanupFilter();

        if (isset($counts[$requested])) {
            return $requested;
        }

        return (string)(array_key_first($counts) ?? '');
    }

    /** @param array<string, int> $counts */
    protected function renderFilterLinks(array $counts, string $current): string {
        $items = [];
        $category = '';
        $count = 0;

        if (count($counts) < 2) {
            return '';
        }

        foreach ($counts as $category => $count) {
            $items[] = '<li class="' . esc_attr($category) . '"><a href="' . esc_url($this->context->getUrl('cleanup', ['cleanup_filter' => $category])) . '"'
                . ($category === $current ? ' class="current" aria-current="page"' : '') . '>'
                . esc_html(CleanupCategories::get($category)['filter'])
                . ' <span class="count">(' . esc_html(number_format_i18n($count)) . ')</span></a>';
        }

        return '<nav class="rrze-msm-cleanup-filters" aria-label="' . esc_attr__('Cleanup categories', 'rrze-multisite-manager') . '"><ul class="subsubsub">'
            . implode(' |</li>', $items) . '</li></ul></nav>';
    }

    protected function renderCategory(string $category): string {
        $definition = CleanupCategories::get($category);
        $html = '<div class="rrze-msm-cleanup-category">'
            . '<h3 id="rrze-msm-cleanup-' . esc_attr($category) . '">' . esc_html($definition['title']) . ' ' . CleanupCategories::renderBadge($category) . '</h3>'
            . '<p>' . esc_html($definition['description']) . '</p>'
            . $this->renderEditorNotice($category)
            . $this->renderStaleNotice($category)
            . $this->renderCategoryNotices($category);

        if ($category === 'plugin-folders') {
            return $html . (new PluginFolderTable($this->context))->render() . '</div>';
        }

        return $html . $this->renderFileTable($category) . '</div>';
    }

    protected function renderFileTable(string $category): string {
        $analysis = $this->context->getAnalysis();
        $table = self::TABLES[$category];

        return $this->fileTable->render((array)($analysis[$table[0]] ?? []), [
            'id' => $table[1],
            'caption' => (string)CleanupCategories::get($category)['title'],
            'columns' => $table[2],
            'selection' => $table[3],
            'actions' => $table[4],
            'filters' => true,
            'references' => $category === 'variants' ? $this->getVariantResultsByPath($analysis) : [],
            'references_checked' => $category !== 'variants' || $this->context->isReferenceCheckComplete(),
            'category' => (string)CleanupCategories::get($category)['filter'],
        ]);
    }

    /**
     * Outdated analysis (AnalysisFreshness): every deletion searches the
     * content of posts and pages again, not widgets or templates; therefore
     * "select all matches" stays locked until the next analysis.
     */
    protected function renderStaleNotice(string $category): string {
        $reason = (string)$this->context->get('storage_analysis_stale', '');

        if ($reason === '' || !$this->canDeleteInCategory($category)) {
            return '';
        }

        return WidgetMarkup::notice($reason === 'content'
            ? __('Content of this website has changed since the analysis. Before each deletion the content of posts and pages is searched again, but other places such as widgets or templates are not. Selecting all matches at once is therefore only possible after the next analysis.', 'rrze-multisite-manager')
            : sprintf(
                /* translators: %s: number of days after which an analysis counts as outdated. */
                __('The analysis is older than %s days. Before each deletion the content of posts and pages is searched again, but other places such as widgets or templates are not. Selecting all matches at once is therefore only possible after the next analysis.', 'rrze-multisite-manager'),
                number_format_i18n(Config::STORAGE_ANALYSIS_STALE_DAYS)
            ), 'warning');
    }

    /** Limits of the shown list and how to get further candidates. */
    protected function renderCategoryNotices(string $category): string {
        $analysis = $this->context->getAnalysis();
        $shown = isset(self::TABLES[$category]) ? count((array)($analysis[self::TABLES[$category][0]] ?? [])) : 0;

        if (in_array($category, ['deletable', 'candidates', 'in-use'], true) && !empty($analysis['orphan_files_truncated'])) {
            return WidgetMarkup::notice(sprintf(
                /* translators: 1: total number of potentially orphaned files, 2: configured limit for detailed checks. */
                __('%1$s potentially orphaned files were found. For performance reasons, only the %2$s largest files are checked and shown in detail.', 'rrze-multisite-manager'),
                number_format_i18n((int)($analysis['orphan_file_count'] ?? 0)),
                number_format_i18n((int)($analysis['orphan_files_limit'] ?? 250))
            ), 'warning') . $this->renderRequestForm($category);
        }

        if ($category === 'media-unused' && (int)($analysis['unused_attachment_file_count'] ?? 0) > $shown) {
            return WidgetMarkup::notice(sprintf(
                /* translators: 1: displayed recent unused media files, 2: total unused media files. */
                __('Showing the %1$s newest of %2$s media files without detected references.', 'rrze-multisite-manager'),
                number_format_i18n($shown),
                number_format_i18n((int)$analysis['unused_attachment_file_count'])
            ), 'warning') . $this->renderRequestForm($category);
        }

        if ($category === 'variants' && !empty($analysis['unregistered_image_size_variants_truncated'])) {
            return WidgetMarkup::notice(__('For performance reasons, this list is limited to the largest detected image variants.', 'rrze-multisite-manager'), 'warning');
        }

        if ($category === 'variants' && !$this->context->isReferenceCheckComplete()) {
            return WidgetMarkup::notice(__('Only after the reference check is complete can the page say whether these image variants are still used.', 'rrze-multisite-manager'));
        }

        return '';
    }

    /**
     * Starts a new analysis for those who may request one. Files deleted in
     * the meantime no longer count towards the limit, so further candidates
     * appear.
     */
    protected function renderRequestForm(string $category): string {
        $action = (string)$this->context->get('storage_analysis_request_action', '');
        $siteId = $this->context->getSiteId();

        if ($action === '' || empty($this->context->get('can_request_storage_analysis'))) {
            return '';
        }

        return '<form method="post" action="' . esc_url($action) . '" class="rrze-msm-storage-request-form">'
            . '<input type="hidden" name="action" value="rrze_multisite_manager_request_site_storage_analysis">'
            . '<input type="hidden" name="site_id" value="' . esc_attr((string)$siteId) . '">'
            . '<input type="hidden" name="redirect_to" value="' . esc_attr($this->context->getUrl('cleanup', ['cleanup_filter' => $category])) . '">'
            . '<input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce('rrze_msm_request_site_storage_analysis_' . $siteId)) . '">'
            . '<button type="submit" class="button button-secondary">' . esc_html__('Determine further candidates', 'rrze-multisite-manager') . '</button> '
            . '<span class="description">' . esc_html__('Starts a new analysis. Files deleted in the meantime no longer count towards the limit.', 'rrze-multisite-manager') . '</span>'
            . '</form>';
    }

    /** Result of the last deletion of files or media library entries (after the redirect). */
    protected function renderDeleteNotice(): string {
        $notice = (array)$this->context->get('orphan_file_delete_notice', []);
        $count = (int)($notice['count'] ?? 0);
        $files = array_values(array_filter((array)($notice['files'] ?? []), 'is_scalar'));
        $list = '';
        $file = '';
        $more = '';

        if (empty($notice)) {
            return '';
        }

        foreach ($files as $file) {
            $list .= '<li><code>' . esc_html((string)$file) . '</code></li>';
        }

        if ($list !== '' && $count > count($files)) {
            $more = '<p>' . esc_html(sprintf(
                /* translators: %s: number of deleted files that are not listed. */
                _n('%s more file is not listed.', '%s more files are not listed.', $count - count($files), 'rrze-multisite-manager'),
                number_format_i18n($count - count($files))
            )) . '</p>';
        }

        return '<div class="rrze-msm-notice is-success" role="status"><div class="rrze-msm-notice-content">'
            /* translators: %d: number of deleted files. */
            . '<p>' . esc_html(sprintf(_n('%d file deleted.', '%d files deleted.', $count, 'rrze-multisite-manager'), $count)) . '</p>'
            . ($list !== '' ? '<p><strong>' . esc_html__('Deleted files:', 'rrze-multisite-manager') . '</strong></p><ul>' . $list . '</ul>' . $more : '')
            . '</div></div>';
    }

    /** Results of the reference check for image variants, by path. */
    protected function getVariantResultsByPath(array $analysis): array {
        $results = [];
        $row = [];
        $key = '';

        foreach (['unregistered_image_size_variants_found_in_content', 'unregistered_image_size_variants_without_content_matches'] as $key) {
            foreach ((array)($analysis[$key] ?? []) as $row) {
                if (is_array($row) && !empty($row['path'])) {
                    $results[(string)$row['path']] = $row;
                }
            }
        }

        return $results;
    }
}
