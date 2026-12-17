<?php
/**
 * Regression for the system storage measurement and its widget.
 * - SystemStorageScanService sorts files of a temporary WordPress-like tree
 *   into core, plugins, themes, logs and other wp-content files, skips the
 *   upload directory and symbolic links, and continues an interrupted scan
 *   from the stored directory stack.
 * - SystemStorageUsageWidget builds the chart rows: categories by size with
 *   fixed colours, uploads from the per-website sum, other data on the volume
 *   and free space last; without a volume size only the measured files.
 * Run: php tests/Standalone/system-storage-usage.php
 */
declare(strict_types=1);

if (!defined('ABSPATH')) {
    if (PHP_SAPI !== 'cli') {
        exit;
    }
}

if (defined('ABSPATH')) {
    throw new RuntimeException('Run this test in a separate PHP process, outside WordPress.');
}

$root = sys_get_temp_dir() . '/rrze-msm-system-storage-' . getmypid();
define('ABSPATH', $root . '/');
define('WP_CONTENT_DIR', $root . '/wp-content');
define('WP_PLUGIN_DIR', $root . '/wp-content/plugins');
define('WPMU_PLUGIN_DIR', $root . '/wp-content/mu-plugins');
// phpcs:ignore PluginCheck.CodeAnalysis.PHPErrorReporting.DefineWP_DEBUG_LOG -- Stub constant for an isolated CLI test, never loaded by WordPress.
define('WP_DEBUG_LOG', sys_get_temp_dir() . '/rrze-msm-external-debug-' . getmypid() . '.log');
define('DAY_IN_SECONDS', 86400);

spl_autoload_register(static function (string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';

    if (str_starts_with($class, $prefix)) {
        $path = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($path)) {
            require_once $path;
        }
    }
});

$GLOBALS['wp_theme_directories'] = [$root . '/wp-content/themes'];

function is_multisite() {
    return false;
}

function wp_upload_dir($time = null, $createDir = true) {
    return ['basedir' => WP_CONTENT_DIR . '/uploads'];
}

function __($text, $domain = '') {
    return $text;
}

function _n($single, $plural, $number, $domain = '') {
    return $number === 1 ? $single : $plural;
}

function size_format($bytes) {
    return (string)$bytes . ' B';
}

function number_format_i18n($number, $decimals = 0) {
    return number_format((float)$number, $decimals, ',', '.');
}

function get_option($name) {
    return $name === 'date_format' ? 'd.m.Y' : 'H:i';
}

function wp_date($format, $timestamp) {
    return gmdate('d.m.Y H:i', (int)$timestamp);
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . "\n");
        exit(1);
    }
}

function put(string $path, int $bytes): void {
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0777, true);
    }

    file_put_contents($path, str_repeat('x', $bytes));
}

function removeTree(string $path): void {
    if (is_link($path) || is_file($path)) {
        unlink($path);
        return;
    }

    if (!is_dir($path)) {
        return;
    }

    foreach (array_diff((array)scandir($path), ['.', '..']) as $entry) {
        removeTree($path . '/' . $entry);
    }

    rmdir($path);
}

put($root . '/index.php', 10);
put($root . '/wp-includes/version.php', 100);
put($root . '/wp-admin/admin.php', 50);
put($root . '/debug.log', 3);
put($root . '/wp-content/index.php', 1);
put($root . '/wp-content/debug.log', 7);
put($root . '/wp-content/plugins/a/a.php', 200);
put($root . '/wp-content/plugins/a/logs/run.log', 20);
put($root . '/wp-content/themes/t/style.css', 300);
put($root . '/wp-content/mu-plugins/m.php', 5);
put($root . '/wp-content/languages/de_DE.mo', 40);
put($root . '/wp-content/log/app/2026.txt', 9);
put($root . '/wp-content/uploads/2026/big.jpg', 5000);
put($root . '/wp-content/uploads/sites/2/a.jpg', 5000);
put($root . '/wp-content/blogs.dir/2/files/b.jpg', 5000);
put(WP_DEBUG_LOG, 11);
symlink($root . '/wp-content/uploads', $root . '/wp-content/plugins/linked-uploads');

class TestSystemStorageScan extends RRZE\MultisiteManager\Metrics\SystemStorageScanService {
    public function layout(): array {
        return $this->getLayout();
    }

    public function initial(array $layout): array {
        return $this->createInitialState($layout);
    }
}

try {
    $scan = new TestSystemStorageScan();
    $state = $scan->initial($scan->layout());

    // A zero budget visits no directory: the state must survive unchanged.
    $paused = $scan->step($state, 0.0);
    check(empty($paused['complete']) && count($paused['stack']) === 1 && $paused['file_count'] === 0, 'An exhausted budget must keep the stack for the next step.');

    // Continue step by step through a serialised state, as Cron does.
    $steps = 0;
    $state = $paused;

    while (empty($state['complete']) && $steps < 100) {
        $state = unserialize(serialize($scan->step($state, 0.000001)));
        $steps++;
    }

    $totals = $state['totals'];
    check(!empty($state['complete']) && $steps > 1, 'The scan must finish over several resumed steps.');
    check($totals['core'] === 160, 'Core must contain the installation directory without wp-content: ' . $totals['core']);
    check($totals['plugins'] === 200, 'Plugins: ' . $totals['plugins']);
    check($totals['themes'] === 300, 'Themes: ' . $totals['themes']);
    check($totals['logs'] === 3 + 7 + 20 + 9 + 11, 'Logs (file patterns, log directory, external WP_DEBUG_LOG): ' . $totals['logs']);
    check($totals['content_other'] === 1 + 5 + 40, 'Other WordPress files: ' . $totals['content_other']);
    check($state['file_count'] === 12, 'Uploads, blogs.dir and symbolic links must be skipped: ' . $state['file_count']);
} finally {
    removeTree($root);
    @unlink(WP_DEBUG_LOG);
}

// Widget rows
$widget = (new ReflectionClass(RRZE\MultisiteManager\Widgets\SystemStorageUsageWidget::class))->newInstanceWithoutConstructor();
$build = new ReflectionMethod($widget, 'buildChart');
$usage = [
    'result' => [
        'generated_at' => 1764500000,
        'started_at' => 1764499940,
        'active_seconds' => 4.25,
        'file_count' => 1234,
        'unreadable_count' => 0,
        'totals' => ['core' => 100, 'plugins' => 300, 'themes' => 50, 'logs' => 20, 'content_other' => 30],
    ],
    'is_running' => false,
    'volume_total_bytes' => 2000,
    'volume_free_bytes' => 800,
    'uploads_on_same_volume' => true,
];
$network = ['total_used_bytes' => 500, 'unknown_site_count' => 0];
$chart = $build->invoke($widget, $usage, $network);
$labels = array_column($chart['items'], 'label');
check($labels === ['Uploads', 'Plugins', 'Other data on the storage volume', 'WordPress core', 'Themes', 'Other WordPress files', 'Log files', 'Free storage'], 'Rows must run from large to small with free storage last: ' . implode(', ', $labels));
check(array_sum(array_column($chart['items'], 'value')) === 2000, 'The chart must add up to the volume.');
check($chart['items'][2]['value'] === 200 && $chart['items'][7]['value'] === 800, 'Other data and free space are wrong.');
$colors = array_column($chart['items'], 'color', 'label');
check($colors['WordPress core'] === '#2a78d6' && $colors['Plugins'] === '#c25d00' && $colors['Uploads'] === '#e87ba4', 'Colours must follow the category, not the rank.');
check($colors['Free storage'] === '#d0d5dd' && $colors['Other data on the storage volume'] === '#98a2b3', 'Free storage must use the grey of the network widget.');
check(count(array_unique($colors)) === 8, 'Every row needs its own colour.');
check($chart['summary_label'] === '1200 B of 2000 B used (60%)', 'Summary: ' . $chart['summary_label']);
check($chart['notes'] === [], 'Without special cases there is no note above the chart: ' . implode(' ', $chart['notes']));
$templateData = (new ReflectionMethod($widget, 'getTemplateData'))->invoke($widget, ['system_storage_usage' => $usage, 'network_storage_usage' => $network]);
check($templateData['mode_note'] === '' && $templateData['footer_note'] === '', 'Without overbooking the widget shows no line below the chart.');

// Unknown websites and an unknown volume.
$chart = $build->invoke($widget, array_merge($usage, ['volume_total_bytes' => null, 'volume_free_bytes' => null]), ['total_used_bytes' => 500, 'unknown_site_count' => 2]);
check(!in_array('Free storage', array_column($chart['items'], 'label'), true), 'Without a volume size there is no free space row.');
check($chart['summary_label'] === 'WordPress files: 1000 B', 'Summary without volume: ' . $chart['summary_label']);
check(str_contains(implode(' ', $chart['notes']), 'The uploads of 2 websites are not included yet.'), 'Unknown websites must be named.');

// Uploads on another volume: no free space, no other data.
$chart = $build->invoke($widget, array_merge($usage, ['uploads_on_same_volume' => false]), $network);
check(!in_array('Free storage', array_column($chart['items'], 'label'), true) && str_contains(implode(' ', $chart['notes']), 'different storage volume'), 'Uploads on another volume must be explained.');

// Overbooked quotas: note below the system chart, marked as warning.
$overrun = new ReflectionMethod($widget, 'getQuotaOverrunNote');
check($overrun->invoke($widget, $usage, ['total_max_bytes' => 66, 'volume_total_bytes' => 42]) === 'The assigned quota (66 B) exceeds the available storage space on the system (42 B).', 'The overbooking note is wrong.');
check($overrun->invoke($widget, $usage, ['total_max_bytes' => 3000]) === 'The assigned quota (3000 B) exceeds the available storage space on the system (2000 B).', 'Without the upload volume the installation volume is used.');
check($overrun->invoke($widget, $usage, ['total_max_bytes' => 40, 'volume_total_bytes' => 42]) === '', 'Without overbooking there is no note.');
check($overrun->invoke($widget, $usage, ['total_max_bytes' => 66, 'volume_total_bytes' => 42, 'has_unlimited_site' => true]) === '', 'With unlimited websites there is no note.');
$systemData = (new ReflectionMethod($widget, 'getTemplateData'))->invoke($widget, ['system_storage_usage' => $usage, 'network_storage_usage' => ['total_used_bytes' => 500, 'total_max_bytes' => 66, 'volume_total_bytes' => 42]]);
check($systemData['footer_note_is_warning'] === true && str_starts_with($systemData['footer_note'], 'The assigned quota'), 'The system widget must show the note as a warning.');

// No measurement yet.
check($build->invoke($widget, ['result' => [], 'is_running' => true], $network)['items'] === [], 'Without a result there are no rows.');

echo "PASS: system storage scan sorts core, plugins, themes, logs and other files, skips uploads and links, resumes; widget rows add up to the volume.\n";
