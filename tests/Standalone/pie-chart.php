<?php
/**
 * Regression for the pie charts (Widgets::renderPieChart(), PieChart of the
 * RRZE WordPress Design System, variant "pie"):
 * - ring segments in order (inner radius 60 %), start at 12 o'clock, one
 *   whole ring for a single part;
 * - share inside a slice only from 8 %, text colour by contrast;
 * - legend with key, name, value, share; total and label in the centre;
 * - widgets keep their own colours and number of slices (no limit to
 *   four series colours, decision of the user); status colours stay;
 * - small parts become a visible grey "Other" row; names are escaped;
 * - chart widgets name their content type "chart" for the view management;
 *   the title itself has no "(chart)" (since 11.12.2026).
 * Run: php tests/Standalone/pie-chart.php
 */
declare(strict_types=1);

// Standalone CLI code: no direct web access, never inside a WordPress request.
if (!defined('ABSPATH')) {
    if (PHP_SAPI !== 'cli') {
        exit;
    }
} else {
    exit(1);
}

define('ABSPATH', __DIR__ . '/');

spl_autoload_register(static function (string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';

    if (str_starts_with($class, $prefix)) {
        $path = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($path)) {
            require_once $path;
        }
    }
});

function _x($text, $context, $domain = '') {
    return $text;
}

function __($text, $domain = '') {
    return $text;
}

function esc_html($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES);
}

function esc_url($url) {
    return str_replace('&', '&#038;', (string)$url);
}

function esc_attr($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES);
}

function esc_attr__($text, $domain = '') {
    return htmlspecialchars((string)$text, ENT_QUOTES);
}

function number_format_i18n($number, $decimals = 0) {
    return number_format((float)$number, (int)$decimals, ',', '.');
}

function _nx($single, $plural, $number, $context, $domain = '') {
    return $number == 1 ? $single : $plural;
}

function sanitize_key($key) {
    return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string)$key));
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }
}

use RRZE\MultisiteManager\Config;

$config = (new ReflectionClass(Config::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(Config::class, 'config'))->setValue($config, ['constants' => ['site_status_colors' => ['archived' => '#ffc107']]]);
$widget = (new ReflectionClass(RRZE\MultisiteManager\Widgets\ThemeUsageWidget::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(RRZE\MultisiteManager\Widgets\Widgets::class, 'config'))->setValue($widget, $config);

// 1. Six categories keep their own six colours, none is combined.
$html = $widget->renderPieChart([
    ['label' => 'FAU <Elemental>', 'value' => 50, 'value_label' => '50 websites', 'accent' => 'theme-1'],
    ['label' => 'RRZE 2019', 'value' => 20, 'accent' => 'theme-2'],
    ['label' => 'Twenty', 'value' => 12, 'accent' => 'theme-3'],
    ['label' => 'Fourth', 'value' => 8, 'accent' => 'theme-4'],
    ['label' => 'Fifth', 'value' => 6, 'accent' => 'theme-5'],
    ['label' => 'Sixth', 'value' => 4, 'accent' => 'theme-6'],
], 'empty', ['aggregate_small_items' => false]);

check(substr_count($html, 'class="rrze-msm-pie-slice ') === 6, 'all six categories drawn');
check(count(array_unique(preg_match_all('/--rrze-msm-series:(#[0-9a-f]{6});/i', $html, $m) ? $m[1] : [])) === 6, 'six distinct colours');
check(str_contains($html, '--rrze-msm-series:#2a78d6;--rrze-msm-series-dark:#338ced;') && str_contains($html, '--rrze-msm-series:#008300;--rrze-msm-series-dark:#0aac23;'), 'older theme-N accents take the category slots by position, light and dark');
check(str_contains($html, 'FAU &lt;Elemental&gt;') && !str_contains($html, 'FAU <Elemental>'), 'names escaped');
check(str_contains($html, '>50 websites<'), 'value label in legend');
check(str_contains($html, '<path d="M96 2A94 94 0 0 1 '), 'first segment starts at 12 o\'clock, clockwise, under half');
check(preg_match('/<path d="M96 2A94 94 0 0 1 [0-9.]+ [0-9.]+L[0-9.]+ [0-9.]+A56\\.4 56\\.4 0 0 0 96 39\\.6Z"/', $html) === 1, 'segment closes along the inner radius (60 %)');
check(str_contains($html, '<span class="rrze-msm-pie-center-value">100</span><span class="rrze-msm-pie-center-title">Total</span>'), 'centre shows the sum when the widget gives none');
check(substr_count($html, 'class="rrze-msm-pie-slice-label') === 4, 'shares inside only from 8 % (50, 20, 12, 8)');
check(str_contains($html, '--rrze-msm-ink:#ffffff;'), 'light ink on dark slices');
check(str_contains($html, 'role="img" aria-label="FAU &lt;Elemental&gt;: 50 websites, 50 %"'), 'slice is named with value and share');

// Categories take the slots of Config::CATEGORY_CHART_COLORS by position and
// are never cycled: the ninth and tenth join "Other".
$ten = [];
for ($i = 1; $i <= 10; $i++) {
    $ten[] = ['label' => 'Theme ' . $i, 'value' => 20 - $i, 'accent' => 'category'];
}
$tenHtml = $widget->renderPieChart($ten, 'empty', ['aggregate_small_items' => false]);
$tenColours = array_values(array_unique(preg_match_all('/--rrze-msm-series:(#[0-9a-f]{6});/i', $tenHtml, $m) ? $m[1] : []));
check(count($tenColours) === 9 && array_slice($tenColours, 0, 8) === Config::CATEGORY_CHART_COLORS['light'] && $tenColours[8] === '#949494', 'eight category colours in order, then grey Other: ' . implode(',', $tenColours));
check(preg_match('/<li data-pie-index="8">.*?>Other<.*?>21</s', $tenHtml) === 1, 'Other sums the ninth and tenth category (11 + 10)');

$foldedTen = $widget->renderPieChart(array_merge($ten, [['label' => 'Tiny', 'value' => 1, 'accent' => 'category']]), 'empty');
check(substr_count($foldedTen, '>Other<') === 1, 'overflow joins an existing Other row instead of adding a second one');

$editor = $widget->renderPieChart([
    ['label' => 'Classic Editor', 'value' => 70, 'accent' => 'series-2'],
    ['label' => 'Block Editor', 'value' => 30, 'accent' => 'series-1'],
], 'empty', ['aggregate_small_items' => false]);
check(preg_match('/--rrze-msm-series:#eb6834;.*?--rrze-msm-series:#2a78d6;/s', $editor) === 1, 'series-N keeps its slot whatever the order (entity, not rank)');

// Monitoring ring charts: batches as blue scale, individual aqua, none red;
// every row its own colour, the same order in both widgets.
foreach (['StorageAnalysisMonitoringWidget', 'ShortcodeBlockMonitoringWidget'] as $class) {
    $monitoring = (new ReflectionClass('RRZE\\MultisiteManager\\Widgets\\' . $class))->newInstanceWithoutConstructor();
    $rows = (new ReflectionMethod($monitoring, 'getAssignmentChartItems'))->invoke($monitoring, ['small-batch' => 4, 'medium-batch' => 9, 'large-batch' => 2, 'site' => 1, 'unassigned' => 3], 'None');
    check(array_column($rows, 'value') === [4, 9, 2, 1, 3], $class . ': rows small, medium, large, individual, none');
    check(count(array_unique(array_column($rows, 'color'))) === 5 && count(array_unique(array_column($rows, 'color_dark'))) === 5, $class . ': five distinct colours in light and dark');
    check(array_column($rows, 'color') === array_column(array_values(Config::MONITORING_ASSIGNMENT_COLORS), 'light'), $class . ': colours from Config');
}

// Small parts (up to 5 %) become one visible grey "Other" row by default.
$folded = $widget->renderPieChart([['label' => 'A', 'value' => 90, 'accent' => 'theme-1'], ['label' => 'B', 'value' => 6, 'accent' => 'theme-2'], ['label' => 'C', 'value' => 2, 'accent' => 'theme-3'], ['label' => 'D', 'value' => 2, 'accent' => 'theme-4']], 'empty');
check(substr_count($folded, 'class="rrze-msm-pie-slice ') === 3 && preg_match('/<li data-pie-index="2">.*?>Other<.*?>4<.*?>4 %</s', $folded) === 1 && str_contains($folded, '--rrze-msm-series:#949494;'), 'other row visible, grey, summed');

$small = $widget->renderPieChart([['label' => 'Big', 'value' => 93], ['label' => 'Small', 'value' => 7]], 'empty', ['aggregate_small_items' => false]);
check(substr_count($small, 'class="rrze-msm-pie-slice-label') === 1 && str_contains($small, '>93 %</span>'), 'no share inside a slice below 8 %');
check(str_contains($folded, '--rrze-msm-ink:#1e1e1e;') && str_contains($folded, '--rrze-msm-ink:#ffffff;'), 'ink by contrast (dark on grey, white on dark blue)');

$counted = $widget->renderPieChart([['label' => 'A', 'value' => 90], ['label' => 'B', 'value' => 3], ['label' => 'C', 'value' => 3], ['label' => 'D', 'value' => 2], ['label' => 'E', 'value' => 1], ['label' => 'F', 'value' => 1]], 'empty', ['aggregate_small_items' => false, 'website_counts' => true]);
check(str_contains($counted, '>90 websites<') && str_contains($counted, '>2 websites<'), 'website counts on all rows including other');

// 2. Status colours stay, single part is a whole ring, centre from the widget.
$html = $widget->renderPieChart([
    ['label' => 'Archived', 'value' => 3, 'status_key' => 'archived'],
], 'empty', ['center_title' => 'Active websites', 'center_value' => '3']);
check(str_contains($html, 'fill-rule="evenodd"') && str_contains($html, 'M96 2A94 94 0 1 1 96 190') && str_contains($html, 'M96 39.6A56.4 56.4 0 1 0 96 152.4'), 'single part drawn as whole ring with hole');
check(str_contains($html, '--rrze-msm-series:#ffc107;'), 'status colour kept');
check(str_contains($html, '<span class="rrze-msm-pie-center-value">3</span><span class="rrze-msm-pie-center-title">Active websites</span>') && !str_contains($html, 'rrze-msm-pie-total'), 'centre with total and label, no total row');

// 3. Empty data.
check($widget->renderPieChart([], 'No data') === '<div class="rrze-msm-notice is-info"><div class="rrze-msm-notice-content"><p>No data</p></div></div>', 'empty message as info notice');
check(str_contains($widget->renderPieChart([], 'Broken', ['empty_status' => 'error']), 'is-error'), 'empty status is passed on');

// 4. Notices (design system Notice).
$notice = $widget->renderNotice('Total <incomplete>', 'warning', ['url' => 'https://example.org/?a=1&b=2', 'label' => 'Open']);
check(str_contains($notice, 'class="rrze-msm-notice is-warning"') && str_contains($notice, '<span class="screen-reader-text">Warning: </span>Total &lt;incomplete&gt;') && str_contains($notice, '<div class="rrze-msm-notice-actions"><a href="https://example.org/?a=1&#038;b=2">Open</a></div>'), 'warning notice: hidden prefix, escaped text, action link: ' . $notice);
check(str_contains($widget->renderNotice('x', 'error'), 'Error: ') && !str_contains($widget->renderNotice('x', 'success'), 'screen-reader-text'), 'error has a hidden prefix, success none');
check(str_contains($widget->renderNotice('x', 'evil"onload'), 'is-info') && $widget->renderNotice('  ') === '', 'unknown status falls back to info; empty text gives nothing');

// 4. Titles.
foreach (['StatusWidget', 'OperationalStatusWidget', 'NetworkStorageUsageWidget', 'SystemStorageUsageWidget', 'StorageAnalysisMonitoringWidget', 'ShortcodeBlockMonitoringWidget', 'ThemeUsageWidget', 'EditorUsageWidget', 'PluginUsageDistributionWidget'] as $class) {
    $instance = (new ReflectionClass('RRZE\\MultisiteManager\\Widgets\\' . $class))->newInstanceWithoutConstructor();
    check(!str_contains($instance->getTitle(), '(chart)') && !str_contains($instance->getTitle(), ':') && $instance->getContentType() === 'chart', $class . ': plain title, content type chart: ' . $instance->getTitle());
}
check(RRZE\MultisiteManager\Widgets\Widgets::getContentTypeLabel('chart') === 'Chart' && RRZE\MultisiteManager\Widgets\Widgets::getContentTypeLabel('table') === 'Table' && RRZE\MultisiteManager\Widgets\Widgets::getContentTypeLabel('figures') === 'Key figures' && RRZE\MultisiteManager\Widgets\Widgets::getContentTypeLabel('') === '', 'content type labels');

echo 'PASS: pie charts: slices, labels, legend, own colours, other row, status colours, titles.' . PHP_EOL;
