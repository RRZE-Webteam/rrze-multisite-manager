<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

/**
 * Pie chart of the storage space used per website (upload directory): the
 * storage analysis value if available, otherwise the value WordPress counts
 * (see Metrics\SiteSpaceUsageService). The values are recorded by the
 * dashboard metric run; this class shapes them for the chart.
 */
class NetworkStorageUsageWidget extends Widgets {
    protected const OTHER_SHARE_THRESHOLD = 0.05;
    /**
     * Distinct colours for the individually shown websites, in order of size.
     * Eight-slot categorical palette, checked for colour-vision deficiencies
     * (adjacent CVD separation and normal-vision distance pass). Some slots
     * have less than 3:1 contrast to the surface; the legend and the percentage
     * labels on the slices carry the values, so identity never relies on
     * colour alone. At most this many websites are shown individually; all
     * others are combined, a colour is never reused.
     */
    protected const SITE_COLORS = ['#2a78d6', '#eb6834', '#1baf7a', '#eda100', '#e87ba4', '#008300', '#6250d6', '#e34948'];
    /** "Other websites": dark neutral grey, clearly apart from the free storage. */
    protected const OTHER_COLOR = '#667085';
    /** Free storage: light grey, as in the WordPress storage display. */
    protected const FREE_COLOR = '#d0d5dd';

    public function getId(): string {
        return 'network_storage_usage';
    }

    public function getTitle(): string {
        return __('Network storage usage', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Summed storage usage of the upload directories of all websites: storage analysis value where available, otherwise the value counted by WordPress.', 'rrze-multisite-manager');
    }

    public function getLayoutClass(): string {
        return 'rrze-msm-widget-size-fluid-chart';
    }

    protected function getTemplateName(): string {
        return 'network-storage-usage-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $storageUsage = is_array($dashboardData['network_storage_usage'] ?? null)
            ? $dashboardData['network_storage_usage']
            : [];
        $items = is_array($storageUsage['items'] ?? null) ? $storageUsage['items'] : [];

        return [
            'items' => $this->groupSmallStorageUsageItems($this->buildStorageUsageItems($storageUsage, $items)),
            'summary_label' => $this->getSummaryLabel($storageUsage),
            'mode_note' => $this->getModeNote($storageUsage),
            'center_title' => $this->hasCapacityMode($storageUsage)
                ? __('Maximum', 'rrze-multisite-manager')
                : __('Used', 'rrze-multisite-manager'),
            'center_value' => $this->hasCapacityMode($storageUsage)
                ? (string)($storageUsage['total_max_label'] ?? '')
                : (string)($storageUsage['total_used_label'] ?? ''),
            'empty_message' => __('No storage usage data available.', 'rrze-multisite-manager'),
        ];
    }

    /**
     * Builds the chart rows: websites ordered by size, plus the free capacity
     * if every website has a known value and a quota. Colours are assigned
     * after grouping in groupSmallStorageUsageItems().
     *
     * @param array<string, mixed> $storageUsage
     * @param array<int, mixed> $items
     * @return array<int, array<string, mixed>>
     */
    protected function buildStorageUsageItems(array $storageUsage, array $items): array {
        $siteItems = [];
        $item = [];
        $index = 0;
        $totalUsedBytes = max(0, (int)($storageUsage['total_used_bytes'] ?? 0));
        $totalMaxBytes = max(0, (int)($storageUsage['total_max_bytes'] ?? 0));
        $freeBytes = 0;

        foreach ($items as $item) {
            // Cached payloads of older versions already contain the free
            // storage row and colours; rebuild them from the website rows.
            if (!is_array($item) || (int)($item['site_id'] ?? 0) <= 0 || (int)($item['value'] ?? 0) <= 0) {
                continue;
            }

            $siteItems[] = [
                'label' => (string)($item['label'] ?? ''),
                'value' => (int)$item['value'],
                'value_label' => size_format((int)$item['value']),
                'site_id' => (int)$item['site_id'],
            ];
        }

        usort($siteItems, [self::class, 'compareStorageUsageItems']);

        if ($this->hasCapacityMode($storageUsage) && $totalMaxBytes > 0) {
            $freeBytes = max(0, $totalMaxBytes - $totalUsedBytes);

            if ($freeBytes > 0) {
                $siteItems[] = [
                    'label' => __('Free storage', 'rrze-multisite-manager'),
                    'value' => $freeBytes,
                    'value_label' => size_format($freeBytes),
                    'color' => self::FREE_COLOR,
                    'is_free_storage' => true,
                ];
            }
        }

        return $siteItems;
    }

    /** @param array<string, mixed> $left @param array<string, mixed> $right */
    protected static function compareStorageUsageItems(array $left, array $right): int {
        $leftValue = (int)($left['value'] ?? 0);
        $rightValue = (int)($right['value'] ?? 0);

        if ($leftValue === $rightValue) {
            return strcmp((string)($left['label'] ?? ''), (string)($right['label'] ?? ''));
        }

        return $rightValue <=> $leftValue;
    }

    /**
     * The free capacity can only be shown if every website has a known value
     * and a storage quota.
     *
     * @param array<string, mixed> $storageUsage
     */
    protected function hasCapacityMode(array $storageUsage): bool {
        return empty($storageUsage['has_unlimited_site']) && empty($storageUsage['unknown_site_count']);
    }

    /**
     * Shows each website with a share above 5 % individually, at most as many
     * as there are distinct colours, and combines all others into one row.
     * Every row gets its own colour; "other websites" and the free storage use
     * neutral greys. Order: all used storage from large to small (the combined
     * row takes its place by size, too), then the free storage.
     *
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    protected function groupSmallStorageUsageItems(array $items): array {
        $item = [];
        $totalBytes = 0;
        $otherBytes = 0;
        $otherCount = 0;
        $value = 0;
        $share = 0.0;
        $siteRows = [];
        $freeRow = [];
        $rows = [];

        foreach ($items as $item) {
            if (is_array($item)) {
                $totalBytes += max(0, (int)($item['value'] ?? 0));
            }
        }

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            if (!empty($item['is_free_storage'])) {
                $freeRow = $item;
                continue;
            }

            $value = max(0, (int)($item['value'] ?? 0));
            $share = $totalBytes > 0 ? $value / $totalBytes : 0.0;

            if ($share > self::OTHER_SHARE_THRESHOLD && count($siteRows) < count(self::SITE_COLORS)) {
                $item['color'] = self::SITE_COLORS[count($siteRows)];
                $siteRows[] = $item;
                continue;
            }

            $otherBytes += $value;
            $otherCount++;
        }

        $rows = $siteRows;

        if ($otherBytes > 0) {
            $rows[] = [
                'label' => sprintf(
                    /* translators: %s: number of websites combined in this row. */
                    _n('Other websites (%s)', 'Other websites (%s)', $otherCount, 'rrze-multisite-manager'),
                    number_format_i18n($otherCount)
                ),
                'value' => $otherBytes,
                'value_label' => size_format($otherBytes),
                'color' => self::OTHER_COLOR,
            ];
        }

        // Site colours were assigned by site rank above; sorting afterwards
        // only moves the combined row to its place by size.
        usort($rows, [self::class, 'compareStorageUsageItems']);

        if (!empty($freeRow)) {
            $rows[] = $freeRow;
        }

        return $rows;
    }

    protected function getSummaryLabel(array $storageUsage): string {
        $usedLabel = (string)($storageUsage['total_used_label'] ?? '');
        $maxLabel = (string)($storageUsage['total_max_label'] ?? '');
        $percent = isset($storageUsage['percent']) && is_int($storageUsage['percent'])
            ? (int)$storageUsage['percent']
            : null;

        if (!$this->hasCapacityMode($storageUsage)) {
            return sprintf(
                /* translators: %s: total used storage label. */
                __('Total used storage space: %s', 'rrze-multisite-manager'),
                $usedLabel !== '' ? $usedLabel : __('Unknown', 'rrze-multisite-manager')
            );
        }

        if ($usedLabel !== '' && $maxLabel !== '' && $percent !== null) {
            return sprintf(
                /* translators: 1: used storage label, 2: maximum storage label, 3: used percentage. */
                __('%1$s of %2$s used (%3$d%%)', 'rrze-multisite-manager'),
                $usedLabel,
                $maxLabel,
                $percent
            );
        }

        if ($usedLabel !== '' && $maxLabel !== '') {
            return sprintf(
                /* translators: 1: used storage label, 2: maximum storage label. */
                __('%1$s of %2$s used', 'rrze-multisite-manager'),
                $usedLabel,
                $maxLabel
            );
        }

        return '';
    }

    protected function getModeNote(array $storageUsage): string {
        if (!empty($storageUsage['unknown_site_count'])) {
            return sprintf(
                /* translators: %d: number of websites without a storage value. */
                _n(
                    'The storage usage of %d website could not be determined in the last metric run (no storage analysis, and WordPress exceeded the time limit). The next run continues the calculation; until then, free capacity cannot be calculated.',
                    'The storage usage of %d websites could not be determined in the last metric run (no storage analysis, and WordPress exceeded the time limit). The next run continues the calculation; until then, free capacity cannot be calculated.',
                    (int)$storageUsage['unknown_site_count'],
                    'rrze-multisite-manager'
                ),
                (int)$storageUsage['unknown_site_count']
            );
        }
        if (empty($storageUsage['has_unlimited_site'])) {
            return __('The pie chart shows the used storage share per website relative to the total available storage capacity of the network.', 'rrze-multisite-manager');
        }

        return __('At least one website has unlimited storage. Therefore, the pie chart shows only the distribution of currently used storage per website.', 'rrze-multisite-manager');
    }
}
