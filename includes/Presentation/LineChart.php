<?php
// phpcs:ignoreFile WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escapes dynamic data locally and returns an HTML fragment.

namespace RRZE\MultisiteManager\Presentation;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * Line chart for values over time (trend charts of the dashboard), built
 * after the LineChart of the RRZE WordPress Design System:
 * - legend with line keys above the chart;
 * - toggle "Chart / Table"; the table is the accessible counterpart and
 *   contains every value;
 * - button "CSV" (ExportMenu of the design system, format "CSV for
 *   Excel"): semicolon, UTF-8 with BOM, ISO date, unit in the column head,
 *   file name with the date. At most Config::METRICS_HISTORY_CHART_MAX_POINTS
 *   rows that are already on the page, so the file is built in the browser;
 * - the script (initTrendCharts) draws the SVG at the real widget width:
 *   solid grid lines, baseline, round y steps, date labels, 2px lines, names
 *   at the line ends (up to four lines), crosshair with a tooltip of all
 *   lines, keyboard navigation with the arrow keys.
 *
 * PHP prepares everything that needs WordPress: scale, formatted values,
 * dates and texts. The script receives them as JSON and inserts names and
 * values only as text. Without JavaScript the table stays visible.
 * Missing values (null) interrupt a line instead of being drawn as 0.
 *
 * Geometry and colours are in Config::METRICS_HISTORY_CHART_*.
 */
class LineChart {
    protected static int $instance = 0;

    /**
     * @param array<int, array{key: string, label: string, color: array{light: string, dark: string}}> $series
     * @param array<int, array{timestamp: int, values: array<string, int|null>}> $points oldest first
     * @param array{title?: string, value_format?: string, export_name?: string} $args value_format: "count" or "bytes"; export_name: start of the CSV file name
     */
    public function render(array $series, array $points, array $args = []): string {
        $title = (string)($args['title'] ?? '');
        $format = (string)($args['value_format'] ?? 'count');
        $id = 'rrze-msm-trend-chart-' . (++self::$instance);
        $points = array_values(array_filter($points, [$this, 'isValidPoint']));
        $html = '';

        if ($series === [] || $points === []) {
            return '';
        }

        $html = '<div class="rrze-msm-trend-chart" id="' . esc_attr($id) . '">';
        $html .= '<div class="rrze-msm-trend-chart-toolbar">';
        $html .= $this->renderLegend($series);
        $html .= '<div class="rrze-msm-trend-chart-actions" hidden>'
            . '<div class="rrze-msm-toggle-group" role="group" aria-label="' . esc_attr__('Display', 'rrze-multisite-manager') . '">'
            . '<button type="button" aria-pressed="true" data-rrze-msm-trend-view="chart">' . esc_html__('Chart', 'rrze-multisite-manager') . '</button>'
            . '<button type="button" aria-pressed="false" data-rrze-msm-trend-view="table">' . esc_html__('Table', 'rrze-multisite-manager') . '</button>'
            . '</div>'
            . '<button type="button" class="rrze-msm-trend-export" data-rrze-msm-trend-export aria-label="' . esc_attr__('Download values as CSV file (for Excel)', 'rrze-multisite-manager') . '">'
            . '<span class="dashicons dashicons-download" aria-hidden="true"></span>' . esc_html__('CSV', 'rrze-multisite-manager') . '</button>'
            . '<span class="screen-reader-text" aria-live="polite" data-rrze-msm-trend-status></span>'
            . '</div>';
        $html .= '</div>';
        $html .= '<div class="rrze-msm-trend-chart-plot" data-rrze-msm-trend-chart="' . esc_attr((string)wp_json_encode($this->getChartData($series, $points, $format, $title, (string)($args['export_name'] ?? '')))) . '" hidden></div>';
        $html .= $this->renderTable($series, $points, $format, $title);
        $html .= '</div>';

        return $html;
    }

    /** @param mixed $point */
    public function isValidPoint($point): bool {
        return is_array($point) && (int)($point['timestamp'] ?? 0) > 0 && is_array($point['values'] ?? null);
    }

    /**
     * Everything the script needs to draw the chart; all texts are already
     * translated and formatted.
     *
     * @return array<string, mixed>
     */
    public function getChartData(array $series, array $points, string $format, string $title, string $exportName = ''): array {
        $layout = Config::METRICS_HISTORY_CHART_LAYOUT;
        $scale = $this->getScale($series, $points, $format, (int)$layout['grid_lines']);
        $ticks = [];
        $line = 0;
        $item = [];
        $point = [];
        $values = [];
        $labels = [];
        $value = null;
        $data = [
            'layout' => $layout,
            'max' => $scale['max'],
            'ticks' => [],
            'series' => [],
            'points' => [],
            'end_labels' => count($series) <= 4,
            'i18n' => [
                'chart' => sprintf(
                    /* translators: %s: chart title. */
                    __('Line chart: %s. All values are in the table view.', 'rrze-multisite-manager'),
                    $title
                ),
                'plot' => __('Go through the values with the arrow keys', 'rrze-multisite-manager'),
                'csv_done' => __('CSV file created.', 'rrze-multisite-manager'),
            ],
            'csv' => $this->getCsvSettings($series, $format, $exportName),
        ];

        for ($line = 0; $line <= $scale['lines']; $line++) {
            $ticks[] = [
                'value' => $line * $scale['step'],
                'label' => $this->formatTick((int)round($line * $scale['step']), $format),
            ];
        }

        $data['ticks'] = $ticks;

        foreach ($series as $item) {
            $data['series'][] = [
                'key' => (string)$item['key'],
                'label' => (string)$item['label'],
                'color' => $this->getColor((string)($item['color']['light'] ?? '')),
                'dark' => $this->getColor((string)($item['color']['dark'] ?? ($item['color']['light'] ?? ''))),
            ];
        }

        foreach ($points as $point) {
            $values = [];
            $labels = [];

            foreach ($series as $item) {
                $value = $point['values'][$item['key']] ?? null;
                $values[$item['key']] = is_int($value) ? $value : null;
                $labels[$item['key']] = is_int($value) ? $this->formatValue($value, $format) : '–';
            }

            $data['points'][] = [
                'time' => (int)$point['timestamp'],
                'date' => $this->formatDate((int)$point['timestamp']),
                'iso' => (string)wp_date('Y-m-d', (int)$point['timestamp']),
                // Short date for the x axis, so more labels fit; tooltip and table keep the site date format.
                'axis' => (string)wp_date(
                    /* translators: Short date format (PHP date()) of the trend chart axis, e.g. "d.m.Y" for 30.10.2026. */
                    _x('m/d/Y', 'trend chart axis date', 'rrze-multisite-manager'),
                    (int)$point['timestamp']
                ),
                'values' => $values,
                'labels' => $labels,
            ];
        }

        return $data;
    }

    /**
     * File name and column heads of the CSV export. Values stay raw integers
     * (bytes, counts), so a spreadsheet can calculate with them; the unit is
     * named in the column head.
     *
     * @return array{filename: string, headers: array<int, string>}
     */
    public function getCsvSettings(array $series, string $format, string $exportName): array {
        $name = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($exportName)), '-');
        $headers = [__('Date', 'rrze-multisite-manager')];
        $item = [];

        foreach ($series as $item) {
            $headers[] = $format === 'bytes'
                ? sprintf(
                    /* translators: %s: line label, e.g. "Database". */
                    __('%s (bytes)', 'rrze-multisite-manager'),
                    (string)$item['label']
                )
                : (string)$item['label'];
        }

        return [
            'filename' => ($name !== '' ? $name : 'trend-chart') . '-' . wp_date('Y-m-d') . '.csv',
            'headers' => $headers,
        ];
    }

    /**
     * Upper end of the y axis and its step: a round number above the largest
     * value. Byte values use binary units (1, 2, 5, 10, 20, 50 … of KB, MB,
     * GB), so the axis labels of size_format() are exact.
     *
     * @return array{max: float, step: float, lines: int}
     */
    public function getScale(array $series, array $points, string $format, int $lines): array {
        $max = 0;
        $point = [];
        $item = [];
        $rough = 0.0;
        $unit = 1.0;
        $step = 1.0;
        $multiplier = 1;
        $base = $format === 'bytes' ? 1024 : 10;
        $multipliers = $format === 'bytes' ? [1, 2, 5, 10, 20, 50, 100, 200, 500, 1024] : [1, 2, 5, 10];

        $lines = max(1, $lines);

        foreach ($points as $point) {
            foreach ($series as $item) {
                $value = $point['values'][$item['key']] ?? null;

                if (is_int($value) && $value > $max) {
                    $max = $value;
                }
            }
        }

        if ($max <= 0) {
            return ['max' => (float)$lines, 'step' => 1.0, 'lines' => $lines];
        }

        $rough = $max / $lines;
        $unit = $base ** floor(log($rough, $base));

        foreach ($multipliers as $multiplier) {
            if ($multiplier * $unit >= $rough) {
                $step = $multiplier * $unit;
                break;
            }
        }

        if ($format === 'count') {
            $step = max(1.0, ceil($step));
        }

        return ['max' => $step * $lines, 'step' => $step, 'lines' => $lines];
    }

    public function formatValue(?int $value, string $format): string {
        if ($value === null) {
            return __('No value', 'rrze-multisite-manager');
        }

        return $format === 'bytes' ? size_format($value, $value >= 1073741824 ? 1 : 0) : number_format_i18n($value);
    }

    /**
     * Axis label: byte steps are whole binary units (see getScale()), so they
     * need no decimal places ("10 GB" instead of "10,0 GB").
     */
    public function formatTick(int $value, string $format): string {
        $unit = 1;

        if ($format !== 'bytes') {
            return number_format_i18n($value);
        }

        while ($unit < 1099511627776 && $value >= $unit * 1024) {
            $unit *= 1024;
        }

        return size_format($value, $value % $unit === 0 ? 0 : 1);
    }

    protected function formatDate(int $timestamp): string {
        return (string)wp_date((string)get_option('date_format'), $timestamp);
    }

    /** Line keys and names; the colours follow the light and the dark mode. */
    protected function renderLegend(array $series): string {
        $html = '<ul class="rrze-msm-trend-chart-legend" aria-label="' . esc_attr__('Legend', 'rrze-multisite-manager') . '">';
        $item = [];

        foreach ($series as $item) {
            $html .= '<li><span class="rrze-msm-trend-chart-key rrze-msm-trend-series" style="' . esc_attr($this->getColorStyle($item)) . '" aria-hidden="true"></span>'
                . esc_html((string)$item['label']) . '</li>';
        }

        return $html . '</ul>';
    }

    /** All values, newest first; shown by the toggle and without JavaScript. */
    protected function renderTable(array $series, array $points, string $format, string $title): string {
        $html = '<div class="rrze-msm-trend-chart-table">';
        $item = [];
        $point = [];

        $html .= '<table class="widefat striped rrze-msm-table"><caption class="screen-reader-text">' . esc_html($title) . '</caption><thead><tr><th scope="col">' . esc_html__('Date', 'rrze-multisite-manager') . '</th>';

        foreach ($series as $item) {
            $html .= '<th scope="col" class="rrze-msm-col-numeric">' . esc_html((string)$item['label']) . '</th>';
        }

        $html .= '</tr></thead><tbody>';

        foreach (array_reverse($points) as $point) {
            $html .= '<tr><th scope="row">' . esc_html($this->formatDate((int)$point['timestamp'])) . '</th>';

            foreach ($series as $item) {
                $value = $point['values'][$item['key']] ?? null;
                $html .= '<td class="rrze-msm-col-numeric">' . esc_html(is_int($value) ? $this->formatValue($value, $format) : '–') . '</td>';
            }

            $html .= '</tr>';
        }

        return $html . '</tbody></table></div>';
    }

    /** CSS custom properties of a line; the stylesheet picks light or dark. */
    protected function getColorStyle(array $item): string {
        $light = $this->getColor((string)($item['color']['light'] ?? ''));
        $dark = $this->getColor((string)($item['color']['dark'] ?? ($item['color']['light'] ?? '')));

        return '--rrze-msm-series:' . $light . ';--rrze-msm-series-dark:' . $dark;
    }

    /** Only six-digit hex colours from Config; anything else follows the text colour. */
    protected function getColor(string $color): string {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1 ? $color : 'currentColor';
    }
}
