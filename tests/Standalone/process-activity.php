<?php
/**
 * Regression for the widgets "Running processes" and "Waiting processes":
 * which background processes count as running or waiting, how shared
 * batches are grouped, and that stale run rows and due events of running
 * analyses are not listed.
 * Run: php tests/Standalone/process-activity.php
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
define('ARRAY_A', 'ARRAY_A');
define('MINUTE_IN_SECONDS', 60);
define('HOUR_IN_SECONDS', 3600);
define('WEEK_IN_SECONDS', 604800);
define('DAY_IN_SECONDS', 86400);

$GLOBALS['site_options'] = [];
$GLOBALS['main_cron'] = [];
$GLOBALS['run_rows'] = [];
$GLOBALS['blog_options'] = [];

function __($text, $domain = 'default') {
    return $text;
}

function _n($single, $plural, $number, $domain = 'default') {
    return (int)$number === 1 ? $single : $plural;
}

function absint($value) {
    return abs((int)$value);
}

function apply_filters($hook, $value) {
    return $value;
}

function number_format_i18n($number) {
    return (string)$number;
}

function get_site_option($name, $default = false) {
    if ($name === 'rrze_multisite_manager_options' && isset($GLOBALS['config_options'])) {
        return $GLOBALS['config_options'];
    }

    return $GLOBALS['site_options'][$name] ?? $default;
}

function get_current_network_id() {
    return 1;
}

function get_main_site_id($networkId = null) {
    return 1;
}

function get_blog_option($siteId, $name, $default = false) {
    if ($name === 'cron' && (int)$siteId === 1) {
        return $GLOBALS['main_cron'];
    }

    return $GLOBALS['blog_options'][(int)$siteId][$name] ?? $default;
}

function get_blog_details($siteId) {
    return (object)['blogname' => 'Site ' . $siteId, 'domain' => 'example.org', 'path' => '/s' . $siteId . '/'];
}

function get_home_url($siteId, $path = '') {
    return 'https://example.org/s' . $siteId . $path;
}

function add_query_arg(array $args, string $url): string {
    return $url . '?' . http_build_query($args);
}

function admin_url($path = '') {
    return 'https://example.org/wp-admin/' . $path;
}

function untrailingslashit($value) {
    return rtrim((string)$value, '/');
}

final class RunsDb {
    public string $base_prefix = 'wp_';
    public string $last_error = '';
    public array $prepared = [];

    public function prepare(string $query, array $args): string {
        $this->prepared = $args;
        return $query;
    }

    public function get_results(string $query, string $output): array {
        return $GLOBALS['run_rows'];
    }
}
$GLOBALS['wpdb'] = new RunsDb();

spl_autoload_register(function (string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';
    if (str_starts_with($class, $prefix)) {
        $file = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }
}

/** Storage scheduler double: batch queues and running websites from arrays. */
final class StorageProbe extends RRZE\MultisiteManager\StorageAnalysisSchedulerService {
    public array $pending = [];
    public array $running = [];

    public function getPendingBatchSiteIds(string $mode): array {
        return $this->pending[$mode] ?? [];
    }

    public function isSiteRunMarkedRunning(int $siteId): bool {
        return in_array($siteId, $this->running, true);
    }

    public function getSiteAssignmentMode(int $siteId): string {
        return 'site';
    }
}

/** Shortcode/block scheduler double. */
final class ShortcodeProbe extends RRZE\MultisiteManager\ShortcodeBlockAnalysisSchedulerService {
    public array $pending = [];
    public array $running = [];

    public function getPendingBatchSiteIds(string $mode): array {
        return $this->pending[$mode] ?? [];
    }

    public function isSiteAnalysisRunning(int $siteId): bool {
        return in_array($siteId, $this->running, true);
    }

    public function getSiteAssignmentMode(int $siteId): string {
        return 'small-batch';
    }
}

/** Reduces rows to "kind|detail|target" for compact comparisons. */
function rowKeys(array $rows): array {
    $keys = [];

    foreach ($rows as $row) {
        $keys[] = $row['kind'] . '|' . $row['detail'] . '|' . $row['target'];
    }

    return $keys;
}

$config = (new ReflectionClass(RRZE\MultisiteManager\Config::class))->newInstanceWithoutConstructor();
(new ReflectionProperty($config, 'config'))->setValue($config, ['option_name' => 'rrze_multisite_manager_options', 'menu_settings' => ['monitoring_slug' => 'rrze-multisite-manager-monitoring']]);
$plugin = (new ReflectionClass(RRZE\MultisiteManager\Plugin::class))->newInstanceWithoutConstructor();
$storage = (new ReflectionClass(StorageProbe::class))->newInstanceWithoutConstructor();
$shortcodes = (new ReflectionClass(ShortcodeProbe::class))->newInstanceWithoutConstructor();
$now = time();

// Due events of the central network Cron.
$due = new RRZE\MultisiteManager\ProcessActivity\DueCronEvents([
    $now - 60 => [
        'rrze_msm_run_site_storage_analysis_medium_batch' => ['k1' => ['args' => []]],
        'rrze_msm_run_site_storage_analysis' => ['k2' => ['args' => [11, 'scheduled']], 'k3' => ['args' => [9, 'scheduled']]],
        'rrze_msm_run_shortcode_block_analysis_batch' => ['k4' => ['args' => ['medium-batch']]],
    ],
    $now + 600 => [
        'rrze_msm_run_site_storage_analysis_large_batch' => ['k5' => ['args' => []]],
    ],
    'version' => 2,
], $now);
check($due->has('rrze_msm_run_site_storage_analysis_medium_batch'), 'A past event is due.');
check(!$due->has('rrze_msm_run_site_storage_analysis_large_batch'), 'A future event is not due.');
check($due->hasWithFirstArg('rrze_msm_run_shortcode_block_analysis_batch', 'medium-batch'), 'The batch mode is read from the first argument.');
check(!$due->hasWithFirstArg('rrze_msm_run_shortcode_block_analysis_batch', 'small-batch'), 'Other batch modes are not due.');

// Storage: small batch runs site 5, sites 6 and 7 wait; site 9 runs individually;
// site 10 has a stale run row; site 11 is due individually.
$storage->pending = ['small-batch' => [5, 6, 7]];
$storage->running = [5, 9];
// Shortcode/block: large batch waits at its head (site 20 not running yet);
// site 22 runs; site 23 has a stale run row.
$shortcodes->pending = ['large-batch' => [20, 21]];
$shortcodes->running = [22];
$GLOBALS['run_rows'] = [
    ['blog_id' => '9', 'slot' => 'storage_base'],
    ['blog_id' => '9', 'slot' => 'storage_orphan'],
    ['blog_id' => '10', 'slot' => 'storage_metadata'],
    ['blog_id' => '5', 'slot' => 'storage_base'],
    ['blog_id' => '22', 'slot' => 'content'],
    ['blog_id' => '23', 'slot' => 'content'],
];
$activity = ['running' => [], 'waiting' => []];
(new RRZE\MultisiteManager\ProcessActivity\AnalysisActivity($config, $storage, $shortcodes, $due))->addTo($activity);

check(rowKeys($activity['running']) === [
    'Storage analysis|Small shared batch|Site 5',
    'Storage analysis|Individual schedule|Site 9',
    'Shortcode and block analysis|Small shared batch|Site 22',
], 'Running: batch head, individual run, shortcode run; no stale rows: ' . json_encode(rowKeys($activity['running'])));
check(rowKeys($activity['waiting']) === [
    'Storage analysis|Small shared batch|2 websites, next: Site 6',
    'Storage analysis|Medium shared batch|Start of the shared batch',
    'Storage analysis|Individual schedule|Site 11',
    'Shortcode and block analysis|Medium shared batch|Start of the shared batch',
    'Shortcode and block analysis|Large shared batch|2 websites, next: Site 20',
], 'Waiting: batch rest, due batches, due individual schedule; not the running site 9: ' . json_encode(rowKeys($activity['waiting'])));
check($activity['running'][0]['target_url'] === 'https://example.org/s5/', 'A website row links to the website.');
check($activity['waiting'][0]['target_url'] === '', 'A batch row has no link.');
$monitoring = 'https://example.org/wp-admin/admin.php?page=rrze-multisite-manager-monitoring&monitoring_tab=';
check($activity['running'][0]['kind_url'] === $monitoring . 'storage' && $activity['waiting'][0]['kind_url'] === $monitoring . 'storage', 'Storage rows link to the storage tab.');
check($activity['running'][2]['kind_url'] === $monitoring . 'shortcode-block' && $activity['waiting'][4]['kind_url'] === $monitoring . 'shortcode-block', 'Shortcode/block rows link to their tab.');
check(array_slice($GLOBALS['wpdb']->prepared, 2) === ['storage_base', 'storage_orphan', 'storage_metadata', 'content'], 'Only run rows of analyses are read, not the media index.');

// Capacity table: counts per group of the running rows and the limits.
check(array_column($activity['running'], 'group') === ['storage-batch', 'storage-site', 'shortcode-batch'], 'Running rows carry their capacity group: ' . json_encode(array_column($activity['running'], 'group')));
$capacityRows = $activity['running'];
$capacityRows[] = ['kind' => 'Dashboard metrics', 'group' => 'network'];
$capacity = (new RRZE\MultisiteManager\ProcessActivity\ProcessCapacity($config))->getRows($capacityRows, 6, 2);
check(array_column($capacity, 'running') === [2, 1, 1, 1, 0, 1], 'Current numbers per kind: ' . json_encode(array_column($capacity, 'running')));
check(array_column($capacity, 'limit') === ['3', '3 (one per shared batch)', '4', '3 (one per shared batch)', 'No limit of its own', '6 (each at most once)'], 'Limits per kind: ' . json_encode(array_column($capacity, 'limit')));
$GLOBALS['config_options']['monitoring_max_concurrent_workers'] = 7;
check((new RRZE\MultisiteManager\ProcessActivity\ProcessCapacity($config))->getRows([], 6, 0)[0]['limit'] === '7', 'The shared limit follows the setting.');

// A batch with only its running head left has no waiting row.
$storage->pending = ['small-batch' => [5]];
$activity = ['running' => [], 'waiting' => []];
(new RRZE\MultisiteManager\ProcessActivity\AnalysisActivity($config, $storage, $shortcodes, new RRZE\MultisiteManager\ProcessActivity\DueCronEvents([], $now)))->addTo($activity);
check(!in_array('Storage analysis|Small shared batch|2 websites, next: Site 6', rowKeys($activity['waiting']), true)
    && !str_contains(implode(',', rowKeys($activity['waiting'])), 'Storage analysis|Small shared batch'), 'The running head alone leaves no waiting row.');

// Network processes and the complete service.
check(RRZE\MultisiteManager\ProcessActivity\ProcessActivityService::getState(true, true) === 'running', 'A running process is not also waiting.');
check(RRZE\MultisiteManager\ProcessActivity\ProcessActivityService::getState(false, true) === 'waiting', 'A due process waits.');
check(RRZE\MultisiteManager\ProcessActivity\ProcessActivityService::getState(false, false) === '', 'An idle process is not listed.');

$storage->pending = [];
$storage->running = [];
$shortcodes->pending = [];
$shortcodes->running = [];
$GLOBALS['run_rows'] = [];
$GLOBALS['main_cron'] = [$now - 30 => ['rrze_msm_refresh_dashboard_metrics' => ['k' => ['args' => []]]]];
$GLOBALS['site_options'] = [
    'rrze_msm_plugin_theme_usage_metrics_state' => ['status' => 'running'],
    'rrze_msm_full_data_cleanup_state' => ['status' => 'waiting'],
    'rrze_msm_system_storage_scan_state' => ['started_at' => $now - 100],
];
$service = new RRZE\MultisiteManager\ProcessActivity\ProcessActivityService($plugin, $config, $storage, $shortcodes);
$activity = $service->getActivity();
check($activity['network_process_count'] === 6, 'Six network processes are known.');
check(rowKeys($activity['running']) === ['Plugin and theme usage||Network-wide', 'System storage scan||Network-wide'], 'Running network processes: ' . json_encode(rowKeys($activity['running'])));
check(rowKeys($activity['waiting']) === ['Complete data cleanup||Network-wide', 'Dashboard metrics||Network-wide'], 'Waiting network processes: ' . json_encode(rowKeys($activity['waiting'])));
check($activity['running'][0]['kind_url'] === $monitoring . 'network' && $activity['running'][1]['kind_url'] === '', 'Network processes link to the network tab; the system storage scan has no tab.');
check($activity['waiting'][0]['kind_url'] === $monitoring . 'tools', 'The complete data cleanup links to the tools tab.');
$GLOBALS['site_options'] = [];
check($service->getActivity() === $activity, 'Both widgets share one reading per request.');

// The real queue readers of both schedulers.
$realStorage = (new ReflectionClass(RRZE\MultisiteManager\StorageAnalysisSchedulerService::class))->newInstanceWithoutConstructor();
$realShortcodes = (new ReflectionClass(RRZE\MultisiteManager\ShortcodeBlockAnalysisSchedulerService::class))->newInstanceWithoutConstructor();
$GLOBALS['site_options'] = [
    'rrze_msm_storage_analysis_small_batch_queue' => ['site_ids' => [4, 5, 6, 7], 'position' => 1, 'current_site_id' => 5],
    'rrze_msm_storage_analysis_medium_batch_queue' => ['site_ids' => [8, 9], 'position' => 2, 'current_site_id' => 0],
    'rrze_msm_shortcode_block_analysis_batch_site_ids' => [30, 31, 32],
    'rrze_msm_shortcode_block_analysis_batch_offset' => 1,
    'rrze_msm_shortcode_block_analysis_medium_batch_site_ids' => [40, 41],
    'rrze_msm_shortcode_block_analysis_large_batch_site_ids' => [50, 51],
];
$GLOBALS['blog_options'] = [
    5 => ['rrze_msm_storage_analysis_scheduler_status' => ['is_running' => true]],
    50 => ['rrze_msm_shortcode_block_analysis_status' => ['status' => 'running']],
];
check($realStorage->getPendingBatchSiteIds('small-batch') === [5, 6, 7], 'Storage: the queue from the current position on.');
check($realStorage->getPendingBatchSiteIds('medium-batch') === [], 'Storage: a finished queue has nothing pending.');
check($realStorage->isSiteRunMarkedRunning(5) && !$realStorage->isSiteRunMarkedRunning(6), 'Storage: the stored run status decides.');
check($realShortcodes->getPendingBatchSiteIds('small-batch') === [31, 32], 'Shortcodes: the pass from the stored offset on.');
check($realShortcodes->getPendingBatchSiteIds('medium-batch') === [], 'Shortcodes: offset 0 without a running first website is no started pass.');
check($realShortcodes->getPendingBatchSiteIds('large-batch') === [50, 51], 'Shortcodes: offset 0 with a running first website is a started pass.');
$GLOBALS['site_options']['rrze_msm_shortcode_block_analysis_stopped_batches'] = ['small-batch' => true];
check($realShortcodes->getPendingBatchSiteIds('small-batch') === [], 'Shortcodes: a stopped batch has nothing pending.');
check($realShortcodes->isSiteAnalysisRunning(50) && !$realShortcodes->isSiteAnalysisRunning(51), 'Shortcodes: the stored status decides.');

echo "PASS: running and waiting processes: batches grouped, stale run rows and running analyses not listed as waiting, network processes.\n";
