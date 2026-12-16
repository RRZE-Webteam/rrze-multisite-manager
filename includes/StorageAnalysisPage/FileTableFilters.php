<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

defined('ABSPATH') || exit;

/**
 * Folder and upload author filter above a file table, applied with one
 * "Filter" button as in WordPress list tables. Rows carry data-folder and
 * data-author; the JavaScript hides the other rows and unchecks them, so
 * bulk actions only affect the filtered rows. A filter is only offered when
 * it has more than one value.
 */
class FileTableFilters {
    protected FileTable $table;

    public function __construct(FileTable $table) {
        $this->table = $table;
    }

    /** @param array<int, mixed> $rows */
    public function render(array $rows, string $tableId): string {
        $folders = [];
        $authors = [];
        $row = [];
        $folder = '';
        $author = '';
        $html = '';

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $folder = $this->table->getFolder($row);
            $author = $this->table->getAuthorLabel($row);
            $folders[$folder] = $this->addRow($folders[$folder] ?? null, $row);
            $authors[$author] = $this->addRow($authors[$author] ?? null, $row);
        }

        krsort($folders, SORT_NATURAL);
        ksort($authors, SORT_NATURAL | SORT_FLAG_CASE);

        if (count($folders) > 1) {
            $html .= $this->renderSelect(
                'rrze-msm-' . $tableId . '-folder-filter',
                'rrze-msm-site-table-folder-filter',
                __('Filter by folder', 'rrze-multisite-manager'),
                __('All folders', 'rrze-multisite-manager'),
                $folders,
                true
            );
        }

        if (count($authors) > 1) {
            $html .= $this->renderSelect(
                'rrze-msm-' . $tableId . '-author-filter',
                'rrze-msm-site-table-author-filter',
                __('Filter by upload author', 'rrze-multisite-manager'),
                __('All upload authors', 'rrze-multisite-manager'),
                $authors,
                false
            );
        }

        if ($html === '') {
            return '';
        }

        return '<div class="alignleft actions">' . $html
            . '<button type="button" class="button rrze-msm-site-table-folder-filter-apply">' . esc_html__('Filter', 'rrze-multisite-manager') . '</button>'
            . '</div>';
    }

    /** @param array{count: int, bytes: int}|null $stats */
    protected function addRow(?array $stats, array $row): array {
        $stats = $stats ?? ['count' => 0, 'bytes' => 0];
        $stats['count']++;
        $stats['bytes'] += max(0, (int)($row['size_bytes'] ?? 0));

        return $stats;
    }

    /** @param array<string, array{count: int, bytes: int}> $values */
    protected function renderSelect(string $id, string $cssClass, string $label, string $allLabel, array $values, bool $isFolder): string {
        $html = '<label class="screen-reader-text" for="' . esc_attr($id) . '">' . esc_html($label) . '</label>'
            . '<select class="' . esc_attr($cssClass) . '" id="' . esc_attr($id) . '">'
            . '<option value="__all">' . esc_html($allLabel) . '</option>';
        $value = '';
        $stats = [];
        $name = '';
        $format = '';

        foreach ($values as $value => $stats) {
            $value = (string)$value;
            $name = $isFolder && $value === '' ? $this->table->getRootFolderLabel() : $value;
            /* translators: 1: folder or upload author, 2: number of files, 3: total size. */
            $format = _n('%1$s (%2$s file, %3$s)', '%1$s (%2$s files, %3$s)', (int)$stats['count'], 'rrze-multisite-manager');
            $html .= '<option value="' . esc_attr($value) . '">' . esc_html(sprintf($format, $name, number_format_i18n((int)$stats['count']), size_format((int)$stats['bytes']))) . '</option>';
        }

        return $html . '</select> ';
    }
}
