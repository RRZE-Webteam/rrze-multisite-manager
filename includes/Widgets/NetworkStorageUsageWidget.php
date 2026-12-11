<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Support\SiteUrlLabel;

defined('ABSPATH') || exit;

/**
 * Pie chart of the storage space used by the websites (upload directories):
 * the storage analysis value if available, otherwise the value WordPress
 * counts (see Metrics\SiteSpaceUsageService). The values are recorded by the
 * dashboard metric run; this class shapes them for the chart.
 *
 * The chart looks at the websites only: 100 % is the storage used by all
 * websites together. Free space, quotas and the storage volume belong to the
 * system and are shown by SystemStorageUsageWidget.
 *
 * Since 11.12.2026 the ring groups websites into size classes
 * (Config::NETWORK_STORAGE_SIZE_CLASSES): in a network with hundreds of
 * websites no single website reaches a visible share, and the ring showed
 * only "Other websites". Websites with a recognisable share
 * (Config::NETWORK_STORAGE_SITE_SHARE_THRESHOLD) keep their own slice, and a
 * class that holds a single website is named after it. The largest websites
 * of any size are shown by TopStorageSitesWidget.
 */
class NetworkStorageUsageWidget extends Widgets {
    public function getId(): string {
        return 'network_storage_usage';
    }

    public function getContentType(): string {
        return 'chart';
    }

    public function getTitle(): string {
        return __('Network storage usage', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Summed storage usage of the upload directories of all websites: storage analysis value where available, otherwise the value counted by WordPress.', 'rrze-multisite-manager')
            . ' '
            . sprintf(
                /* translators: %s: share in percent above which a website gets its own slice, e.g. "5". */
                __('The pie chart shows how the storage used by all websites is distributed across websites of different size. Websites with a share of more than %s %% appear individually.', 'rrze-multisite-manager'),
                number_format_i18n(Config::NETWORK_STORAGE_SITE_SHARE_THRESHOLD * 100)
            );
    }

    /** Chart widgets are 33 % wide by default in every view (user decision 11.12.2026). */
    public function getDefaultWidth(): string {
        return 'third';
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
            'items' => $this->buildSizeClassItems($this->getSiteValues($items), $this->getSiteLabels($dashboardData)),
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
     * Storage value per website. Cached payloads of older versions may
     * contain free storage or other rows without a website; they are skipped.
     *
     * @param array<int, mixed> $items
     * @return array<int, int> bytes per website ID
     */
    protected function getSiteValues(array $items): array {
        $values = [];
        $item = [];

        foreach ($items as $item) {
            if (!is_array($item) || (int)($item['site_id'] ?? 0) <= 0 || (int)($item['value'] ?? 0) <= 0) {
                continue;
            }

            $values[(int)$item['site_id']] = (int)$item['value'];
        }

        return $values;
    }

    /**
     * Short URL label per website from the site overview of the dashboard
     * data; without URL the site name.
     *
     * @param array<string, mixed> $dashboardData
     * @return array<int, string>
     */
    protected function getSiteLabels(array $dashboardData): array {
        $labels = [];
        $site = [];

        foreach ((array)($dashboardData['site_overview'] ?? []) as $site) {
            if (is_array($site) && (int)($site['id'] ?? 0) > 0) {
                $labels[(int)$site['id']] = SiteUrlLabel::format((string)($site['url'] ?? ''), (string)($site['name'] ?? ''), Config::NETWORK_STORAGE_URL_MAX_LENGTH);
            }
        }

        return $labels;
    }

    /**
     * Slices of the ring: first each website with a share above
     * Config::NETWORK_STORAGE_SITE_SHARE_THRESHOLD (largest first, own
     * categorical colour, at most as many as there are colours), then one
     * slice per size class with the remaining websites, in the fixed order of
     * the classes (largest first; the colours follow the class). Each website
     * falls into the first class whose lower bound it reaches. A class with a
     * single website is named after that website.
     *
     * @param array<int, int> $siteValues bytes per website ID
     * @param array<int, string> $siteLabels name per website ID
     * @return array<int, array<string, mixed>>
     */
    protected function buildSizeClassItems(array $siteValues, array $siteLabels = []): array {
        $classes = Config::NETWORK_STORAGE_SIZE_CLASSES;
        $siteColors = Config::STORAGE_CHART_COLORS['network_sites'];
        $bytes = array_fill(0, count($classes), 0);
        $counts = array_fill(0, count($classes), 0);
        $singleSite = array_fill(0, count($classes), 0);
        $total = array_sum($siteValues);
        $siteId = 0;
        $value = 0;
        $index = 0;
        $class = [];
        $rows = [];

        arsort($siteValues);

        foreach ($siteValues as $siteId => $value) {
            if ($total > 0 && $value / $total > Config::NETWORK_STORAGE_SITE_SHARE_THRESHOLD && count($rows) < count($siteColors)) {
                $rows[] = [
                    'label' => $this->getSiteLabel((int)$siteId, $siteLabels),
                    'value' => $value,
                    'value_label' => size_format($value),
                    'color' => (string)$siteColors[count($rows)],
                ];
                continue;
            }

            foreach ($classes as $index => $class) {
                if ($value >= (int)$class['min_bytes']) {
                    $bytes[$index] += $value;
                    $counts[$index]++;
                    $singleSite[$index] = (int)$siteId;
                    break;
                }
            }
        }

        foreach ($classes as $index => $class) {
            if ($counts[$index] === 0) {
                continue;
            }

            $rows[] = [
                'label' => $this->getClassRowLabel($index, $counts[$index], $this->getSiteLabel($singleSite[$index], $siteLabels)),
                'value' => $bytes[$index],
                'value_label' => size_format($bytes[$index]),
                'color' => (string)$class['color'],
                'color_dark' => (string)$class['color_dark'],
            ];
        }

        return $rows;
    }

    /**
     * Legend name of a size class: with a single website the website and its
     * class, otherwise the class and the number of websites.
     */
    protected function getClassRowLabel(int $index, int $count, string $singleSiteLabel): string {
        if ($count === 1) {
            return sprintf(
                /* translators: 1: name of the only website in a size class, 2: the size class, e.g. "1 GB to 5 GB". */
                __('%1$s (%2$s)', 'rrze-multisite-manager'),
                $singleSiteLabel,
                $this->getSizeClassLabel($index)
            );
        }

        return sprintf(
            /* translators: 1: size class of websites, e.g. "1 GB to 5 GB", 2: number of websites in this class. */
            _n('%1$s (%2$s website)', '%1$s (%2$s websites)', $count, 'rrze-multisite-manager'),
            $this->getSizeClassLabel($index),
            number_format_i18n($count)
        );
    }

    /** @param array<int, string> $siteLabels */
    protected function getSiteLabel(int $siteId, array $siteLabels): string {
        $label = (string)($siteLabels[$siteId] ?? '');

        return $label !== '' ? $label : sprintf(
            /* translators: %d: website ID. */
            __('Website %d', 'rrze-multisite-manager'),
            $siteId
        );
    }

    /** Name of a size class from its bounds, e.g. "1 GB to 5 GB". */
    protected function getSizeClassLabel(int $index): string {
        $classes = Config::NETWORK_STORAGE_SIZE_CLASSES;
        $lower = (int)($classes[$index]['min_bytes'] ?? 0);
        $upper = $index > 0 ? (int)($classes[$index - 1]['min_bytes'] ?? 0) : 0;

        if ($index === 0) {
            return sprintf(
                /* translators: %s: lower bound of the largest size class, e.g. "5 GB". */
                __('%s and more', 'rrze-multisite-manager'),
                size_format($lower)
            );
        }

        if ($lower <= 0) {
            return sprintf(
                /* translators: %s: upper bound of the smallest size class, e.g. "100 MB". */
                __('Under %s', 'rrze-multisite-manager'),
                size_format($upper)
            );
        }

        return sprintf(
            /* translators: 1: lower bound of a size class, 2: its upper bound, e.g. "1 GB to 5 GB". */
            __('%1$s to %2$s', 'rrze-multisite-manager'),
            size_format($lower),
            size_format($upper)
        );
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
