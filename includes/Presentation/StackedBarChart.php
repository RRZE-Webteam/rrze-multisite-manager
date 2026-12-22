<?php

namespace RRZE\MultisiteManager\Presentation;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * Stacked bars after the StackedBarChart of the RRZE WordPress Design
 * System: several wholes, each split into parts, on one common axis.
 * Horizontal bars, length relative to the largest total, parts in fixed
 * order and colour, separated by a gap, sum at the end of the bar. Each part
 * is a target for hover and keyboard focus; the script (initStackedCharts)
 * shows a tooltip with part, value and share, and hides values in segments
 * that do not fit. Values stand in a segment only where it is wide enough
 * (Config::STACKED_BAR_LABEL_MIN_SHARE of the longest bar); all values are
 * in the table behind the toggle "Chart / Table". The chart is plain HTML,
 * so it is complete without JavaScript (then without toggle and tooltip).
 *
 * Used by Api::renderStackedBars() (extension interface 1.7.0).
 */
class StackedBarChart {
    protected static int $instance = 0;

    /**
     * @param array<int, array{key: string, label: string, color: string, color_dark?: string}> $series parts in fixed order
     * @param array<int, array{label: string, url?: string, total: int, total_label: string, values: array<string, array{value: int|null, label: string}>}> $rows in the order to show
     */
    public function render(array $series, array $rows, string $label): string {
        $id = 'rrze-msm-stacked-chart-' . (++self::$instance);
        $largest = 0;
        $row = [];

        if ($series === [] || $rows === []) {
            return '';
        }

        foreach ($rows as $row) {
            $largest = max($largest, (int)($row['total'] ?? 0));
        }

        return '<div class="rrze-msm-stacked-chart" id="' . esc_attr($id) . '">'
            . '<div class="rrze-msm-trend-chart-toolbar">'
            . $this->renderLegend($series)
            . '<div class="rrze-msm-trend-chart-actions" hidden>'
            . '<div class="rrze-msm-toggle-group" role="group" aria-label="' . esc_attr__('Display', 'rrze-multisite-manager') . '">'
            . '<button type="button" aria-pressed="true" data-rrze-msm-stacked-view="chart">' . esc_html__('Chart', 'rrze-multisite-manager') . '</button>'
            . '<button type="button" aria-pressed="false" data-rrze-msm-stacked-view="table">' . esc_html__('Table', 'rrze-multisite-manager') . '</button>'
            . '</div></div></div>'
            . '<div class="rrze-msm-stacked-plot">' . $this->renderBars($series, $rows, $largest, $label) . '</div>'
            . '<div class="rrze-msm-trend-chart-table rrze-msm-stacked-table" hidden>' . $this->renderTable($series, $rows, $label) . '</div>'
            . '</div>';
    }

    protected function renderLegend(array $series): string {
        $html = '<ul class="rrze-msm-segmented-legend rrze-msm-stacked-legend" aria-label="' . esc_attr__('Legend', 'rrze-multisite-manager') . '">';
        $item = [];

        foreach ($series as $item) {
            $html .= '<li><span class="rrze-msm-segmented-key rrze-msm-trend-series" style="' . esc_attr($this->getColorStyle($item)) . '" aria-hidden="true"></span>' . esc_html((string)$item['label']) . '</li>';
        }

        return $html . '</ul>';
    }

    protected function renderBars(array $series, array $rows, int $largest, string $label): string {
        $html = '';
        $row = [];
        $item = [];
        $parts = '';
        $total = 0;
        $value = null;
        $name = '';

        foreach ($rows as $row) {
            $parts = '';
            $total = max(0, (int)($row['total'] ?? 0));
            $name = (string)($row['label'] ?? '');

            foreach ($series as $item) {
                $value = $row['values'][$item['key']] ?? null;

                if (!is_array($value) || !is_int($value['value'] ?? null) || $value['value'] <= 0) {
                    continue;
                }

                $parts .= $this->renderPart($item, $value, $name, $total, $largest);
            }

            $html .= '<li><span class="rrze-msm-ranked-bars-name">'
                . ((string)($row['url'] ?? '') !== ''
                    ? '<a href="' . esc_url((string)$row['url']) . '">' . esc_html($name) . '</a>'
                    : esc_html($name))
                . '</span><span class="rrze-msm-ranked-bars-lane">'
                . '<span class="rrze-msm-stacked-bar" role="group" aria-label="' . esc_attr(sprintf(
                    /* translators: 1: name of the bar, 2: its total. */
                    __('%1$s: %2$s', 'rrze-multisite-manager'),
                    $name,
                    (string)($row['total_label'] ?? '')
                )) . '" style="' . esc_attr('--rrze-msm-bar-share:' . ($largest > 0 ? round($total / $largest, 4) : 0)) . '">' . $parts . '</span>'
                . '<span class="rrze-msm-ranked-bars-value" aria-hidden="true">' . esc_html((string)($row['total_label'] ?? '')) . '</span>'
                . '</span></li>';
        }

        return '<div class="rrze-msm-ranked-bars-wrap"><ol class="rrze-msm-ranked-bars rrze-msm-stacked-bars" aria-label="' . esc_attr($label) . '">' . $html . '</ol></div>';
    }

    /** One segment: focusable, accessible name with part, value and share. */
    protected function renderPart(array $item, array $value, string $name, int $total, int $largest): string {
        $share = $total > 0 ? $value['value'] / $total : 0;
        $shareLabel = number_format_i18n($share * 100, $share > 0 && $share < 0.01 ? 1 : 0) . ' %';
        $valueLabel = (string)($value['label'] ?? '');
        $showValue = $largest > 0 && $value['value'] / $largest >= Config::STACKED_BAR_LABEL_MIN_SHARE;

        return '<span class="rrze-msm-stacked-part rrze-msm-trend-series" tabindex="0" role="img"'
            . ' style="' . esc_attr('flex:' . $value['value'] . ' 1 0;' . $this->getColorStyle($item)) . '"'
            . ' aria-label="' . esc_attr(sprintf(
                /* translators: 1: name of the part, 2: its value, 3: its share of the bar. */
                __('%1$s: %2$s (%3$s)', 'rrze-multisite-manager'),
                (string)$item['label'],
                $valueLabel,
                $shareLabel
            )) . '"'
            . ' data-rrze-msm-tip-title="' . esc_attr($name) . '"'
            . ' data-rrze-msm-tip-name="' . esc_attr((string)$item['label']) . '"'
            . ' data-rrze-msm-tip-value="' . esc_attr($valueLabel) . '"'
            . ' data-rrze-msm-tip-share="' . esc_attr($shareLabel) . '">'
            . ($showValue ? '<span class="rrze-msm-stacked-part-value" aria-hidden="true">' . esc_html($valueLabel) . '</span>' : '')
            . '</span>';
    }

    /** All values; behind the toggle, and the reference without a chart. */
    protected function renderTable(array $series, array $rows, string $label): string {
        $html = '<table class="widefat striped rrze-msm-table"><caption class="screen-reader-text">' . esc_html($label) . '</caption><thead><tr><th scope="col">' . esc_html__('Name', 'rrze-multisite-manager') . '</th>';
        $item = [];
        $row = [];
        $value = null;

        foreach ($series as $item) {
            $html .= '<th scope="col" class="rrze-msm-col-numeric">' . esc_html((string)$item['label']) . '</th>';
        }

        $html .= '<th scope="col" class="rrze-msm-col-numeric">' . esc_html__('Total', 'rrze-multisite-manager') . '</th></tr></thead><tbody>';

        foreach ($rows as $row) {
            $html .= '<tr><th scope="row">' . esc_html((string)($row['label'] ?? '')) . '</th>';

            foreach ($series as $item) {
                $value = $row['values'][$item['key']] ?? null;
                $html .= '<td class="rrze-msm-col-numeric">' . esc_html(is_array($value) && is_int($value['value'] ?? null) ? (string)($value['label'] ?? '') : '–') . '</td>';
            }

            $html .= '<td class="rrze-msm-col-numeric">' . esc_html((string)($row['total_label'] ?? '')) . '</td></tr>';
        }

        return $html . '</tbody></table>';
    }

    /**
     * Series colour and the text colour of values in its segments: white on
     * dark colours, near black on light ones (design system SegmentedBar),
     * for the light and the dark mode.
     */
    protected function getColorStyle(array $item): string {
        $light = $this->getColor((string)($item['color'] ?? ''));
        $dark = $this->getColor((string)($item['color_dark'] ?? ($item['color'] ?? '')));

        return '--rrze-msm-series:' . $light . ';--rrze-msm-series-dark:' . $dark
            . ';--rrze-msm-series-text:' . self::textColor($light) . ';--rrze-msm-series-text-dark:' . self::textColor($dark);
    }

    /** Only six-digit hex colours; anything else follows the text colour. */
    protected function getColor(string $color): string {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1 ? $color : 'currentColor';
    }

    /** Text colour with the higher contrast (WCAG relative luminance). */
    public static function textColor(string $color): string {
        $channels = [];
        $luminance = 0.0;
        $index = 0;
        $channel = 0.0;

        if (preg_match('/^#([0-9a-fA-F]{2})([0-9a-fA-F]{2})([0-9a-fA-F]{2})$/', $color, $channels) !== 1) {
            return 'inherit';
        }

        foreach ([1 => 0.2126, 2 => 0.7152, 3 => 0.0722] as $index => $weight) {
            $channel = hexdec($channels[$index]) / 255;
            $channel = $channel <= 0.03928 ? $channel / 12.92 : (($channel + 0.055) / 1.055) ** 2.4;
            $luminance += $weight * $channel;
        }

        // Contrast with white (1.05 / (L + 0.05)) against near black #1e1e1e (L ≈ 0.0129).
        return 1.05 / ($luminance + 0.05) >= ($luminance + 0.05) / 0.0629 ? '#ffffff' : '#1e1e1e';
    }
}
