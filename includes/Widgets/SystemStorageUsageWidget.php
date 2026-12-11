<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * Pie chart of the storage volume that holds the WordPress installation,
 * split by what takes the space: WordPress core, plugins, themes, logs,
 * uploads of all websites, other WordPress files, other data on the volume
 * and free space. Core to other WordPress files come from
 * Metrics\SystemStorageScanService; uploads are the summed per-website values
 * of the dashboard metric run. This class shapes the values for the chart.
 */
class SystemStorageUsageWidget extends Widgets {
    // Colours are in Config::STORAGE_CHART_COLORS (system_categories,
    // volume_other, free).

    public function getId(): string {
        return 'system_storage_usage';
    }

    public function getContentType(): string {
        return 'chart';
    }

    public function getTitle(): string {
        return __('System storage usage', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Storage volume of the WordPress installation, split into WordPress core, plugins, themes, logs, uploads of all websites, other WordPress files, other data on the volume and free space.', 'rrze-multisite-manager');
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
        $usage = is_array($dashboardData['system_storage_usage'] ?? null) ? $dashboardData['system_storage_usage'] : [];
        $network = is_array($dashboardData['network_storage_usage'] ?? null) ? $dashboardData['network_storage_usage'] : [];
        $chart = $this->buildChart($usage, $network);

        return [
            'items' => $chart['items'],
            'summary_label' => $chart['summary_label'],
            'mode_note' => implode(' ', array_filter($chart['notes'])),
            'mode_note_status' => 'info',
            'center_title' => $chart['volume_total'] > 0
                ? __('Storage volume', 'rrze-multisite-manager')
                : __('Measured', 'rrze-multisite-manager'),
            'center_value' => size_format($chart['volume_total'] > 0 ? $chart['volume_total'] : $chart['measured_total']),
            'footer_note' => $this->getQuotaOverrunNote($usage, $network),
            'footer_note_is_warning' => true,
            'empty_message' => !empty($usage['is_running'])
                ? __('The first measurement is running. It is shown when it is complete.', 'rrze-multisite-manager')
                : __('Not measured yet. The measurement runs after the next dashboard metric run.', 'rrze-multisite-manager'),
        ];
    }

    /**
     * @param array<string, mixed> $usage system_storage_usage from the dashboard data
     * @param array<string, mixed> $network network_storage_usage from the dashboard data
     * @return array{items: array<int, array<string, mixed>>, summary_label: string, notes: array<int, string>, volume_total: int, measured_total: int}
     */
    protected function buildChart(array $usage, array $network): array {
        $result = is_array($usage['result'] ?? null) ? $usage['result'] : [];
        $totals = is_array($result['totals'] ?? null) ? $result['totals'] : [];
        $empty = ['items' => [], 'summary_label' => '', 'notes' => [], 'volume_total' => 0, 'measured_total' => 0];

        if ($result === [] || $totals === []) {
            return $empty;
        }

        $uploadsBytes = max(0, (int)($network['total_used_bytes'] ?? 0));
        $uploadsUnknown = (int)($network['unknown_site_count'] ?? 0);
        $uploadsOnVolume = ($usage['uploads_on_same_volume'] ?? true) !== false;
        $volumeTotal = is_numeric($usage['volume_total_bytes'] ?? null) ? max(0, (int)$usage['volume_total_bytes']) : 0;
        $volumeFree = is_numeric($usage['volume_free_bytes'] ?? null) ? max(0, (int)$usage['volume_free_bytes']) : null;
        $values = [
            'core' => max(0, (int)($totals['core'] ?? 0)),
            'plugins' => max(0, (int)($totals['plugins'] ?? 0)),
            'themes' => max(0, (int)($totals['themes'] ?? 0)),
            'logs' => max(0, (int)($totals['logs'] ?? 0)),
            'uploads' => $uploadsBytes,
            'content_other' => max(0, (int)($totals['content_other'] ?? 0)),
        ];
        $labels = $this->getCategoryLabels();
        $items = [];
        $notes = [];
        $measuredTotal = array_sum($values);
        $onVolumeTotal = $uploadsOnVolume ? $measuredTotal : $measuredTotal - $uploadsBytes;
        $otherBytes = 0;

        foreach ($values as $key => $value) {
            if ($value <= 0) {
                continue;
            }

            $items[] = [
                'label' => $labels[$key],
                'value' => $value,
                'value_label' => size_format($value),
                'color' => Config::STORAGE_CHART_COLORS['system_categories'][$key],
            ];
        }

        $freeRow = [];

        if ($volumeTotal > 0 && $volumeFree !== null && $uploadsOnVolume) {
            // Everything that is neither measured nor free belongs to other
            // data on the volume. Measured sizes are file sizes, not blocks
            // allocated on disk, so the remainder can be slightly off.
            $otherBytes = max(0, $volumeTotal - $volumeFree - $onVolumeTotal);
            $freeBytes = min($volumeFree, max(0, $volumeTotal - $onVolumeTotal));

            if ($otherBytes > 0) {
                $items[] = [
                    'label' => __('Other data on the storage volume', 'rrze-multisite-manager'),
                    'value' => $otherBytes,
                    'value_label' => size_format($otherBytes),
                    'color' => Config::STORAGE_CHART_COLORS['volume_other'],
                ];
            }

            if ($freeBytes > 0) {
                $freeRow = [
                    'label' => __('Free storage', 'rrze-multisite-manager'),
                    'value' => $freeBytes,
                    'value_label' => size_format($freeBytes),
                    'color' => Config::STORAGE_CHART_COLORS['free'],
                    'is_free_storage' => true,
                ];
            }
        }

        // Large to small, other data on the volume included; free space last.
        usort($items, static fn(array $left, array $right): int => (int)$right['value'] <=> (int)$left['value']);

        if ($freeRow !== []) {
            $items[] = $freeRow;
        }

        // Scan time, file count and the origin of the upload values are in the
        // info log (SystemStorageScanService) and the documentation; the page
        // header shows the date of the data.
        if (!empty($usage['is_running'])) {
            $notes[] = __('A new measurement is running.', 'rrze-multisite-manager');
        }

        if ($uploadsUnknown > 0) {
            $notes[] = sprintf(
                /* translators: %d: number of websites without a storage value. */
                _n(
                    'The uploads of %d website are not included yet.',
                    'The uploads of %d websites are not included yet.',
                    $uploadsUnknown,
                    'rrze-multisite-manager'
                ),
                $uploadsUnknown
            );
        }

        if (!$uploadsOnVolume) {
            $notes[] = __('The upload directories are on a different storage volume. The chart therefore shows no free space and no other data on the volume.', 'rrze-multisite-manager');
        } elseif ($volumeTotal <= 0 || $volumeFree === null) {
            $notes[] = __('The size of the storage volume cannot be determined on this server. The chart shows only the measured files.', 'rrze-multisite-manager');
        }

        if ((int)($result['unreadable_count'] ?? 0) > 0) {
            $notes[] = sprintf(
                /* translators: %s: number of files or directories that could not be read. */
                __('%s files or directories could not be read and are missing.', 'rrze-multisite-manager'),
                number_format_i18n((int)$result['unreadable_count'])
            );
        }

        return [
            'items' => $items,
            'summary_label' => $this->getSummaryLabel($volumeTotal, $volumeFree, $uploadsOnVolume, $measuredTotal),
            'notes' => $notes,
            'volume_total' => $uploadsOnVolume ? $volumeTotal : 0,
            'measured_total' => $measuredTotal,
        ];
    }

    /**
     * Line below the chart when the sum of the website quotas exceeds the
     * storage volume of the upload directories (overbooked quotas). Not shown
     * while a website has unlimited storage, because the quota sum is then
     * meaningless. The volume of the upload directories is preferred; without
     * it, the volume of the installation is used.
     *
     * @param array<string, mixed> $usage system_storage_usage from the dashboard data
     * @param array<string, mixed> $network network_storage_usage from the dashboard data
     */
    protected function getQuotaOverrunNote(array $usage, array $network): string {
        $quotaBytes = max(0, (int)($network['total_max_bytes'] ?? 0));
        $volumeBytes = is_numeric($network['volume_total_bytes'] ?? null)
            ? max(0, (int)$network['volume_total_bytes'])
            : (is_numeric($usage['volume_total_bytes'] ?? null) ? max(0, (int)$usage['volume_total_bytes']) : 0);

        if (!empty($network['has_unlimited_site']) || $volumeBytes <= 0 || $quotaBytes <= $volumeBytes) {
            return '';
        }

        return sprintf(
            /* translators: 1: sum of all website storage quotas, 2: size of the storage volume. */
            __('The assigned quota (%1$s) exceeds the available storage space on the system (%2$s).', 'rrze-multisite-manager'),
            size_format($quotaBytes),
            size_format($volumeBytes)
        );
    }

    protected function getSummaryLabel(int $volumeTotal, ?int $volumeFree, bool $uploadsOnVolume, int $measuredTotal): string {
        if ($uploadsOnVolume && $volumeTotal > 0 && $volumeFree !== null) {
            $used = max(0, $volumeTotal - $volumeFree);

            return sprintf(
                /* translators: 1: used storage label, 2: maximum storage label, 3: used percentage. */
                __('%1$s of %2$s used (%3$d%%)', 'rrze-multisite-manager'),
                size_format($used),
                size_format($volumeTotal),
                (int)round(($used / $volumeTotal) * 100)
            );
        }

        return sprintf(
            /* translators: %s: total size of the measured WordPress files. */
            __('WordPress files: %s', 'rrze-multisite-manager'),
            size_format($measuredTotal)
        );
    }

    /** @return array<string, string> */
    protected function getCategoryLabels(): array {
        return [
            'core' => __('WordPress core', 'rrze-multisite-manager'),
            'plugins' => __('Plugins', 'rrze-multisite-manager'),
            'themes' => __('Themes', 'rrze-multisite-manager'),
            'logs' => __('Log files', 'rrze-multisite-manager'),
            'uploads' => __('Uploads', 'rrze-multisite-manager'),
            'content_other' => __('Other WordPress files', 'rrze-multisite-manager'),
        ];
    }
}
