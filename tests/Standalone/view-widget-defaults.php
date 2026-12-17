<?php
/**
 * Regression for ViewManager::addNewWidgetsToStoredSystemViews():
 * - version 3 adds both trend charts once to the saved Websites and
 *   Monitoring views, after their anchor widget;
 * - installations at version 2 do not get the monitoring widgets again;
 * - after the addition, a removed trend chart stays removed;
 * - the Default view no longer lists the trend charts.
 * Run: php tests/Standalone/view-widget-defaults.php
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
require_once dirname(__DIR__, 2) . '/includes/Config.php';
require_once dirname(__DIR__, 2) . '/includes/ViewManager.php';
require_once dirname(__DIR__, 2) . '/includes/Extension/Registry.php';

$GLOBALS['site_options'] = [];

function get_site_option($name, $default = false) {
    return $GLOBALS['site_options'][$name] ?? $default;
}

function update_site_option($name, $value) {
    $GLOBALS['site_options'][$name] = $value;

    return true;
}

// No subplugin views in this test (Extension\Registry::getViews()).
function apply_filters($hook, $value) {
    return $value;
}

function __($text, $domain = '') {
    return $text;
}

function sanitize_key($key) {
    return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string)$key));
}

function sanitize_text_field($text) {
    return trim((string)$text);
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }
}

$available = ['summary', 'website_status', 'status', 'system_storage_usage', 'website_status_history', 'storage_history', 'storage_analysis_monitoring', 'shortcode_block_monitoring', 'site_overview', 'problem_sites'];
$versionOption = 'rrze_multisite_manager_monitoring_widget_defaults_version';
$viewsOption = 'rrze_multisite_manager_dashboard_views';
$manager = new RRZE\MultisiteManager\ViewManager();

// 1. Installation at version 2 with saved views.
$GLOBALS['site_options'] = [
    $versionOption => 2,
    $viewsOption => [
        'default' => ['widgets' => ['summary', 'website_status']],
        'websites' => ['widgets' => ['summary', 'website_status', 'site_overview']],
        'monitoring' => ['widgets' => ['summary', 'system_storage_usage', 'problem_sites']],
    ],
];
$views = $manager->getViews($available);
check($views['websites']['widgets'] === ['summary', 'website_status', 'website_status_history', 'storage_history', 'site_overview'], 'Websites gets both trend charts after website_status: ' . json_encode($views['websites']['widgets']));
check($views['monitoring']['widgets'] === ['summary', 'system_storage_usage', 'website_status_history', 'storage_history', 'problem_sites'], 'Monitoring gets both trend charts after system_storage_usage: ' . json_encode($views['monitoring']['widgets']));
check(!in_array('storage_analysis_monitoring', $views['websites']['widgets'], true), 'Version 2 additions are not applied again.');
check($views['default']['widgets'] === ['summary', 'website_status'], 'The saved Default view stays unchanged.');
check($GLOBALS['site_options'][$versionOption] === 10 && $GLOBALS['site_options'][$viewsOption]['monitoring']['widgets'] === $views['monitoring']['widgets'], 'Version and views are saved.');

// 2. Removing a trend chart afterwards is permanent.
$GLOBALS['site_options'][$viewsOption]['monitoring']['widgets'] = ['summary', 'system_storage_usage', 'problem_sites'];
$views = $manager->getViews($available);
check(!in_array('storage_history', $views['monitoring']['widgets'], true), 'A removed trend chart is not added again.');

// 3. Fresh installation (version 0) with a saved Websites view gets both versions; without anchor, widgets are appended.
$GLOBALS['site_options'] = [
    $viewsOption => ['websites' => ['widgets' => ['summary']]],
];
$views = $manager->getViews($available);
check($views['websites']['widgets'] === ['summary', 'storage_analysis_monitoring', 'shortcode_block_monitoring', 'website_status_history', 'storage_history'], 'Version 0 applies versions 2 and 3: ' . json_encode($views['websites']['widgets']));

// 4. Defaults of views that were never saved.
$GLOBALS['site_options'] = [];
$views = $manager->getViews($available);
check(!in_array('website_status_history', $views['default']['widgets'], true) && !in_array('storage_history', $views['default']['widgets'], true), 'The Default view does not list the trend charts.');
check(in_array('storage_history', $views['websites']['widgets'], true) && in_array('website_status_history', $views['monitoring']['widgets'], true), 'Websites and Monitoring list both trend charts by default.');

// 5. Version 4: plugin key figures in front of the plugin overview of a
// saved Plugins view; without the overview at the start.
$pluginIds = ['plugin_key_figures', 'plugin_usage', 'inactive_plugins'];
$GLOBALS['site_options'] = [
    $versionOption => 3,
    $viewsOption => ['plugins' => ['widgets' => ['inactive_plugins', 'plugin_usage']]],
];
$views = $manager->getViews($pluginIds);
check($views['plugins']['widgets'] === ['inactive_plugins', 'plugin_key_figures', 'plugin_usage'], 'Plugin key figures before the plugin overview: ' . json_encode($views['plugins']['widgets']));
$GLOBALS['site_options'] = [
    $versionOption => 3,
    $viewsOption => ['plugins' => ['widgets' => ['inactive_plugins']]],
];
$views = $manager->getViews($pluginIds);
check($views['plugins']['widgets'] === ['plugin_key_figures', 'inactive_plugins'], 'Without the overview the key figures come first: ' . json_encode($views['plugins']['widgets']));

// 6. Version 5: the three charts after the PHP-FPM pool of a saved
// System environment view.
$systemIds = ['multisite_configuration', 'database_configuration', 'php_fpm_pool', 'system_storage_usage', 'operational_status', 'storage_history'];
$GLOBALS['site_options'] = [
    $versionOption => 4,
    $viewsOption => ['system_environment' => ['widgets' => ['multisite_configuration', 'php_fpm_pool', 'database_configuration']]],
];
$views = $manager->getViews($systemIds);
check($views['system_environment']['widgets'] === ['multisite_configuration', 'php_fpm_pool', 'system_storage_usage', 'operational_status', 'storage_history', 'database_configuration'], 'Charts after the PHP-FPM pool: ' . json_encode($views['system_environment']['widgets']));
check(!isset($views['system_environment']['widths']['storage_history']), 'Storage development keeps its 33 % default in the saved System environment view.');
$GLOBALS['site_options'] = [
    $versionOption => 4,
    $viewsOption => ['system_environment' => ['widgets' => ['storage_history'], 'widths' => ['storage_history' => 'full']]],
];
$views = $manager->getViews($systemIds);
check(($views['system_environment']['widths']['storage_history'] ?? '') === 'full', 'A stored view width is not overwritten.');

// 7. Version 7: the 50 % of version 5 is removed, a changed width stays.
$GLOBALS['site_options'] = [
    $versionOption => 6,
    $viewsOption => ['system_environment' => ['widgets' => ['storage_history'], 'widths' => ['storage_history' => 'half']]],
];
$views = $manager->getViews($systemIds);
check(!isset($views['system_environment']['widths']['storage_history']), 'The 50 % set by version 5 is removed.');
$GLOBALS['site_options'] = [
    $versionOption => 6,
    $viewsOption => ['system_environment' => ['widgets' => ['storage_history'], 'widths' => ['storage_history' => 'full']]],
];
$views = $manager->getViews($systemIds);
check(($views['system_environment']['widths']['storage_history'] ?? '') === 'full', 'A width chosen by the administrator stays.');

// 8. Version 8: the three ranked bar widgets follow the network storage chart.
$rankedAvailable = ['summary', 'network_storage_usage', 'top_storage_sites', 'top_pages_sites', 'top_posts_sites', 'top_content_sites', 'problem_sites'];
$GLOBALS['site_options'] = [
    $versionOption => 7,
    $viewsOption => ['websites' => ['widgets' => ['summary', 'network_storage_usage', 'problem_sites']]],
];
$views = $manager->getViews($rankedAvailable);
check($views['websites']['widgets'] === ['summary', 'network_storage_usage', 'top_storage_sites', 'top_pages_sites', 'top_posts_sites', 'top_content_sites', 'problem_sites'], 'Websites gets the ranked bars after the network storage chart: ' . json_encode($views['websites']['widgets']));

// 10. Version 10: running and waiting processes at the top of a saved Monitoring view.
$processAvailable = ['summary', 'running_processes', 'waiting_processes', 'problem_sites'];
$GLOBALS['site_options'] = [
    $versionOption => 9,
    $viewsOption => ['monitoring' => ['widgets' => ['summary', 'problem_sites']]],
];
$views = $manager->getViews($processAvailable);
check($views['monitoring']['widgets'] === ['running_processes', 'waiting_processes', 'summary', 'problem_sites'], 'Monitoring gets both process widgets in front of the summary: ' . json_encode($views['monitoring']['widgets']));
$views = $manager->getViews($processAvailable);
check($views['monitoring']['widgets'] === ['running_processes', 'waiting_processes', 'summary', 'problem_sites'], 'Version 10 is applied only once.');
$GLOBALS['site_options'] = [];
$views = $manager->getViews($processAvailable);
check(array_slice($views['monitoring']['widgets'], 0, 2) === ['running_processes', 'waiting_processes'], 'The default Monitoring view starts with both process widgets.');

echo "PASS: plugin key figures (version 4) and system environment charts (version 5) added once to saved views.\n";
echo "PASS: trend charts added once to saved Websites and Monitoring views, removal stays, Default view without trend charts.\n";
