<?php
/**
 * Regression for task 1.2 / Arbeitsanweisung 9: the site table widgets and
 * the theme widgets build their lists from the cached website overview and
 * theme list themselves; the dashboard payload no longer needs the derived
 * keys, and the summary counts are not cut at the table limit.
 * Run: php tests/Standalone/widget-site-lists.php
 */
declare(strict_types=1);

// Standalone CLI code: no direct web access, never inside a WordPress request.
if (!defined('ABSPATH')) {
    if (PHP_SAPI !== 'cli') {
        exit;
    }
} else {
    throw new RuntimeException('Run this test in a separate PHP process, outside WordPress.');
}
define('ABSPATH', __DIR__ . '/');

spl_autoload_register(function (string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';
    if (str_starts_with($class, $prefix)) {
        $file = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

$GLOBALS['test_site_options'] = [];

function __($text, $domain = '') {
    return $text;
}

function _nx($single, $plural, $number, $context, $domain = '') {
    return $number == 1 ? $single : $plural;
}

function number_format_i18n($number, $decimals = 0) {
    return (string)$number;
}

function get_site_option($name, $default = false) {
    return $GLOBALS['test_site_options'][$name] ?? $default;
}

function admin_url($path = '') {
    return 'https://example.test/wp-admin/' . $path;
}

function add_query_arg($args, $url) {
    return $url . '?' . http_build_query($args);
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }
}

use RRZE\MultisiteManager\Config;

$config = (new ReflectionClass(Config::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(Config::class, 'config'))->setValue($config, ['option_name' => 'rrze-multisite-manager', 'constants' => [], 'menu_settings' => []]);

function templateData(string $class, array $dashboardData): array {
    global $config;
    $widget = (new ReflectionClass('RRZE\\MultisiteManager\\Widgets\\' . $class))->newInstanceWithoutConstructor();
    (new ReflectionProperty(RRZE\MultisiteManager\Widgets\Widgets::class, 'config'))->setValue($widget, $config);

    return (new ReflectionMethod($widget, 'getTemplateData'))->invoke($widget, $dashboardData);
}

$now = time();
$overview = [];
for ($id = 1; $id <= 120; $id++) {
    $overview[] = [
        'id' => $id,
        'name' => sprintf('Site %03d', $id),
        // Higher IDs registered earlier and changed longer ago.
        'registered_timestamp' => $now - ($id * 86400),
        'last_updated_timestamp' => $now - ($id * 7 * 86400),
        'is_spam' => $id % 2 === 0,
        'operational_status' => $id === 5 ? 'unreachable' : ($id === 6 ? 'provisioning' : 'healthy'),
        'operational_status_source' => 'auto',
        'operational_status_changed_at' => gmdate('Y-m-d H:i:s', $id === 5 ? $now - 60 : $now - 86400 * 30),
    ];
}
// Only the overview and the theme list; no derived keys.
$data = [
    'site_overview' => $overview,
    'site_table_default_limit' => 10,
    'themes' => [
        ['name' => 'Beta', 'stylesheet' => 'beta', 'site_count' => 3],
        ['name' => 'Alpha', 'stylesheet' => 'alpha', 'site_count' => 3],
        ['name' => 'Gamma', 'stylesheet' => 'gamma', 'site_count' => 9],
        ['name' => 'Unused', 'stylesheet' => 'unused', 'site_count' => 0],
    ],
];

// Blocked: flag filter, cut at the table limit.
$blocked = templateData('BlockedSitesWidget', $data)['sites'];
check(count($blocked) === 60 && $blocked[0]['id'] === 2, 'blocked websites from is_spam (60 of 120)');

// Recent: newest registration first, at most Config::SITE_TABLE_MAX_ROWS.
$recent = templateData('RecentSitesWidget', $data)['sites'];
check(count($recent) === Config::SITE_TABLE_MAX_ROWS && $recent[0]['id'] === 1 && $recent[99]['id'] === 100, 'recent websites newest first, cut at 100');

// Recently updated / inactive: by last change, highlight after the setting (default 6 months).
$updated = templateData('RecentlyUpdatedSitesWidget', $data)['sites'];
$inactive = templateData('InactiveSitesWidget', $data)['sites'];
check($updated[0]['id'] === 1 && $inactive[0]['id'] === 120, 'recently updated newest first, inactive oldest first');
check($updated[0]['highlight_inactive'] === false && $inactive[0]['highlight_inactive'] === true, 'inactivity highlight after 6 months by default');
$GLOBALS['test_site_options']['rrze-multisite-manager'] = ['dashboard_inactive_highlight_months' => 60];
check(templateData('InactiveSitesWidget', $data)['sites'][0]['highlight_inactive'] === false, 'inactivity highlight follows the dashboard setting');

// Problem websites and new monitoring alerts.
$problem = templateData('ProblemSitesWidget', $data)['sites'];
check(array_column($problem, 'id') === [5, 6], 'problem websites: unreachable and provisioning');
check(templateData('NewMonitoringAlertsWidget', $data)['sites'] === [], 'no alerts without a previous monitoring run');
$GLOBALS['test_site_options']['rrze_msm_monitoring_previous_run'] = gmdate('Y-m-d H:i:s', $now - 3600);
check(array_column(templateData('NewMonitoringAlertsWidget', $data)['sites'], 'id') === [5], 'alert only for an automatic problem status after the previous run');

// Theme usage: used themes largest first, equal counts by name; inactive themes.
$usage = templateData('ThemeUsageWidget', $data)['items'];
check(array_column($usage, 'label') === ['Gamma', 'Alpha', 'Beta'] && $usage[0]['accent'] === 'category', 'theme usage from the theme list');
$inactiveThemes = templateData('InactiveThemesWidget', $data)['items'];
check(array_column($inactiveThemes, 'stylesheet') === ['unused'] && str_contains($inactiveThemes[0]['details_url'], 'theme=unused'), 'inactive themes from the theme list');

// The payload without the derived keys is complete; summary counts are not cut at 100.
$metricsClass = new ReflectionClass(RRZE\MultisiteManager\Metrics\MetricsImplementationService::class);
$metrics = $metricsClass->newInstanceWithoutConstructor();
$complete = array_fill_keys(['summary', 'site_table_default_limit', 'status_distribution', 'operational_status_distribution', 'network_storage_usage', 'site_overview', 'archived_sites', 'deleted_sites', 'provisioning_sites', 'dns_missing_sites', 'unreachable_sites', 'themes', 'editor_usage', 'plugin_usage'], []);
check($metricsClass->getMethod('isCompleteDashboardData')->invoke($metrics, $complete) === true, 'payload without derived lists counts as complete');
$archived = array_fill(0, 150, ['is_archived' => true]);
$summary = $metricsClass->getMethod('refreshDashboardSummarySiteCounts')->invoke($metrics, [], array_merge($archived, $overview));
check($summary['archived_sites'] === 150 && $summary['spam_sites'] === 60 && $summary['total_sites'] === 270, 'summary counts all flagged websites, not only the first 100');

echo "PASS: widget site lists from the overview, complete payload, uncut summary counts\n";
