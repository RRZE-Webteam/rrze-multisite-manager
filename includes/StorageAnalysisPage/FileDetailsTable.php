<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

defined('ABSPATH') || exit;

/**
 * Data table of the file details: attachment, metadata, file and, for
 * super admins, the internal classification of the storage analysis
 * (normalized path, candidate lists, caches, reference counts).
 */
class FileDetailsTable {
    protected array $details;
    protected bool $isSuperAdmin;

    public function __construct(array $details, bool $isSuperAdmin) {
        $this->details = $details;
        $this->isSuperAdmin = $isSuperAdmin;
    }

    public function render(string $editUrl): string {
        $details = $this->details;
        $fields = is_array($details['metadata_fields'] ?? null) ? $details['metadata_fields'] : [];
        $html = $this->row(
            __('Attachment ID', 'rrze-multisite-manager'),
            esc_html((string)absint($details['attachment_id'] ?? 0))
                . ($editUrl !== '' ? ' <a class="button button-secondary button-small" href="' . esc_url($editUrl) . '">' . esc_html__('Edit', 'rrze-multisite-manager') . '</a>' : '')
        )
            . $this->textRow(__('Uploaded by', 'rrze-multisite-manager'), (string)($details['upload_author']['label'] ?? __('No upload author', 'rrze-multisite-manager')))
            . $this->row(__('Media type', 'rrze-multisite-manager'), '<code>' . esc_html((string)($details['mime_type'] ?? '')) . '</code>')
            . $this->yesNoRow(__('Attachment exists', 'rrze-multisite-manager'), 'exists')
            . $this->textRow(__('Title', 'rrze-multisite-manager'), (string)($details['title'] ?? ''));

        if (!empty($details['is_image'])) {
            $html .= $this->fieldRow(__('Alternative text', 'rrze-multisite-manager'), $fields, 'alternative_text')
                . $this->fieldRow(__('Caption', 'rrze-multisite-manager'), $fields, 'caption')
                . $this->fieldRow(__('Description', 'rrze-multisite-manager'), $fields, 'description');
        } else {
            $html .= $this->fieldRow(__('Short description', 'rrze-multisite-manager'), $fields, 'short_description')
                . $this->fieldRow(__('Description', 'rrze-multisite-manager'), $fields, 'description')
                . $this->listRows((array)($details['document_metadata'] ?? []));
        }

        $html .= $this->listRows((array)($details['image_metadata'] ?? []))
            . $this->row(__('Attached file', 'rrze-multisite-manager'), '<code>' . esc_html((string)($details['attached_file'] ?? '')) . '</code>');

        if ($this->isSuperAdmin) {
            $html .= $this->row(__('Normalized path', 'rrze-multisite-manager'), '<code>' . esc_html((string)($details['normalized_path'] ?? '')) . '</code>');
        }

        $html .= $this->row(__('File URL', 'rrze-multisite-manager'), $this->renderFileUrl())
            . $this->yesNoRow(__('File exists in uploads', 'rrze-multisite-manager'), 'file_exists')
            . $this->yesNoRow(__('Attachment metadata available', 'rrze-multisite-manager'), 'has_attachment_metadata')
            . $this->row(__('Image size variants in metadata', 'rrze-multisite-manager'), esc_html((string)(int)($details['metadata_size_variants'] ?? 0)), true);

        if ($this->isSuperAdmin) {
            $html .= $this->renderDiagnosisRows();
        }

        return '<table class="striped rrze-msm-datatable"><caption class="screen-reader-text">' . esc_html__('File details', 'rrze-multisite-manager') . '</caption><tbody>' . $html . '</tbody></table>';
    }

    /** Internal classification of the analysis: only for super admins (diagnosis). */
    protected function renderDiagnosisRows(): string {
        return $this->yesNoRow(__('In attachment candidate list', 'rrze-multisite-manager'), 'in_attachment_candidates')
            . $this->yesNoRow(__('In attachment index', 'rrze-multisite-manager'), 'in_attachment_index')
            . $this->yesNoRow(__('In cached used attachments', 'rrze-multisite-manager'), 'in_cached_used_attachments')
            . $this->yesNoRow(__('In cached unused attachments', 'rrze-multisite-manager'), 'in_cached_unused_attachments')
            . $this->textRow(__('Cached orphan analysis state', 'rrze-multisite-manager'), (string)($this->details['cached_orphan_analysis_state'] ?? ''))
            . $this->textRow(__('Cached generated at', 'rrze-multisite-manager'), (string)($this->details['cached_generated_at'] ?? ''))
            . $this->row(__('Matches without code', 'rrze-multisite-manager'), esc_html((string)count((array)($this->details['matches_without_code'] ?? []))), true)
            . $this->row(__('Matches with code', 'rrze-multisite-manager'), esc_html((string)count((array)($this->details['matches_with_code'] ?? []))), true);
    }

    protected function renderFileUrl(): string {
        $url = (string)($this->details['file_url'] ?? '');

        return $url === '' ? '' : '<a href="' . esc_url($url) . '">' . esc_html($url) . '</a>';
    }

    /** @param string $value Escaped HTML. */
    protected function row(string $label, string $value, bool $isNumeric = false): string {
        return '<tr><th scope="row">' . esc_html($label) . '</th><td' . ($isNumeric ? ' class="rrze-msm-col-numeric"' : '') . '>' . $value . '</td></tr>';
    }

    protected function textRow(string $label, string $value): string {
        return $this->row($label, esc_html($value));
    }

    protected function yesNoRow(string $label, string $key): string {
        return $this->textRow($label, !empty($this->details[$key]) ? __('Yes', 'rrze-multisite-manager') : __('No', 'rrze-multisite-manager'));
    }

    protected function fieldRow(string $label, array $fields, string $key): string {
        $value = trim((string)($fields[$key] ?? ''));

        return $this->textRow($label, $value !== '' ? $value : __('Not set', 'rrze-multisite-manager'));
    }

    /** @param array<string, mixed> $rows Label => value pairs prepared by the analysis. */
    protected function listRows(array $rows): string {
        $html = '';
        $label = '';
        $value = '';

        foreach ($rows as $label => $value) {
            $html .= $this->textRow((string)$label, (string)$value);
        }

        return $html;
    }
}
