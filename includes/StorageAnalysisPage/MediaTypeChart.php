<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Support\MediaCategory;
use RRZE\MultisiteManager\Support\WidgetMarkup;

defined('ABSPATH') || exit;

/**
 * Widget "Media library by type" of the overview: storage per media type,
 * largest first. After the reference check each bar is split into the part
 * without detected use ("Use unclear") and, for images, the image sizes no
 * longer used ("No use found"); the rest is shown as in use.
 * Analyses from before 1.4.15-31 have no split per media type; it is
 * derived from their stored list when that list is complete, otherwise
 * they keep the plain ranked bars.
 */
class MediaTypeChart {
    protected PageContext $context;

    public function __construct(PageContext $context) {
        $this->context = $context;
    }

    public function render(): string {
        $rows = $this->getRows();
        $label = __('Media library by type', 'rrze-multisite-manager');

        if (empty($rows)) {
            return WidgetMarkup::notice(__('No media library entries with a file size were found.', 'rrze-multisite-manager'));
        }

        return $this->hasFlaggedParts($rows)
            ? WidgetMarkup::segmentedBars($this->addParts($rows), $this->getLegend($rows), $label)
            : WidgetMarkup::rankedBars($rows, $label);
    }

    /** @return array<int, array<string, mixed>> Rows with key, label, value, value_label, unclear and unused bytes. */
    protected function getRows(): array {
        $analysis = $this->context->getAnalysis();
        $types = (array)($analysis['attachment_stats']['media_types'] ?? []);
        $unusedByType = $this->getUnusedAttachmentBytesByType();
        $variantBytes = $this->getVariantBytes();
        $rows = [];
        $key = '';
        $label = '';
        $count = 0;
        $bytes = 0;
        $unused = 0;
        $format = '';

        foreach ($this->getLabels() as $key => $label) {
            $bytes = (int)($types[$key]['bytes'] ?? 0);

            if ($bytes <= 0) {
                continue;
            }

            $count = (int)($types[$key]['count'] ?? 0);
            // Both counts can overlap (variants of unused images); never exceed the bar.
            $unused = $key === 'images' ? min($variantBytes, $bytes) : 0;
            /* translators: 1: media type, 2: number of media library entries. */
            $format = _n('%1$s (%2$s entry)', '%1$s (%2$s entries)', $count, 'rrze-multisite-manager');
            $rows[] = [
                'key' => $key,
                'name' => $label,
                'label' => sprintf($format, $label, number_format_i18n($count)),
                'value' => $bytes,
                'value_label' => size_format($bytes),
                'unused' => $unused,
                'unclear' => min((int)($unusedByType[$key] ?? 0), $bytes - $unused),
            ];
        }

        usort($rows, [self::class, 'compareByValue']);

        return $rows;
    }

    /** @return array<string, string> */
    protected function getLabels(): array {
        return [
            'images' => __('Images', 'rrze-multisite-manager'),
            'video' => __('Video files', 'rrze-multisite-manager'),
            'audio' => __('Audio files', 'rrze-multisite-manager'),
            'documents' => __('Documents', 'rrze-multisite-manager'),
            'spreadsheets' => __('Spreadsheets', 'rrze-multisite-manager'),
        ];
    }

    /** @return array<string, int>|null Bytes per media type, null when the analysis has no split. */
    protected function getUnusedAttachmentBytesByType(): ?array {
        $analysis = $this->context->getAnalysis();
        $types = $analysis['unused_attachment_media_types'] ?? $this->getTypesFromCompleteList($analysis);
        $result = [];
        $key = '';
        $type = [];

        if (!is_array($types) || !isset($this->context->getCategoryTotals()['media-unused'])) {
            return null;
        }

        foreach ($types as $key => $type) {
            $result[(string)$key] = max(0, (int)($type['bytes'] ?? 0));
        }

        return $result;
    }

    /**
     * Split for analyses without unused_attachment_media_types: only when the
     * stored list holds every counted file (it keeps at most 250 entries).
     *
     * @return array<string, array{bytes: int}>|null
     */
    protected function getTypesFromCompleteList(array $analysis): ?array {
        $files = (array)($analysis['unused_attachment_files'] ?? []);
        $types = [];
        $file = [];
        $category = '';

        if (count($files) < (int)($analysis['unused_attachment_file_count'] ?? 0)) {
            return null;
        }

        foreach ($files as $file) {
            $category = MediaCategory::fromMimeType((string)($file['mime_type'] ?? ''));
            $types[$category]['bytes'] = (int)($types[$category]['bytes'] ?? 0) + max(0, (int)($file['size_bytes'] ?? 0));
        }

        return $types;
    }

    protected function getVariantBytes(): int {
        $totals = $this->context->getCategoryTotals();

        return isset($totals['variants']) && $this->getUnusedAttachmentBytesByType() !== null
            ? max(0, (int)$totals['variants']['bytes'])
            : 0;
    }

    protected function hasFlaggedParts(array $rows): bool {
        $row = [];

        foreach ($rows as $row) {
            if ($row['unused'] > 0 || $row['unclear'] > 0) {
                return true;
            }
        }

        return false;
    }

    protected function addParts(array $rows): array {
        $colors = Config::STORAGE_MEDIA_TYPE_SEGMENT_COLORS;
        $max = (int)$rows[0]['value'];
        $index = 0;
        $row = [];
        $rest = 0;
        $parts = [];
        $details = [];
        $segment = '';
        $bytes = 0;

        foreach ($rows as $index => $row) {
            $rest = $row['value'] - $row['unused'] - $row['unclear'];
            $parts = [];
            $details = [];

            foreach (['rest' => $rest, 'unclear' => $row['unclear'], 'unused' => $row['unused']] as $segment => $bytes) {
                if ($bytes <= 0) {
                    continue;
                }

                /* translators: 1: segment name, 2: storage size. */
                $details[] = sprintf(__('%1$s: %2$s', 'rrze-multisite-manager'), $this->getSegmentLabel($segment), size_format($bytes));
                $parts[] = [
                    'value' => $bytes,
                    'color' => $colors[$segment]['light'],
                    'color_dark' => $colors[$segment]['dark'],
                    'title' => end($details),
                ];
            }

            $rows[$index]['parts'] = $parts;
            $rows[$index]['share'] = $max > 0 ? round($row['value'] / $max, 4) : 0.0;
            /* translators: 1: media type, 2: total storage size, 3: list of segments with sizes. */
            $rows[$index]['aria_label'] = sprintf(__('%1$s, %2$s: %3$s', 'rrze-multisite-manager'), $row['name'], $row['value_label'], implode('; ', $details));
        }

        return $rows;
    }

    protected function getSegmentLabel(string $segment): string {
        $labels = [
            'rest' => _x('In use', 'segment of the media library by type chart', 'rrze-multisite-manager'),
            'unclear' => __('Media library files without detected use', 'rrze-multisite-manager'),
            'unused' => __('Image sizes no longer used', 'rrze-multisite-manager'),
        ];

        return $labels[$segment] ?? '';
    }

    /**
     * Only segments that occur in at least one bar.
     *
     * @return array<int, array{label: string, color: string, color_dark: string}>
     */
    protected function getLegend(array $rows): array {
        $legend = [];
        $segment = '';
        $color = [];

        foreach (Config::STORAGE_MEDIA_TYPE_SEGMENT_COLORS as $segment => $color) {
            if ($segment !== 'rest' && array_sum(array_column($rows, $segment)) <= 0) {
                continue;
            }

            $legend[] = ['label' => $this->getSegmentLabel($segment), 'color' => $color['light'], 'color_dark' => $color['dark']];
        }

        return $legend;
    }

    protected static function compareByValue(array $left, array $right): int {
        return (int)$right['value'] <=> (int)$left['value'];
    }
}
