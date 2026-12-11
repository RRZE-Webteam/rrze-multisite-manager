<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * Number of websites per WordPress status over time (issue #100), one line
 * per status, from the network row of the metric history statistics.
 */
class WebsiteStatusHistoryWidget extends HistoryChartWidget {
    public function getId(): string {
        return 'website_status_history';
    }

    protected function getSubject(): string {
        return __('Website development', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Number of active, archived, blocked and marked-for-deletion websites at each value of the metric history.', 'rrze-multisite-manager');
    }

    protected function getSeries(): array {
        $colors = Config::METRICS_HISTORY_CHART_COLORS['website_status'];

        return [
            ['key' => 'active', 'label' => __('Active', 'rrze-multisite-manager'), 'color' => $colors['active']],
            ['key' => 'archived', 'label' => __('Archived', 'rrze-multisite-manager'), 'color' => $colors['archived']],
            ['key' => 'blocked', 'label' => __('Blocked', 'rrze-multisite-manager'), 'color' => $colors['blocked']],
            ['key' => 'deleted', 'label' => __('Marked for deletion', 'rrze-multisite-manager'), 'color' => $colors['deleted']],
        ];
    }

    protected function getRowValues(array $row): array {
        return [
            'active' => is_numeric($row['websites_active'] ?? null) ? max(0, (int)$row['websites_active']) : null,
            'archived' => is_numeric($row['websites_archived'] ?? null) ? max(0, (int)$row['websites_archived']) : null,
            'blocked' => is_numeric($row['websites_blocked'] ?? null) ? max(0, (int)$row['websites_blocked']) : null,
            'deleted' => is_numeric($row['websites_deleted'] ?? null) ? max(0, (int)$row['websites_deleted']) : null,
        ];
    }

    protected function getValueFormat(): string {
        return 'count';
    }
}
