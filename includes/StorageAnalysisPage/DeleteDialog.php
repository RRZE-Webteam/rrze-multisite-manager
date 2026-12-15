<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * Confirmation dialog for deleting files and media library entries. The
 * JavaScript picks the wording from the data attributes: kind of entry and
 * whether media library entries go to the trash (MEDIA_TRASH, same check
 * as the delete path). It states number, total size and the limits of the
 * check; focus stays in the dialog, Escape closes it.
 *
 * Bulk deletions run in AJAX steps (BulkDeleteHandler) inside the same
 * dialog: progress bar, live status, cancel after the current step, and at
 * the end deleted / skipped (with reason) / failed.
 */
class DeleteDialog {
    protected PageContext $context;

    public function __construct(PageContext $context) {
        $this->context = $context;
    }

    public function render(): string {
        $attributes = [
            'data-title-file' => __('Permanently delete files', 'rrze-multisite-manager'),
            'data-title-attachment' => __('Permanently delete media library entries', 'rrze-multisite-manager'),
            'data-title-attachment-trash' => __('Move media library entries to the trash', 'rrze-multisite-manager'),
            'data-message-file' => __('These files have no media library entry and are removed directly from the uploads folder. This cannot be undone; they can only be restored from a backup.', 'rrze-multisite-manager'),
            'data-message-attachment' => __('The media library entries and their files are deleted permanently. This cannot be undone; they can only be restored from a backup.', 'rrze-multisite-manager'),
            'data-message-attachment-trash' => __('The media library entries are moved to the trash of the media library and can be restored there.', 'rrze-multisite-manager'),
            'data-confirm-permanent' => __('I understand that the selection will be deleted permanently.', 'rrze-multisite-manager'),
            'data-confirm-trash' => __('I understand that the selection will be moved to the trash.', 'rrze-multisite-manager'),
            'data-submit-permanent' => __('Delete permanently', 'rrze-multisite-manager'),
            'data-submit-trash' => __('Move to trash', 'rrze-multisite-manager'),
            'data-count-one' => __('1 entry', 'rrze-multisite-manager'),
            /* translators: %s: number of selected entries (inserted by JavaScript). */
            'data-count-many' => __('%s entries', 'rrze-multisite-manager'),
            /* translators: 1: number of entries, 2: total size (both inserted by JavaScript). */
            'data-summary' => __('Selected: %1$s, together %2$s', 'rrze-multisite-manager'),
            /* translators: %s: name of the cleanup category (inserted by JavaScript). */
            'data-category' => __('Category: %s', 'rrze-multisite-manager'),
            'data-ajax-url' => admin_url('admin-ajax.php'),
            'data-bulk-action' => BulkDeleteHandler::ACTION,
            'data-step-size' => (string)Config::STORAGE_BULK_DELETE_STEP_SIZE,
            /* translators: 1: processed entries, 2: all selected entries (inserted by JavaScript). */
            'data-progress' => __('%1$s of %2$s entries processed', 'rrze-multisite-manager'),
            /* translators: 1: deleted, 2: skipped, 3: failed entries (inserted by JavaScript). */
            'data-result' => __('Done: %1$s deleted, %2$s skipped, %3$s failed.', 'rrze-multisite-manager'),
            /* translators: 1: processed entries, 2: all selected entries, 3: deleted, 4: skipped, 5: failed (inserted by JavaScript). */
            'data-cancelled' => __('Cancelled after %1$s of %2$s entries: %3$s deleted, %4$s skipped, %5$s failed.', 'rrze-multisite-manager'),
            'data-skipped-heading' => __('Not deleted', 'rrze-multisite-manager'),
            'data-step-failed' => __('The request failed; the entries of this step were not processed.', 'rrze-multisite-manager'),
        ];
        $html = '<div class="rrze-msm-modal" id="rrze-msm-orphan-file-delete-modal" data-media-trash="' . (!empty($this->context->get('media_trash_enabled')) ? '1' : '0') . '"';
        $name = '';
        $value = '';

        foreach ($attributes as $name => $value) {
            $html .= ' ' . $name . '="' . esc_attr($value) . '"';
        }

        return $html . ' hidden>'
            . '<div class="rrze-msm-modal-backdrop rrze-msm-close-orphan-file-delete-modal"></div>'
            . '<div class="rrze-msm-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="rrze-msm-orphan-file-delete-title" aria-describedby="rrze-msm-orphan-file-delete-message rrze-msm-orphan-file-delete-summary rrze-msm-orphan-file-delete-limits">'
            . '<h3 id="rrze-msm-orphan-file-delete-title">' . esc_html__('Permanently delete files', 'rrze-multisite-manager') . '</h3>'
            . '<p class="rrze-msm-modal-text" id="rrze-msm-orphan-file-delete-message"></p>'
            . '<p class="rrze-msm-modal-summary" id="rrze-msm-orphan-file-delete-summary"></p>'
            . '<p class="rrze-msm-modal-target"><span id="rrze-msm-orphan-file-delete-target"></span></p>'
            . '<p class="rrze-msm-modal-category" id="rrze-msm-orphan-file-delete-category" hidden></p>'
            . '<p class="rrze-msm-modal-limits" id="rrze-msm-orphan-file-delete-limits">' . esc_html__('The analysis checked content, blocks, templates, widgets and selected additional fields of this website. Uses in theme options, in most other additional fields, on other websites or in external documents are not detected. If in doubt, look at the file first.', 'rrze-multisite-manager') . '</p>'
            . '<form method="post" action="' . esc_url((string)$this->context->get('orphan_file_delete_action', '')) . '">'
            . '<input type="hidden" name="action" value="rrze_multisite_manager_delete_orphan_file">'
            . '<input type="hidden" name="site_id" id="rrze-msm-orphan-file-delete-site-id" value="">'
            . '<input type="hidden" name="relative_path" id="rrze-msm-orphan-file-delete-path" value="">'
            . '<input type="hidden" name="_wpnonce" id="rrze-msm-orphan-file-delete-nonce" value="">'
            . '<div id="rrze-msm-orphan-file-delete-paths"></div>'
            . '<label class="rrze-msm-modal-checkbox"><input type="checkbox" id="rrze-msm-orphan-file-delete-confirm"> '
            . '<span id="rrze-msm-orphan-file-delete-confirm-label">' . esc_html__('I understand that the selection will be deleted permanently.', 'rrze-multisite-manager') . '</span></label>'
            . '<div class="rrze-msm-modal-actions">'
            . '<button type="button" class="button button-secondary rrze-msm-close-orphan-file-delete-modal">' . esc_html__('Cancel', 'rrze-multisite-manager') . '</button>'
            . '<button type="submit" class="button button-primary" id="rrze-msm-orphan-file-delete-submit">' . esc_html__('Delete permanently', 'rrze-multisite-manager') . '</button>'
            . '</div></form>'
            . $this->renderProgress()
            . '</div></div>';
    }

    protected function renderProgress(): string {
        return '<div class="rrze-msm-bulk-delete-progress" id="rrze-msm-bulk-delete-progress" hidden>'
            . '<div class="rrze-msm-progress" id="rrze-msm-bulk-delete-progressbar" role="progressbar" aria-valuemin="0" aria-valuemax="0" aria-valuenow="0" aria-labelledby="rrze-msm-bulk-delete-status">'
            . '<span class="rrze-msm-progress-bar"></span></div>'
            . '<p class="rrze-msm-bulk-delete-status" id="rrze-msm-bulk-delete-status" aria-live="polite"></p>'
            . '<div class="rrze-msm-bulk-delete-skipped" id="rrze-msm-bulk-delete-skipped" hidden></div>'
            . '<div class="rrze-msm-modal-actions">'
            . '<button type="button" class="button button-secondary" id="rrze-msm-bulk-delete-cancel">' . esc_html__('Cancel after this step', 'rrze-multisite-manager') . '</button>'
            . '<button type="button" class="button button-primary" id="rrze-msm-bulk-delete-done" hidden>' . esc_html__('Close and reload page', 'rrze-multisite-manager') . '</button>'
            . '</div></div>';
    }
}
