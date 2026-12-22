<?php

namespace RRZE\MultisiteManager\Support;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * Markup of the design-system building blocks shared by the dashboard widgets
 * and the pages that use the widget look outside the dashboard (storage
 * analysis): stat tiles, notices and ranked bars. All values are escaped here.
 */
class WidgetMarkup {
    /**
     * Key figures as stat tiles, after the StatTile of the RRZE WordPress
     * Design System without trend and sparkline. Tile: label, value, optional
     * detail line and optional key class (small status colour before the
     * label). Numeric values are formatted with number_format_i18n().
     *
     * @param array<int, array<string, mixed>> $tiles
     */
    public static function statTiles(array $tiles): string {
        $html = '';
        $tile = [];
        $value = '';
        $keyClass = '';

        foreach ($tiles as $tile) {
            if (!is_array($tile)) {
                continue;
            }

            $value = $tile['value'] ?? '';
            $value = is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))
                ? number_format_i18n((int)$value)
                : (string)$value;
            $keyClass = sanitize_html_class((string)($tile['key_class'] ?? ''));
            $html .= '<li class="rrze-msm-stat-tile">'
                . '<span class="rrze-msm-stat-label">'
                . ($keyClass !== '' ? '<span class="rrze-msm-stat-key ' . esc_attr($keyClass) . '" aria-hidden="true"></span>' : '')
                . esc_html((string)($tile['label'] ?? '')) . '</span>'
                . '<span class="rrze-msm-stat-value">' . esc_html($value) . '</span>'
                . (trim((string)($tile['detail'] ?? '')) !== '' ? '<span class="rrze-msm-stat-detail">' . esc_html((string)$tile['detail']) . '</span>' : '')
                . '</li>';
        }

        return $html === '' ? '' : '<ul class="rrze-msm-stat-tiles">' . $html . '</ul>';
    }

    /**
     * Message in the style of the Notice of the RRZE WordPress Design System.
     * Status: info (default), success, warning, error. Warnings and errors
     * start with a hidden "Warning:" / "Error:", so the status is not conveyed
     * by colour alone. Optional action: one link (url, label) below the text.
     *
     * @param array{url?: string, label?: string} $action
     */
    /**
     * Markup documented for extension widgets (doc/extension-api.md, "Markup
     * of widget content"); keep both in step.
     */
    public static function notice(string $message, string $status = 'info', array $action = []): string {
        $status = in_array($status, ['info', 'success', 'warning', 'error'], true) ? $status : 'info';
        $prefixes = [
            'warning' => __('Warning:', 'rrze-multisite-manager'),
            'error' => __('Error:', 'rrze-multisite-manager'),
        ];
        $url = (string)($action['url'] ?? '');
        $label = (string)($action['label'] ?? '');

        if (trim($message) === '') {
            return '';
        }

        return '<div class="rrze-msm-notice is-' . esc_attr($status) . '">'
            . '<div class="rrze-msm-notice-content"><p>'
            . (isset($prefixes[$status]) ? '<span class="screen-reader-text">' . esc_html($prefixes[$status]) . ' </span>' : '')
            . esc_html($message) . '</p></div>'
            . ($url !== '' && $label !== '' ? '<div class="rrze-msm-notice-actions"><a href="' . esc_url($url) . '">' . esc_html($label) . '</a></div>' : '')
            . '</div>';
    }

    /** Escaped email address as mailto link (plain escaped text if invalid). */
    public static function mailLink(string $email): string {
        $email = sanitize_email($email);

        if ($email === '') {
            return '';
        }

        return '<a href="' . esc_url('mailto:' . $email) . '">' . esc_html($email) . '</a>';
    }

    /**
     * Ranked horizontal bars (largest first, as given): label (optionally a
     * link), bar relative to the largest value, value label at the end of
     * the bar. Colours step by the share (Config::RANKED_BARS_SCALE).
     *
     * @param array<int, array{label: string, value: int|float, value_label: string, url?: string}> $rows
     */
    public static function rankedBars(array $rows, string $label): string {
        $max = 0.0;
        $row = [];
        $share = 0.0;
        $colors = [];
        $html = '';

        foreach ($rows as $row) {
            $max = max($max, (float)($row['value'] ?? 0));
        }

        foreach ($rows as $row) {
            $share = $max > 0 ? round((float)($row['value'] ?? 0) / $max, 4) : 0.0;
            $colors = self::barColors($share);
            $html .= '<li><span class="rrze-msm-ranked-bars-name">'
                . ((string)($row['url'] ?? '') !== ''
                    ? '<a href="' . esc_url((string)$row['url']) . '">' . esc_html((string)$row['label']) . '</a>'
                    : esc_html((string)$row['label']))
                . '</span><span class="rrze-msm-ranked-bars-lane">'
                . '<span class="rrze-msm-ranked-bars-bar rrze-msm-trend-series" style="' . esc_attr('--rrze-msm-bar-share:' . $share . ';--rrze-msm-series:' . $colors['color'] . ';--rrze-msm-series-dark:' . $colors['color_dark']) . '" aria-hidden="true"></span>'
                . '<span class="rrze-msm-ranked-bars-value">' . esc_html((string)($row['value_label'] ?? '')) . '</span>'
                . '</span></li>';
        }

        return $html === '' ? '' : '<div class="rrze-msm-ranked-bars-wrap"><ol class="rrze-msm-ranked-bars" aria-label="' . esc_attr($label) . '">' . $html . '</ol></div>';
    }

    /**
     * Segmented bars (design system SegmentedBar) with legend, kept for the
     * extension interface (Api::renderSegmentedBars()); the MSM itself uses
     * Presentation\StackedBarChart since 1.4.26-4. Row: label, url
     * (optional), share of the largest row (0–1), value_label, aria_label,
     * parts with value, color, color_dark and title. Legend: label, color,
     * color_dark.
     */
    public static function segmentedBars(array $rows, array $legend, string $label): string {
        $html = '';
        $legendHtml = '';
        $row = [];
        $part = [];
        $entry = [];
        $parts = '';

        foreach ($legend as $entry) {
            $legendHtml .= '<li><span class="rrze-msm-segmented-key rrze-msm-trend-series" style="' . esc_attr('--rrze-msm-series:' . (string)$entry['color'] . ';--rrze-msm-series-dark:' . (string)$entry['color_dark']) . '" aria-hidden="true"></span>' . esc_html((string)$entry['label']) . '</li>';
        }

        foreach ($rows as $row) {
            $parts = '';

            foreach ((array)$row['parts'] as $part) {
                $parts .= '<span class="rrze-msm-segmented-part rrze-msm-trend-series" style="' . esc_attr('flex:' . (int)$part['value'] . ' 1 0;--rrze-msm-series:' . (string)$part['color'] . ';--rrze-msm-series-dark:' . (string)$part['color_dark']) . '" title="' . esc_attr((string)$part['title']) . '"></span>';
            }

            $html .= '<li><span class="rrze-msm-ranked-bars-name">'
                . ((string)($row['url'] ?? '') !== ''
                    ? '<a href="' . esc_url((string)$row['url']) . '">' . esc_html((string)$row['label']) . '</a>'
                    : esc_html((string)$row['label']))
                . '</span><span class="rrze-msm-ranked-bars-lane">'
                . '<span class="rrze-msm-segmented-bar" style="' . esc_attr('--rrze-msm-bar-share:' . (float)$row['share']) . '" role="img" aria-label="' . esc_attr((string)$row['aria_label']) . '">' . $parts . '</span>'
                . '<span class="rrze-msm-ranked-bars-value">' . esc_html((string)($row['value_label'] ?? '')) . '</span>'
                . '</span></li>';
        }

        return $html === '' ? '' : '<ul class="rrze-msm-segmented-legend" aria-label="' . esc_attr__('Legend', 'rrze-multisite-manager') . '">' . $legendHtml . '</ul>'
            . '<div class="rrze-msm-ranked-bars-wrap"><ol class="rrze-msm-ranked-bars" aria-label="' . esc_attr($label) . '">' . $html . '</ol></div>';
    }

    /**
     * Colour step of a ranked bar: the first step of Config::RANKED_BARS_SCALE
     * whose minimum share the bar reaches.
     *
     * @return array{color: string, color_dark: string}
     */
    public static function barColors(float $share): array {
        $step = [];

        foreach (Config::RANKED_BARS_SCALE as $step) {
            if ($share >= (float)$step['min_share']) {
                break;
            }
        }

        return ['color' => (string)($step['color'] ?? ''), 'color_dark' => (string)($step['color_dark'] ?? '')];
    }
}
