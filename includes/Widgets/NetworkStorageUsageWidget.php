<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * Pie chart of the storage space used per website (upload directory): the
 * storage analysis value if available, otherwise the value WordPress counts
 * (see Metrics\SiteSpaceUsageService). The values are recorded by the
 * dashboard metric run; this class shapes them for the chart.
 */
class NetworkStorageUsageWidget extends Widgets {
    // Colours and the grouping threshold are in Config::STORAGE_CHART_COLORS
    // and Config::NETWORK_STORAGE_OTHER_SHARE_THRESHOLD.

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
                ? $this->getCapacityLabel($storageUsage)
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
        $capacity = $this->resolveCapacity($storageUsage);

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

        if ($this->hasCapacityMode($storageUsage) && $capacity['max'] > 0) {
            if ($capacity['other'] > 0) {
                $siteItems[] = [
                    'label' => __('Other data on the storage volume', 'rrze-multisite-manager'),
                    'value' => $capacity['other'],
                    'value_label' => size_format($capacity['other']),
                    'color' => Config::STORAGE_CHART_COLORS['volume_other'],
                    'is_volume_other' => true,
                ];
            }

            if ($capacity['free'] > 0) {
                $siteItems[] = [
                    'label' => __('Free storage', 'rrze-multisite-manager'),
                    'value' => $capacity['free'],
                    'value_label' => size_format($capacity['free']),
                    'color' => Config::STORAGE_CHART_COLORS['free'],
                    'is_free_storage' => true,
                ];
            }
        }

        return $siteItems;
    }

    /**
     * Capacity for the chart. The sum of the website quotas can exceed the
     * storage volume (overbooked quotas, e.g. 11 websites x 6 GB on a 42 GB
     * volume); the aggregation passes the smaller value as capacity_bytes. Free storage is limited by
     * both the remaining quota and the free space on the volume. If the volume
     * is the limit, space taken there by other data (WordPress, other files)
     * is shown as its own row, so that the chart adds up to the capacity.
     * Payloads of older versions have no volume values and keep the quota sum.
     *
     * @param array<string, mixed> $storageUsage
     * @return array{max: int, free: int, other: int, quota_max: int, volume_limited: bool}
     */
    protected function resolveCapacity(array $storageUsage): array {
        $usedBytes = max(0, (int)($storageUsage['total_used_bytes'] ?? 0));
        $quotaMax = max(0, (int)($storageUsage['total_max_bytes'] ?? 0));
        // capacity_bytes is the smaller of quota sum and volume size, set by
        // the metric aggregation; older payloads lack it.
        $max = array_key_exists('capacity_bytes', $storageUsage) && is_numeric($storageUsage['capacity_bytes'])
            ? max(0, (int)$storageUsage['capacity_bytes'])
            : $quotaMax;
        $volumeFree = array_key_exists('volume_free_bytes', $storageUsage) && is_numeric($storageUsage['volume_free_bytes'])
            ? max(0, (int)$storageUsage['volume_free_bytes'])
            : null;
        $volumeLimited = $max > 0 && $max < $quotaMax;
        $free = max(0, $max - $usedBytes);

        if ($volumeFree !== null) {
            $free = min($free, $volumeFree);
        }

        return [
            'max' => $max,
            'free' => $free,
            'other' => $volumeLimited ? max(0, $max - $usedBytes - $free) : 0,
            'quota_max' => $quotaMax,
            'volume_limited' => $volumeLimited,
        ];
    }

    /** @param array<string, mixed> $storageUsage */
    protected function getCapacityLabel(array $storageUsage): string {
        $capacity = $this->resolveCapacity($storageUsage);

        return $capacity['max'] > 0 ? size_format($capacity['max']) : '';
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
        $volumeOtherRow = [];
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

            if (!empty($item['is_volume_other'])) {
                $volumeOtherRow = $item;
                continue;
            }

            $value = max(0, (int)($item['value'] ?? 0));
            $share = $totalBytes > 0 ? $value / $totalBytes : 0.0;

            if ($share > Config::NETWORK_STORAGE_OTHER_SHARE_THRESHOLD && count($siteRows) < count(Config::STORAGE_CHART_COLORS['network_sites'])) {
                $item['color'] = Config::STORAGE_CHART_COLORS['network_sites'][count($siteRows)];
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
                'color' => Config::STORAGE_CHART_COLORS['other_websites'],
            ];
        }

        if (!empty($volumeOtherRow)) {
            $rows[] = $volumeOtherRow;
        }

        // Site colours were assigned by site rank above; sorting afterwards
        // only moves the combined row and other data on the volume to their
        // place by size. Free storage stays last.
        usort($rows, [self::class, 'compareStorageUsageItems']);

        if (!empty($freeRow)) {
            $rows[] = $freeRow;
        }

        return $rows;
    }

    protected function getSummaryLabel(array $storageUsage): string {
        $usedLabel = (string)($storageUsage['total_used_label'] ?? '');
        $capacity = $this->resolveCapacity($storageUsage);
        $maxLabel = $this->getCapacityLabel($storageUsage);
        $percent = $capacity['max'] > 0
            ? (int)round((max(0, (int)($storageUsage['total_used_bytes'] ?? 0)) / $capacity['max']) * 100)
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

    /**
     * Adds the storage quota per website and the number of websites with a
     * quota, so that the maximum can be traced. Older payloads lack the values.
     *
     * @param array<string, mixed> $storageUsage
     */
    protected function appendQuotaNote(array $storageUsage, string $note): string {
        $quotaLabel = (string)($storageUsage['site_quota_label'] ?? '');
        $quotaCount = (int)($storageUsage['site_quota_count'] ?? 0);

        if ($quotaLabel === '' || $quotaCount <= 0) {
            return $note;
        }

        return $note . ' ' . sprintf(
            /* translators: 1: storage quota per website (one size or a range), 2: number of websites, 3: sum of all quotas. */
            _n(
                'Storage quota per website: %1$s (%2$s website, together %3$s).',
                'Storage quota per website: %1$s (%2$s websites, together %3$s).',
                $quotaCount,
                'rrze-multisite-manager'
            ),
            $quotaLabel,
            number_format_i18n($quotaCount),
            size_format(max(0, (int)($storageUsage['total_max_bytes'] ?? 0)))
        );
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
            $capacity = $this->resolveCapacity($storageUsage);

            if ($capacity['volume_limited']) {
                return $this->appendQuotaNote($storageUsage, sprintf(
                    /* translators: 1: sum of all website quotas, 2: size of the storage volume. */
                    __('The storage quotas of all websites add up to %1$s, more than the %2$s of the storage volume. The pie chart therefore uses the size of the storage volume; space taken there by other data is shown separately.', 'rrze-multisite-manager'),
                    size_format($capacity['quota_max']),
                    size_format($capacity['max'])
                ));
            }

            return $this->appendQuotaNote($storageUsage, __('The pie chart shows the used storage share per website relative to the total available storage capacity of the network.', 'rrze-multisite-manager'));
        }

        return __('At least one website has unlimited storage. Therefore, the pie chart shows only the distribution of currently used storage per website.', 'rrze-multisite-manager');
    }
}
