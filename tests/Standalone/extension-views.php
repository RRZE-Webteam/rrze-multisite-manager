<?php
/**
 * Regression for Extension\Views (interface 1.3.0, doc/extension-api.md):
 * - export() gives the saved views without internal fields, checked;
 * - replace() stores views of another network instead of the own ones,
 *   keeps the previous state as backup, checks the data again (slugs,
 *   labels, widget IDs, widths, limits) and keeps widgets that are not
 *   available here in the option, the dashboard skips them;
 * - a view of a subplugin counts the widgets of the local definition as
 *   known, so removed widgets are not added again;
 * - restoreBackup() brings the previous views back once.
 * Run: php tests/Standalone/extension-views.php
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

function rrzeMsmTestAutoload(string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';
    $path = '';

    if (str_starts_with($class, $prefix)) {
        $path = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($path)) {
            require_once $path;
        }
    }
}
spl_autoload_register('rrzeMsmTestAutoload');

$GLOBALS['test_filters'] = [];
$GLOBALS['test_options'] = [];

function __($text, $domain = 'default') {
    return $text;
}

function apply_filters($hook, $value) {
    return $GLOBALS['test_filters'][$hook] ?? $value;
}

function get_site_option($name, $default = false) {
    return $GLOBALS['test_options'][$name] ?? $default;
}

function update_site_option($name, $value) {
    $GLOBALS['test_options'][$name] = $value;
    return true;
}

function delete_site_option($name) {
    unset($GLOBALS['test_options'][$name]);
    return true;
}

function sanitize_text_field($text) {
    return trim(strip_tags((string)$text));
}

function sanitize_key($key) {
    return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)$key));
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output, not HTML.
        throw new RuntimeException($message);
    }
}

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Extension\Api;
use RRZE\MultisiteManager\Extension\Registry;
use RRZE\MultisiteManager\Extension\Views;
use RRZE\MultisiteManager\ViewManager;

$option = ViewManager::OPTION_KEY;
$GLOBALS['test_options']['rrze_multisite_manager_monitoring_widget_defaults_version'] = 999;
$GLOBALS['test_filters'][Registry::VIEWS_FILTER] = [['slug' => 'msm-network', 'label' => 'Network', 'widgets' => ['msm_network_status', 'msm_network_requests']]];
$available = ['summary', 'status', 'plugin_usage', 'msm_network_status', 'msm_network_requests'];
$own = [
    'default' => ['label' => 'Default', 'widgets' => ['summary', 'status'], 'widths' => ['summary' => 'full'], 'system' => true],
    'msm-network' => ['label' => 'Network', 'widgets' => ['msm_network_status', 'msm_network_requests'], 'widths' => [], 'system' => true, 'extension' => true, 'known_widgets' => ['msm_network_status', 'msm_network_requests']],
    'mine' => ['label' => 'Mine <b>here</b>', 'widgets' => ['plugin_usage'], 'widths' => [], 'system' => false],
];
$GLOBALS['test_options'][$option] = $own;
$views = new Views();

check(version_compare(Api::VERSION, '1.3.0', '>=') && (new Api((new ReflectionClass(Config::class))->newInstanceWithoutConstructor()))->getViews() instanceof Views, 'Interface 1.3.0 gives Views through Api::getViews().');
$export = $views->export();
check(array_keys($export) === ['default', 'msm-network', 'mine'] && $export['mine'] === ['label' => 'Mine here', 'system' => false, 'extension' => false, 'widgets' => ['plugin_usage'], 'widths' => []], 'export(): saved views, label as text.');
check($export['msm-network']['extension'] === true && !isset($export['msm-network']['known_widgets']), 'export(): views of subplugins marked, internal fields left out.');

// Views of another network.
$other = [
    'default' => ['label' => 'ignored', 'system' => true, 'widgets' => ['status', 'missing_widget', 'status', ['x']], 'widths' => ['status' => 'half', 'summary' => 'huge']],
    'msm-network' => ['label' => 'Network', 'system' => true, 'extension' => true, 'widgets' => ['msm_network_status'], 'widths' => []],
    'msm-other' => ['label' => 'Other', 'system' => true, 'extension' => true, 'widgets' => ['other_widget'], 'widths' => []],
    'Theirs <script>' => ['label' => '<script>x</script>Theirs', 'widgets' => ['plugin_usage'], 'widths' => ['plugin_usage' => 'third']],
    '' => ['label' => 'no slug', 'widgets' => []],
    'junk' => 'not a view',
];
check($views->replace($other), 'replace(): stored.');
$stored = $GLOBALS['test_options'][$option];
check(array_keys($stored) === ['default', 'msm-network', 'msm-other', 'theirsscript'] && $stored['theirsscript']['label'] === 'xTheirs', 'replace(): own views replaced, slugs and labels cleaned, invalid entries left out.');
check($stored['default']['widgets'] === ['status', 'missing_widget'] && $stored['default']['widths'] === ['status' => 'half'], 'replace(): duplicate and invalid widget IDs and unknown widths dropped, unknown widget kept.');
check($stored['msm-network']['known_widgets'] === ['msm_network_status', 'msm_network_requests'] && $stored['msm-other']['known_widgets'] === ['other_widget'], 'replace(): views of subplugins: known widgets from the local definition, otherwise from the data.');
check($GLOBALS['test_options'][Config::EXTENSION_VIEWS_BACKUP_OPTION]['views'] === $own && $views->getBackupTime() >= time() - 5, 'replace(): previous views kept as backup with time.');

$result = (new ViewManager())->getViews($available);
check($result['default']['widgets'] === ['status'] && $result['default']['widths'] === ['status' => 'half'], 'Dashboard: widget that is not available here skipped.');
check($result['msm-network']['widgets'] === ['msm_network_status'], 'Dashboard: widget removed by the other network not added again.');
check(!isset($result['mine']) && $result['theirsscript']['label'] === 'xTheirs' && !isset($result['msm-other']), 'Dashboard: own view gone, view of the other network shown, view of a subplugin missing here hidden.');

// Second replace: the backup holds the state just before.
$views->replace([]);
check($GLOBALS['test_options'][Config::EXTENSION_VIEWS_BACKUP_OPTION]['views'] === $stored && $GLOBALS['test_options'][$option] === [], 'replace(): one backup level, empty data means defaults.');
check($views->restoreBackup() && $GLOBALS['test_options'][$option] === $stored && $views->getBackupTime() === 0, 'restoreBackup(): previous views back, backup removed.');
check(!$views->restoreBackup(), 'restoreBackup(): nothing without a backup.');

// Limits.
$many = [];

for ($i = 0; $i < Config::EXTENSION_VIEWS_MAX + 5; $i++) {
    $many['view-' . $i] = ['label' => 'V' . $i, 'widgets' => array_map('strval', range(1, Config::EXTENSION_VIEW_WIDGETS_MAX + 5))];
}

$views->replace($many);
check(count($GLOBALS['test_options'][$option]) === Config::EXTENSION_VIEWS_MAX && count($GLOBALS['test_options'][$option]['view-0']['widgets']) === Config::EXTENSION_VIEW_WIDGETS_MAX, 'replace(): at most EXTENSION_VIEWS_MAX views and EXTENSION_VIEW_WIDGETS_MAX widgets each.');
check(str_starts_with(Config::EXTENSION_VIEWS_BACKUP_OPTION, 'rrze_multisite_manager_'), 'Backup option removed on uninstall by its prefix.');
check(str_contains((string)file_get_contents(dirname(__DIR__, 2) . '/doc/extension-api.md'), '## Dashboard views as data: `Views`'), 'Views is documented in doc/extension-api.md.');

echo "PASS: Extension\\Views exports, replaces and restores the saved views\n";
