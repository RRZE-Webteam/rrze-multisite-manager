<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * One configurable file table for all file lists of the storage analysis
 * page. Sorting, pagination and the folder/author filter run in the
 * browser (rrze-msm-site-table-wrap in src/js/rrze-multisite-manager.js).
 *
 * Configuration of render():
 * - id: table id (data-table-id)
 * - columns: list of id, file, folder, type, image-size, author, size,
 *   references, modified
 * - selection: '' (none), 'file' (relative_paths[]) or 'attachment'
 *   (attachment_ids[]); only used when the user may delete files
 * - actions: list of details, edit, open, google, delete
 * - filters: folder and upload author filter above the table
 * - references: results of the reference check by path (image variants)
 * - references_checked: whether those results are final
 * - category: name of the cleanup category, shown in the delete dialog
 */
class FileTable {
    protected const COLUMNS = ['id', 'file', 'folder', 'type', 'image-size', 'author', 'size', 'references', 'modified'];

    protected ?PageContext $context;
    protected FileTableFilters $filters;

    public function __construct(?PageContext $context = null) {
        $this->context = $context;
        $this->filters = new FileTableFilters($this);
    }

    /** @param array<int, mixed> $rows */
    public function render(array $rows, array $config): string {
        $config = $this->normalizeConfig($config);
        $id = $config['id'];
        $body = '';
        $row = [];

        foreach ($rows as $row) {
            if (is_array($row)) {
                $body .= $this->renderRow($this->prepareRow($row), $config);
            }
        }

        $html = '<div class="rrze-msm-site-table-wrap" data-table-id="' . esc_attr($id) . '" data-remember-state="1" data-default-per-page="20" data-current-page="1" data-sort-key="size" data-sort-direction="desc">'
            . '<div class="tablenav top">'
            . ($config['selection'] !== '' ? $this->renderBulkActions($config, 'top') : '')
            . ($config['filters'] ? $this->filters->render($rows, $id) : '')
            . $this->renderPerPage($id)
            . '</div>'
            . ($config['selection'] !== '' ? $this->renderSelectMatches() : '')
            . '<table class="widefat striped rrze-msm-table rrze-msm-' . esc_attr($id) . '-table"><caption class="screen-reader-text">' . esc_html((string)($config['caption'] ?? __('Files', 'rrze-multisite-manager'))) . '</caption><thead><tr>' . $this->renderHeader($config) . '</tr></thead>'
            . '<tbody>' . $body . '</tbody></table>'
            . '<div class="tablenav bottom">'
            . ($config['selection'] !== '' ? $this->renderBulkActions($config, 'bottom') : '')
            . '<div class="tablenav-pages rrze-msm-site-table-pagination" aria-label="' . esc_attr__('Pagination', 'rrze-multisite-manager') . '"></div>'
            . '</div></div>';

        if ($config['selection'] === '') {
            return $html;
        }

        // The selection helpers in the JavaScript work per form.
        return '<form method="post" action="' . esc_url((string)$this->get('orphan_file_delete_action', '')) . '">'
            . '<input type="hidden" name="action" value="rrze_multisite_manager_delete_orphan_file">'
            . '<input type="hidden" name="site_id" value="' . esc_attr((string)$this->getSiteId()) . '">'
            . '<input type="hidden" name="_wpnonce" value="' . esc_attr($this->getBulkNonce()) . '">'
            . $html
            . '</form>';
    }

    /** Upload author of a row, or why there is none. */
    public function getAuthorLabel(array $row): string {
        $attachmentId = absint($row['attachment_id'] ?? 0);
        $author = is_array($row['upload_author'] ?? null) ? $row['upload_author'] : [];
        $label = trim((string)($author['label'] ?? ''));

        if ($label !== '') {
            return $label;
        }

        return $attachmentId > 0
            ? __('No upload author', 'rrze-multisite-manager')
            : __('Not registered in media library', 'rrze-multisite-manager');
    }

    /** First level of the upload path (usually the year); empty for the uploads folder itself. */
    public function getFolder(array $row): string {
        $path = (string)($row['path'] ?? '');

        return str_contains($path, '/') ? (string)strstr($path, '/', true) : '';
    }

    public function getRootFolderLabel(): string {
        return __('(uploads folder itself)', 'rrze-multisite-manager');
    }

    /** File name, linked to the media library entry if there is one. */
    public function renderFileName(array $row): string {
        $path = '<code>' . esc_html((string)($row['path'] ?? '')) . '</code>';
        $editUrl = (string)($row['media_edit_url'] ?? '');

        return $editUrl !== '' ? '<a href="' . esc_url($editUrl) . '">' . $path . '</a>' : $path;
    }

    protected function normalizeConfig(array $config): array {
        $config = array_merge([
            'id' => 'files',
            'columns' => ['file', 'type', 'author', 'size'],
            'selection' => '',
            'actions' => ['details', 'edit', 'open'],
            'filters' => false,
            'references' => [],
            'references_checked' => true,
            'category' => '',
        ], $config);
        $config['columns'] = array_values(array_intersect((array)$config['columns'], self::COLUMNS));

        // Files without a media library entry: administrators; media library
        // entries: also editors (each row is checked in canDeleteRow()).
        if (!in_array($config['selection'], ['file', 'attachment'], true)
            || empty($this->get($config['selection'] === 'attachment' ? 'can_delete_storage_attachments' : 'can_delete_storage_files'))) {
            $config['selection'] = '';
            $config['actions'] = array_values(array_diff((array)$config['actions'], ['delete']));
        }

        return $config;
    }

    protected function prepareRow(array $row): array {
        $attachmentId = absint($row['attachment_id'] ?? 0);

        if (empty($row['media_edit_url']) && $attachmentId > 0 && $this->getSiteId() > 0) {
            $row['media_edit_url'] = get_admin_url($this->getSiteId(), 'post.php?post=' . $attachmentId . '&action=edit');
        }

        return $row;
    }

    protected function renderHeader(array $config): string {
        $labels = [
            'id' => [__('ID', 'rrze-multisite-manager'), '', 'asc'],
            'file' => [__('File', 'rrze-multisite-manager'), 'name', 'asc'],
            'folder' => [__('Folder', 'rrze-multisite-manager'), 'folder', 'desc'],
            'type' => [__('Type', 'rrze-multisite-manager'), 'type', 'asc'],
            'image-size' => [__('Former image size', 'rrze-multisite-manager'), 'image-size', 'asc'],
            'author' => [__('Uploaded by', 'rrze-multisite-manager'), 'author', 'asc'],
            'size' => [__('Size', 'rrze-multisite-manager'), 'size', 'desc'],
            'references' => [__('References', 'rrze-multisite-manager'), '', 'asc'],
            'modified' => [__('Last modified', 'rrze-multisite-manager'), 'modified', 'desc'],
        ];
        $html = $config['selection'] !== ''
            ? '<td class="manage-column check-column"><input type="checkbox" class="rrze-msm-orphan-select-all" aria-label="' . esc_attr__('Select all', 'rrze-multisite-manager') . '"></td>'
            : '';
        $column = '';
        $class = '';

        foreach ($config['columns'] as $column) {
            $class = in_array($column, ['id', 'size'], true) ? ' class="rrze-msm-col-numeric"' : '';
            $html .= '<th scope="col"' . $class . '>';

            if ($labels[$column][1] === '') {
                $html .= esc_html($labels[$column][0]) . '</th>';
                continue;
            }

            $html .= '<button type="button" class="rrze-msm-site-table-sort" data-sort-key="' . esc_attr($labels[$column][1]) . '" data-sort-direction="' . esc_attr($labels[$column][2]) . '">'
                . '<span>' . esc_html($labels[$column][0]) . '</span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>';
        }

        return $html;
    }

    protected function renderRow(array $row, array $config): string {
        $path = (string)($row['path'] ?? '');
        $folder = $this->getFolder($row);
        $author = $this->getAuthorLabel($row);
        $html = '<tr data-folder="' . esc_attr($folder) . '" data-author="' . esc_attr($author) . '"'
            . ' data-sort-name="' . esc_attr(mb_strtolower($path)) . '"'
            . ' data-sort-folder="' . esc_attr(mb_strtolower($folder)) . '"'
            . ' data-sort-type="' . esc_attr(mb_strtolower((string)($row['type_label'] ?? ''))) . '"'
            . ' data-sort-image-size="' . esc_attr(mb_strtolower((string)($row['image_size_slug'] ?? ''))) . '"'
            . ' data-sort-author="' . esc_attr(mb_strtolower($author)) . '"'
            . ' data-sort-size="' . esc_attr((string)(int)($row['size_bytes'] ?? 0)) . '"'
            . ' data-sort-modified="' . esc_attr((string)(int)($row['modified_timestamp'] ?? 0)) . '">';
        $column = '';

        if ($config['selection'] !== '') {
            $html .= '<th scope="row" class="check-column">' . ($this->canDeleteRow($row, $config['selection']) ? $this->renderCheckbox($row, $config['selection']) : '') . '</th>';
        }

        foreach ($config['columns'] as $column) {
            $html .= $this->renderCell($column, $row, $config);
        }

        return $html . '</tr>';
    }

    /**
     * Media library entries only with delete_post (editors may lack it for
     * uploads of others); the server checks again before deleting.
     */
    protected function canDeleteRow(array $row, string $selection): bool {
        $attachmentId = 0;

        if ($selection !== 'attachment' || is_super_admin()) {
            return true;
        }

        $attachmentId = absint($row['attachment_id'] ?? 0);

        return $attachmentId > 0 && current_user_can('delete_post', $attachmentId);
    }

    protected function renderCheckbox(array $row, string $selection): string {
        $path = (string)($row['path'] ?? '');
        $name = $selection === 'attachment' ? 'attachment_ids[]' : 'relative_paths[]';
        $value = $selection === 'attachment' ? (string)absint($row['attachment_id'] ?? 0) : $path;

        return '<input type="checkbox" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '" data-size-bytes="' . esc_attr((string)(int)($row['size_bytes'] ?? 0)) . '" data-file-path="' . esc_attr($path) . '"'
            /* translators: %s: name of the item to select (website or file path). */
            . ' aria-label="' . esc_attr(sprintf(__('Select %s', 'rrze-multisite-manager'), $path)) . '">';
    }

    protected function renderCell(string $column, array $row, array $config): string {
        $attachmentId = absint($row['attachment_id'] ?? 0);
        $editUrl = (string)($row['media_edit_url'] ?? '');
        $folder = '';
        $actions = '';
        $value = '';

        switch ($column) {
            case 'id':
                $value = $attachmentId > 0 ? (string)$attachmentId : '';

                return '<td class="rrze-msm-col-numeric">' . ($value === '' ? '&mdash;' : ($editUrl !== '' ? '<a href="' . esc_url($editUrl) . '">' . esc_html($value) . '</a>' : esc_html($value))) . '</td>';
            case 'file':
                $actions = $this->renderRowActions($row, $config);

                return '<td class="rrze-msm-media-file-name">' . $this->renderFileName($row) . ($actions !== '' ? '<div class="row-actions">' . $actions . '</div>' : '') . '</td>';
            case 'folder':
                $folder = $this->getFolder($row);

                return '<td>' . esc_html($folder !== '' ? $folder : $this->getRootFolderLabel()) . '</td>';
            case 'type':
                return '<td>' . esc_html((string)($row['type_label'] ?? '')) . '</td>';
            case 'image-size':
                return '<td><code>' . esc_html((string)($row['image_size_slug'] ?? '')) . '</code></td>';
            case 'author':
                return '<td>' . esc_html($this->getAuthorLabel($row)) . '</td>';
            case 'size':
                return '<td class="rrze-msm-col-numeric">' . esc_html((string)($row['size_label'] ?? '')) . '</td>';
            case 'references':
                return '<td>' . esc_html($this->getReferencesLabel($row, $config)) . '</td>';
            default:
                return '<td>' . esc_html((string)($row['modified_label'] ?? '')) . '</td>';
        }
    }

    protected function getReferencesLabel(array $row, array $config): string {
        $path = (string)($row['path'] ?? '');

        if (!$config['references_checked']) {
            return __('Not checked yet', 'rrze-multisite-manager');
        }

        if (is_array($config['references'][$path] ?? null)) {
            return (string)($config['references'][$path]['content_usage_label'] ?? '');
        }

        return (string)($row['content_usage_label'] ?? '');
    }

    /** Row actions below the file name, in the order of the configuration. */
    protected function renderRowActions(array $row, array $config): string {
        $attachmentId = absint($row['attachment_id'] ?? 0);
        $fileUrl = (string)($row['file_url'] ?? '');
        $editUrl = (string)($row['media_edit_url'] ?? '');
        $actions = [];
        $action = '';
        $detailsUrl = '';

        foreach ((array)$config['actions'] as $action) {
            if ($action === 'details' && $attachmentId > 0 && $this->context !== null) {
                $detailsUrl = $this->context->getFileDetailsUrl($attachmentId, $this->context->getView());
                $actions[] = '<span class="view"><a href="' . esc_url($detailsUrl) . '">' . esc_html__('Details', 'rrze-multisite-manager') . '</a></span>';
            } elseif ($action === 'edit' && $editUrl !== '') {
                $actions[] = '<span class="edit"><a href="' . esc_url($editUrl) . '">' . esc_html__('Edit', 'rrze-multisite-manager') . '</a></span>';
            } elseif ($action === 'open' && $fileUrl !== '') {
                $actions[] = '<span class="view"><a href="' . esc_url($fileUrl) . '">' . esc_html__('Open file', 'rrze-multisite-manager') . '</a></span>';
            } elseif ($action === 'google' && $fileUrl !== '') {
                $actions[] = '<span class="google"><a href="' . esc_url(Config::GOOGLE_SEARCH_URL . '?q=' . rawurlencode('"' . $fileUrl . '"')) . '">' . esc_html__('Search on Google', 'rrze-multisite-manager') . '</a></span>';
            } elseif ($action === 'delete' && $this->canDeleteRow($row, $config['selection'])) {
                $actions[] = $this->renderDeleteAction($row, $config['selection']);
            }
        }

        return implode(' | ', array_filter($actions));
    }

    protected function renderDeleteAction(array $row, string $selection): string {
        $path = (string)($row['path'] ?? '');
        $siteId = $this->getSiteId();
        $common = ' data-site-id="' . esc_attr((string)$siteId) . '" data-file-path="' . esc_attr($path) . '" data-size-bytes="' . esc_attr((string)(int)($row['size_bytes'] ?? 0)) . '"';

        if ($selection === 'attachment') {
            return '<span class="delete"><a href="#" class="submitdelete rrze-msm-open-unused-attachment-delete-modal"' . $common
                . ' data-attachment-id="' . esc_attr((string)absint($row['attachment_id'] ?? 0)) . '" data-delete-nonce="' . esc_attr($this->getBulkNonce()) . '">'
                . esc_html__('Delete', 'rrze-multisite-manager') . '</a></span>';
        }

        if ($selection === 'file') {
            return '<span class="delete"><a href="#" class="submitdelete rrze-msm-open-orphan-file-delete-modal"' . $common
                . ' data-delete-nonce="' . esc_attr(wp_create_nonce('rrze_multisite_manager_delete_orphan_file_' . $siteId . '_' . $path)) . '">'
                . esc_html__('Delete', 'rrze-multisite-manager') . '</a></span>';
        }

        return '';
    }

    protected function renderBulkActions(array $config, string $position): string {
        $selectId = 'rrze-msm-' . $config['id'] . '-bulk-action-' . $position;

        return '<div class="alignleft actions bulkactions">'
            . '<label class="screen-reader-text" for="' . esc_attr($selectId) . '">' . esc_html__('Select bulk action', 'rrze-multisite-manager') . '</label>'
            . '<select id="' . esc_attr($selectId) . '">'
            . '<option value="-1">' . esc_html__('Bulk actions', 'rrze-multisite-manager') . '</option>'
            . '<option value="delete">' . esc_html__('Delete', 'rrze-multisite-manager') . '</option>'
            . '</select> '
            . '<button type="button" class="button action rrze-msm-open-orphan-file-bulk-delete-modal" data-site-id="' . esc_attr((string)$this->getSiteId()) . '"'
            . ' data-selection-name="' . esc_attr($config['selection'] === 'attachment' ? 'attachment_ids[]' : 'relative_paths[]') . '"'
            . ' data-category="' . esc_attr((string)$config['category']) . '"'
            . ' data-bulk-action-selector="#' . esc_attr($selectId) . '" data-delete-nonce="' . esc_attr($this->getBulkNonce()) . '">'
            . esc_html__('Apply', 'rrze-multisite-manager') . '</button>'
            . '</div>';
    }

    /**
     * "Select all matches": shown by the JavaScript once all rows of the
     * current page are selected and further rows of the category (and
     * filter) lie on other pages. Locked while the analysis is outdated.
     */
    protected function renderSelectMatches(): string {
        $stale = (string)$this->get('storage_analysis_stale', '');

        return '<p class="rrze-msm-select-matches" hidden data-stale="' . esc_attr($stale !== '' ? '1' : '0') . '"'
            /* translators: 1: number of matching entries, 2: their total size (both inserted by JavaScript). */
            . ' data-label-select="' . esc_attr__('Select all %1$s matches of this category (%2$s)', 'rrze-multisite-manager') . '"'
            /* translators: %s: number of matching entries (inserted by JavaScript). */
            . ' data-label-selected="' . esc_attr__('All %s matches of this category are selected.', 'rrze-multisite-manager') . '"'
            . ' data-label-stale="' . esc_attr($stale === 'content'
                ? __('Content of this website has changed since the analysis. Selecting all matches at once is possible again after the next analysis; single rows can still be selected.', 'rrze-multisite-manager')
                : __('The analysis is outdated. Selecting all matches at once is possible again after the next analysis; single rows can still be selected.', 'rrze-multisite-manager')) . '">'
            . '<span class="rrze-msm-select-matches-text" aria-live="polite" tabindex="-1"></span> '
            . '<button type="button" class="button-link rrze-msm-select-all-matches" hidden></button>'
            . '</p>';
    }

    protected function renderPerPage(string $id): string {
        $selectId = 'rrze-msm-' . $id . '-per-page';
        $html = '<div class="alignleft actions">'
            . '<label for="' . esc_attr($selectId) . '">' . esc_html__('Show:', 'rrze-multisite-manager') . '</label> '
            . '<select class="rrze-msm-site-table-per-page" id="' . esc_attr($selectId) . '">'
            . '<option value="20" selected>' . esc_html__('Standard (20)', 'rrze-multisite-manager') . '</option>';
        $value = 0;

        foreach ([10, 30, 50, 100] as $value) {
            $html .= '<option value="' . esc_attr((string)$value) . '">' . esc_html((string)$value) . '</option>';
        }

        return $html . '</select></div>';
    }

    protected function getBulkNonce(): string {
        return wp_create_nonce(BulkDeleteHandler::getNonceAction($this->getSiteId()));
    }

    protected function getSiteId(): int {
        return $this->context !== null ? $this->context->getSiteId() : 0;
    }

    protected function get(string $key, mixed $fallback = null): mixed {
        return $this->context !== null ? $this->context->get($key, $fallback) : $fallback;
    }
}
