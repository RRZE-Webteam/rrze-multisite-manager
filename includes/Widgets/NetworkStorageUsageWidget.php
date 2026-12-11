<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * Pie chart of the storage space used per website (upload directory): the
 * storage analysis value if available, otherwise the value WordPress counts
 * (see Metrics\SiteSpaceUsageService). The values are recorded by the
 * dashboard metric run; this class shapes them for the chart.
 *
 * The chart looks at the websites only: 100 % is the storage used by all
 * websites together. Free space, quotas and the storage volume belong to the
 * system and are shown by SystemStorageUsageWidget.
 */
class NetworkStorageUsageWidget extends Widgets {
    // Colours and the grouping threshold are in Config::STORAGE_CHART_COLORS
    // and Config::NETWORK_STORAGE_OTHER_SHARE_THRESHOLD.

    public function getId(): string {
        return 'network_storage_usage';
    }

    public function getTitle(): string {
        return $this->getChartTitle(__('Network storage usage', 'rrze-multisite-manager'));
    }

    public function getDescription(): string {
        return __('Summed storage usage of the upload directories of all websites: storage analysis value where available, otherwise the value counted by WordPress.', 'rrze-multisite-manager')
            . ' '
            . __('The pie chart shows the share of each website in the storage used by all websites.', 'rrze-multisite-manager');
    }

    public function getAvailableWidths(): array {
        return ['full', 'half', 'third'];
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
            'items' => $this->groupSmallStorageUsageItems($this->buildStorageUsageItems($items, $this->getSiteUrls($dashboardData))),
            'summary_label' => $this->getSummaryLabel($storageUsage),
            'mode_note' => $this->getModeNote($storageUsage),
            // The only note says that the total is incomplete.
            'mode_note_status' => 'warning',
            'center_title' => __('Used', 'rrze-multisite-manager'),
            'center_value' => $this->getUsedLabel($storageUsage),
            'empty_message' => __('No storage usage data available.', 'rrze-multisite-manager'),
        ];
    }

    /**
     * URL per website from the site overview of the dashboard data, which
     * the metric run fills with get_home_url() for every website.
     *
     * @param array<string, mixed> $dashboardData
     * @return array<int, string>
     */
    protected function getSiteUrls(array $dashboardData): array {
        $urls = [];
        $site = [];

        foreach ((array)($dashboardData['site_overview'] ?? []) as $site) {
            if (is_array($site) && (int)($site['id'] ?? 0) > 0 && (string)($site['url'] ?? '') !== '') {
                $urls[(int)$site['id']] = (string)$site['url'];
            }
        }

        return $urls;
    }

    /**
     * Legend label of a website: its URL without scheme and trailing slash,
     * e.g. "www.example.org/institute". Without a URL, the site name stays.
     */
    protected function formatSiteLabel(string $url, string $name): string {
        $label = untrailingslashit((string)preg_replace('#^https?://#i', '', trim($url)));

        return $label !== '' ? $this->shortenUrlLabel($label, Config::NETWORK_STORAGE_LEGEND_URL_MAX_LENGTH) : $name;
    }

    /**
     * Shortens a URL label (without scheme) to at most $maxLength characters
     * while keeping what identifies the website: the host and the last path
     * segment, with the middle replaced by an ellipsis, e.g.
     * "www.example.org/…/institute". A last segment or host that is too long
     * itself is cut in the middle.
     */
    protected function shortenUrlLabel(string $label, int $maxLength): string {
        $ellipsis = '…';
        $slash = mb_strpos($label, '/');
        $host = $slash === false ? $label : mb_substr($label, 0, $slash);
        $path = $slash === false ? '' : mb_substr($label, $slash + 1);
        $segments = [];
        $last = '';
        $room = 0;

        if ($maxLength < 10 || mb_strlen($label) <= $maxLength) {
            return $label;
        }

        if ($path === '' || mb_strlen($host) + 4 > $maxLength) {
            return $this->shortenMiddle($label, $maxLength);
        }

        $segments = explode('/', $path);
        $last = (string)end($segments);

        // With a single path segment there is nothing to leave out between
        // host and segment; the segment itself is shortened.
        $prefix = count($segments) > 1 ? $host . '/' . $ellipsis . '/' : $host . '/';
        $room = $maxLength - mb_strlen($prefix);

        return $prefix . (mb_strlen($last) <= $room ? $last : $this->shortenMiddle($last, $room));
    }

    /** Keeps the start and the end of $text with an ellipsis in between. */
    protected function shortenMiddle(string $text, int $maxLength): string {
        $head = 0;

        if (mb_strlen($text) <= $maxLength) {
            return $text;
        }

        if ($maxLength <= 1) {
            return '…';
        }

        $head = (int)ceil(($maxLength - 1) / 2);

        return mb_substr($text, 0, $head) . '…' . mb_substr($text, -($maxLength - 1 - $head));
    }

    /**
     * Website rows ordered by size, labelled with the URL of the website.
     * Cached payloads of older versions may contain free storage or other
     * rows without a website; they are skipped. Colours are assigned in
     * groupSmallStorageUsageItems().
     *
     * @param array<int, mixed> $items
     * @param array<int, string> $siteUrls URL per website ID
     * @return array<int, array<string, mixed>>
     */
    protected function buildStorageUsageItems(array $items, array $siteUrls = []): array {
        $siteItems = [];
        $item = [];

        foreach ($items as $item) {
            if (!is_array($item) || (int)($item['site_id'] ?? 0) <= 0 || (int)($item['value'] ?? 0) <= 0) {
                continue;
            }

            $siteItems[] = [
                'label' => $this->formatSiteLabel((string)($siteUrls[(int)$item['site_id']] ?? ''), (string)($item['label'] ?? '')),
                'value' => (int)$item['value'],
                'value_label' => size_format((int)$item['value']),
                'site_id' => (int)$item['site_id'],
            ];
        }

        usort($siteItems, [self::class, 'compareStorageUsageItems']);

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
     * Shows each website with a share above the threshold individually, at
     * most as many as there are distinct colours, and combines all others into
     * one row in dark grey. Order from large to small; the combined row takes
     * its place by size.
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

        // Site colours were assigned by site rank above; sorting afterwards
        // only moves the combined row to its place by size.
        usort($rows, [self::class, 'compareStorageUsageItems']);

        return $rows;
    }

    /**
     * Sum of all websites; "At least …" while websites have no value yet.
     *
     * @param array<string, mixed> $storageUsage
     */
    protected function getUsedLabel(array $storageUsage): string {
        $usedLabel = (string)($storageUsage['total_used_label'] ?? '');

        if ($usedLabel !== '') {
            return $usedLabel;
        }

        return size_format(max(0, (int)($storageUsage['total_used_bytes'] ?? 0)));
    }

    /**
     * Sum of all websites, followed by the size of the storage volume of the
     * upload directories if PHP could determine it. The volume is only named
     * here; the chart itself stays limited to the websites.
     *
     * @param array<string, mixed> $storageUsage
     */
    protected function getSummaryLabel(array $storageUsage): string {
        $volumeBytes = is_numeric($storageUsage['volume_total_bytes'] ?? null) ? max(0, (int)$storageUsage['volume_total_bytes']) : 0;

        if ($volumeBytes > 0) {
            return sprintf(
                /* translators: 1: total used storage label, 2: size of the storage volume. */
                __('Total used storage space: %1$s of %2$s', 'rrze-multisite-manager'),
                $this->getUsedLabel($storageUsage),
                size_format($volumeBytes)
            );
        }

        return sprintf(
            /* translators: %s: total used storage label. */
            __('Total used storage space: %s', 'rrze-multisite-manager'),
            $this->getUsedLabel($storageUsage)
        );
    }

    /** @param array<string, mixed> $storageUsage */
    protected function getModeNote(array $storageUsage): string {
        if (!empty($storageUsage['unknown_site_count'])) {
            return sprintf(
                /* translators: %d: number of websites without a storage value. */
                _n(
                    'The storage usage of %d website could not be determined in the last metric run (no storage analysis, and WordPress exceeded the time limit). The next run continues the calculation; until then, the total is incomplete.',
                    'The storage usage of %d websites could not be determined in the last metric run (no storage analysis, and WordPress exceeded the time limit). The next run continues the calculation; until then, the total is incomplete.',
                    (int)$storageUsage['unknown_site_count'],
                    'rrze-multisite-manager'
                ),
                (int)$storageUsage['unknown_site_count']
            );
        }

        // The explanation of the chart is part of the description.
        return '';
    }
}
