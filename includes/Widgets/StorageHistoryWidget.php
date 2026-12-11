<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * Storage used by the database and by the file system of the WordPress
 * installation over time, from the network row of the metric history
 * statistics (schema 12). The file system value is the system storage
 * measurement (core, plugins, themes, logs, other files) plus the uploads of
 * all websites; the database value is the size of all tables of the active
 * database. Rows recorded before these values were collected are left out.
 */
class StorageHistoryWidget extends HistoryChartWidget {
    public function getId(): string {
        return 'storage_history';
    }

    protected function getSubject(): string {
        return __('Storage development', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Storage used by the database and by the files of the WordPress installation, including the uploads of all websites, at each value of the metric history.', 'rrze-multisite-manager');
    }

    protected function getSeries(): array {
        $colors = Config::METRICS_HISTORY_CHART_COLORS['storage'];

        return [
            ['key' => 'filesystem', 'label' => __('File system', 'rrze-multisite-manager'), 'color' => $colors['filesystem']],
            ['key' => 'database', 'label' => __('Database', 'rrze-multisite-manager'), 'color' => $colors['database']],
        ];
    }

    protected function getRowValues(array $row): array {
        return [
            'filesystem' => is_numeric($row['filesystem_bytes'] ?? null) ? max(0, (int)$row['filesystem_bytes']) : null,
            'database' => is_numeric($row['database_bytes'] ?? null) ? max(0, (int)$row['database_bytes']) : null,
        ];
    }

    protected function getValueFormat(): string {
        return 'bytes';
    }

    /**
     * Period, followed by the size and free space of the storage volume from
     * the most recent row that has them.
     */
    protected function getSummaryLabel(array $points, array $rows): string {
        $label = parent::getSummaryLabel($points, $rows);
        $row = [];

        foreach (array_reverse($rows) as $row) {
            if (is_array($row) && is_numeric($row['volume_total_bytes'] ?? null) && (int)$row['volume_total_bytes'] > 0 && is_numeric($row['volume_free_bytes'] ?? null)) {
                return rtrim($label, '.') . '. ' . sprintf(
                    /* translators: 1: size of the storage volume, 2: free space on it. */
                    __('Storage volume: %1$s, of which %2$s free', 'rrze-multisite-manager'),
                    size_format((int)$row['volume_total_bytes'], 1),
                    size_format(max(0, (int)$row['volume_free_bytes']), 1)
                );
            }
        }

        return $label;
    }
}
