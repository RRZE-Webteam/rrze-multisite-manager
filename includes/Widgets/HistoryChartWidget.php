<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Metrics\DashboardMetricsHistoryStore;
use RRZE\MultisiteManager\Presentation\LineChart;

defined('ABSPATH') || exit;

/**
 * Common part of the history widgets: reads the network statistic rows and
 * the current network snapshot itself from DashboardMetricsHistoryStore
 * (loadHistoryData(), once per request for all history widgets; the metric
 * services know nothing about these widgets), lets the subclass turn them into
 * lines and renders them with Presentation\LineChart. The current snapshot
 * of the network (key "current") is added as the most recent value, so the
 * chart shows the actual state from the first dashboard run on, even before
 * the first statistic row. Without any value it explains why there is no
 * chart yet.
 */
abstract class HistoryChartWidget extends Widgets {
    /** Statistics cycle of the request ("daily", "weekly", ...), for the texts. */
    protected string $frequency = '';

    /** @var array<string, mixed>|null History data of this request, shared by all history widgets. */
    protected static ?array $historyData = null;

    /**
     * Lines of the chart: key, label and colour (light and dark mode).
     *
     * @return array<int, array{key: string, label: string, color: array{light: string, dark: string}}>
     */
    abstract protected function getSeries(): array;

    /**
     * Value of each line in one network statistic row; null if the row has
     * no value for it.
     *
     * @param array<string, int|null> $row
     * @return array<string, int|null>
     */
    abstract protected function getRowValues(array $row): array;

    /** "count" or "bytes". */
    abstract protected function getValueFormat(): string;

    /** Subject of the chart; the title adds the common prefix. */
    abstract protected function getSubject(): string;

    /**
     * Like every widget with a chart, the title ends in "(chart)", so it is
     * easy to recognise in the view management (getContentType() "chart").
     */
    public function getContentType(): string {
        return 'chart';
    }

    public function getTitle(): string {
        return $this->getSubject();
    }

    /** Chart widgets are 33 % wide by default in every view (user decision 11.12.2026). */
    public function getDefaultWidth(): string {
        return 'third';
    }

    public function getAvailableWidths(): array {
        return ['full', 'half', 'third'];
    }

    protected function getTemplateName(): string {
        return 'history-chart-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $history = $this->getHistoryData($dashboardData);
        $rows = $this->appendCurrentRow(
            is_array($history['points'] ?? null) ? array_values($history['points']) : [],
            is_array($history['current'] ?? null) ? $history['current'] : null
        );
        $points = $this->buildPoints($rows);
        $hasChart = count($points) >= max(1, Config::METRICS_HISTORY_CHART_MIN_POINTS);
        $this->frequency = (string)($history['frequency'] ?? '');

        return [
            'chart_html' => $hasChart
                ? (new LineChart())->render($this->getSeries(), $points, ['title' => $this->getTitle(), 'value_format' => $this->getValueFormat(), 'export_name' => str_replace('_', '-', $this->getId())])
                : '',
            'summary_label' => $hasChart ? $this->getSummaryLabel($points, $rows) : '',
            'empty_message' => $hasChart ? '' : $this->getEmptyMessage($history, count($points)),
            // An unreadable metrics table is an error; everything else only says why there is no value yet.
            'empty_status' => array_key_exists('available', $history) && empty($history['available']) ? 'error' : 'info',
        ];
    }

    /**
     * Chart points from the statistic rows (oldest first). Rows in which
     * every line is missing are left out, e.g. rows recorded before a value
     * was collected.
     *
     * @param array<int, mixed> $rows
     * @return array<int, array{timestamp: int, values: array<string, int|null>}>
     */
    public function buildPoints(array $rows): array {
        $points = [];
        $row = [];
        $values = [];

        foreach ($rows as $row) {
            if (!is_array($row) || (int)($row['recorded_at'] ?? 0) <= 0) {
                continue;
            }

            $values = $this->getRowValues($row);

            if (array_filter($values, 'is_int') === []) {
                continue;
            }

            $points[] = ['timestamp' => (int)$row['recorded_at'], 'values' => $values];
        }

        return $points;
    }

    /**
     * History data: supplied data (key "metrics_history", used by the tests)
     * or the rows read once per request by loadHistoryData().
     *
     * @return array<string, mixed>
     */
    protected function getHistoryData(array $dashboardData): array {
        if (is_array($dashboardData['metrics_history'] ?? null)) {
            return $dashboardData['metrics_history'];
        }

        if (self::$historyData === null) {
            self::$historyData = $this->loadHistoryData();
        }

        return self::$historyData;
    }

    /**
     * Network statistic rows (at most Config::METRICS_HISTORY_CHART_MAX_POINTS),
     * the current network snapshot and the statistics cycle from the network
     * settings. Two indexed queries on the central metrics table; no
     * calculation is started.
     *
     * @return array{points: array<int, array<string, int|null>>, current: array<string, int|null>|null, frequency: string, available: bool}
     */
    protected function loadHistoryData(): array {
        $store = new DashboardMetricsHistoryStore();
        $options = get_site_option($this->config->getOptionName(), []);
        $frequency = is_array($options) ? (string)($options['monitoring_dashboard_metrics_history_frequency'] ?? 'weekly') : 'weekly';
        $data = [
            'points' => [],
            'current' => null,
            'frequency' => in_array($frequency, ['disabled', 'daily', 'weekly', 'monthly'], true) ? $frequency : 'weekly',
            'available' => true,
        ];

        try {
            $data['points'] = $store->getNetworkStatistics(Config::METRICS_HISTORY_CHART_MAX_POINTS);
            $data['current'] = $store->getCurrentNetworkSnapshot();
        } catch (\RuntimeException) {
            $data['available'] = false;
        }

        return $data;
    }

    /**
     * Statistic rows plus the current snapshot as the most recent value, if it
     * is newer than the last statistic row (right after a compaction both
     * have the same time; then the statistic row is enough). The row is
     * marked with "is_current".
     *
     * @param array<int, mixed> $rows statistic rows, oldest first
     * @param array<string, mixed>|null $current
     * @return array<int, mixed>
     */
    public function appendCurrentRow(array $rows, ?array $current): array {
        $last = $rows === [] ? [] : $rows[count($rows) - 1];
        $lastAt = is_array($last) ? (int)($last['recorded_at'] ?? 0) : 0;

        if ($current === null || (int)($current['recorded_at'] ?? 0) <= $lastAt) {
            return $rows;
        }

        $current['is_current'] = true;
        $rows[] = $current;

        return $rows;
    }

    /**
     * Line above the chart; by default the period. Subclasses may add more.
     *
     * @param array<int, array{timestamp: int, values: array<string, int|null>}> $points
     * @param array<int, mixed> $rows the statistic rows the points come from
     */
    protected function getSummaryLabel(array $points, array $rows): string {
        $lastRow = $rows === [] ? [] : $rows[count($rows) - 1];
        $endsWithCurrent = is_array($lastRow) && !empty($lastRow['is_current'])
            && (int)($lastRow['recorded_at'] ?? 0) === (int)$points[count($points) - 1]['timestamp'];

        if (count($points) === 1 && $endsWithCurrent) {
            return sprintf(
                /* translators: 1: date, 2: statistics cycle, e.g. "Daily". */
                __('Current state from %1$s. A history builds up with each statistics cycle (currently: %2$s).', 'rrze-multisite-manager'),
                wp_date((string)get_option('date_format'), (int)$points[0]['timestamp']),
                $this->getFrequencyLabel($this->frequency)
            );
        }

        return ($endsWithCurrent ? __('The last value is the current state.', 'rrze-multisite-manager') . ' ' : '') . sprintf(
            /* translators: 1: number of values, 2: first date, 3: last date. */
            _n('%1$s value from %2$s to %3$s', '%1$s values from %2$s to %3$s', count($points), 'rrze-multisite-manager'),
            number_format_i18n(count($points)),
            wp_date((string)get_option('date_format'), (int)$points[0]['timestamp']),
            wp_date((string)get_option('date_format'), (int)$points[count($points) - 1]['timestamp'])
        );
    }

    /** @param array<string, mixed> $history */
    protected function getEmptyMessage(array $history, int $pointCount): string {
        $frequency = (string)($history['frequency'] ?? '');

        if (array_key_exists('available', $history) && empty($history['available'])) {
            return __('The metric history cannot be read at the moment.', 'rrze-multisite-manager');
        }

        if ($frequency === 'disabled') {
            return __('The metric history is disabled in the settings (dashboard metrics history cycle), so no new values are recorded.', 'rrze-multisite-manager');
        }

        return sprintf(
            /* translators: %s: statistics cycle, e.g. "Weekly". */
            __('No values yet. The first value appears after the next completed dashboard metrics run; after that a value is added with each statistics cycle (currently: %s).', 'rrze-multisite-manager'),
            $this->getFrequencyLabel($frequency)
        );
    }

    /** Translated statistics cycle; unknown values count as weekly (default). */
    protected function getFrequencyLabel(string $frequency): string {
        $labels = [
            'daily' => __('Daily', 'rrze-multisite-manager'),
            'weekly' => __('Weekly', 'rrze-multisite-manager'),
            'monthly' => __('Monthly', 'rrze-multisite-manager'),
        ];

        return $labels[$frequency] ?? $labels['weekly'];
    }
}
