<?php
/**
 * Regression: deleting a website must not query its dropped tables.
 * Both analysis schedulers clean up on wp_uninitialize_site before
 * WordPress drops the tables (core callback at priority 10). The test
 * replays that hook order and fails on any access to the site after the drop.
 * Run: php tests/Standalone/site-deletion-cleanup.php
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

foreach (['MINUTE_IN_SECONDS' => 60, 'HOUR_IN_SECONDS' => 3600, 'DAY_IN_SECONDS' => 86400, 'WEEK_IN_SECONDS' => 604800, 'MONTH_IN_SECONDS' => 2592000, 'YEAR_IN_SECONDS' => 31536000] as $constant => $value) {
    define($constant, $value);
}

spl_autoload_register(function (string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';
    if (str_starts_with($class, $prefix)) {
        $file = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

const DELETED_SITE = 16;

final class WP_Site {
    public $blog_id = '0';
    public $domain = 'deleted.example.test';
    public $path = '/';
}

$GLOBALS['test_hooks'] = [];
$GLOBALS['test_site_options'] = [];
$GLOBALS['test_dropped'] = [];
$GLOBALS['test_errors'] = [];
$GLOBALS['test_blog_stack'] = [1];

function test_touch_site(int $siteId, string $what): void {
    if (isset($GLOBALS['test_dropped'][$siteId])) {
        $GLOBALS['test_errors'][] = $what . ' on dropped site ' . $siteId;
    }
}

function __($text, $domain = 'default') {
    return $text;
}

function absint($value) {
    return abs((int)$value);
}

function do_action($hook, ...$args) {
    $GLOBALS['test_actions'][] = $hook;
    if ($hook === 'rrze.log.info' && ($args[0] ?? '') === 'RRZE-MSM: Website deleted') {
        $GLOBALS['test_logged'][] = $args;
    }
}

function add_action($hook, $callback, $priority = 10, $args = 1) {
    $GLOBALS['test_hooks'][$hook][] = [$priority, $callback];
    return true;
}

function add_filter($hook, $callback, $priority = 10, $args = 1) {
    return add_action($hook, $callback, $priority, $args);
}

function get_site_option($name, $default = false) {
    return $GLOBALS['test_site_options'][$name] ?? $default;
}

function update_site_option($name, $value) {
    $GLOBALS['test_site_options'][$name] = $value;
    return true;
}

function delete_site_option($name) {
    unset($GLOBALS['test_site_options'][$name]);
    return true;
}

function get_current_blog_id() {
    return (int)end($GLOBALS['test_blog_stack']);
}

function switch_to_blog($siteId) {
    test_touch_site((int)$siteId, 'switch_to_blog');
    $GLOBALS['test_blog_stack'][] = (int)$siteId;
    return true;
}

function restore_current_blog() {
    array_pop($GLOBALS['test_blog_stack']);
    return true;
}

function get_main_site_id($networkId = null) {
    return 1;
}

function get_current_network_id() {
    return 1;
}

function wp_next_scheduled($hook, $args = []) {
    test_touch_site(get_current_blog_id(), 'wp_next_scheduled');
    return false;
}

function wp_clear_scheduled_hook($hook, $args = []) {
    test_touch_site(get_current_blog_id(), 'wp_clear_scheduled_hook');
    return 0;
}

function wp_unschedule_event($timestamp, $hook, $args = []) {
    test_touch_site(get_current_blog_id(), 'wp_unschedule_event');
    return true;
}

function get_blog_option($siteId, $name, $default = false) {
    test_touch_site((int)$siteId, 'get_blog_option ' . $name);
    return $name === 'home' ? 'https://deleted.example.test/' : $default;
}

function wp_get_current_user() {
    $user = new stdClass();
    $user->ID = 7;
    $user->user_login = 'netadmin';
    return $user;
}

function update_blog_option($siteId, $name, $value) {
    test_touch_site((int)$siteId, 'update_blog_option ' . $name);
    return true;
}

final class TestStorageAnalysisService extends RRZE\MultisiteManager\Metrics\StorageAnalysisService {
    public array $cleared = [];

    public function __construct() {
    }

    public function clearProcessStates(int $siteId): void {
        test_touch_site($siteId, 'clearProcessStates');
        $this->cleared[] = $siteId;
    }
}

final class TestStorageScheduler extends RRZE\MultisiteManager\StorageAnalysisSchedulerService {
    protected function acquireNetworkRunSlotsLock(): bool {
        return true;
    }

    protected function releaseNetworkRunSlotsLock(): void {
    }
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output, not HTML.
        throw new RuntimeException($message);
    }
}

$GLOBALS['test_logged'] = [];
$deletionLog = new RRZE\MultisiteManager\SiteDeletionLog();
$deletionLog->onLoaded();
$config = new RRZE\MultisiteManager\Config();
$storageService = new TestStorageAnalysisService();
(new TestStorageScheduler($storageService, $config))->onLoaded();
(new RRZE\MultisiteManager\ShortcodeBlockAnalysisSchedulerService($config))->onLoaded();

$GLOBALS['test_site_options'] = [
    'rrze_msm_storage_analysis_assignments' => [DELETED_SITE => 'site', 3 => 'site'],
    'rrze_msm_storage_analysis_continuation_queue' => [DELETED_SITE => ['phase' => 'base'], 3 => ['phase' => 'base']],
    'rrze_msm_shortcode_block_analysis_assignments' => [DELETED_SITE => 'small-batch', 3 => 'small-batch'],
    'rrze_msm_shortcode_block_analysis_batch_site_ids' => [DELETED_SITE, 3],
];

// Replay wp_delete_site(): core drops the tables in its own
// wp_uninitialize_site callback at priority 10.
$callbacks = $GLOBALS['test_hooks']['wp_uninitialize_site'] ?? [];
check(count($callbacks) === 3, 'Both schedulers and the deletion log must register on wp_uninitialize_site.');
$callbacks[] = [10, static function (): void {
    $GLOBALS['test_dropped'][DELETED_SITE] = true;
}];
usort($callbacks, static fn(array $a, array $b): int => $a[0] <=> $b[0]);

$site = new WP_Site();
$site->blog_id = (string)DELETED_SITE;
foreach ($callbacks as [$priority, $callback]) {
    $callback($site);
}
foreach ($GLOBALS['test_hooks']['wp_delete_site'] ?? [] as [$priority, $callback]) {
    $callback($site);
}

check($GLOBALS['test_errors'] === [], 'Cleanup touched the dropped site: ' . implode('; ', $GLOBALS['test_errors']));
check($storageService->cleared === [DELETED_SITE], 'Storage process states of the deleted site must be cleared.');
check(get_site_option('rrze_msm_storage_analysis_assignments') === [3 => 'site'], 'Storage assignment of the deleted site must be removed, others kept.');
check(array_keys((array)get_site_option('rrze_msm_storage_analysis_continuation_queue')) === [3], 'Continuation queue entry of the deleted site must be removed.');
check(get_site_option('rrze_msm_shortcode_block_analysis_assignments') === [3 => 'small-batch'], 'Shortcode/block assignment of the deleted site must be removed, others kept.');
check(get_site_option('rrze_msm_shortcode_block_analysis_batch_site_ids') === [3], 'Deleted site must leave the shortcode/block batch.');

// The delete handler must not call the schedulers after wpmu_delete_blog().
$source = (string)file_get_contents(dirname(__DIR__, 2) . '/includes/Dashboard.php');
$start = strpos($source, 'public function handleSitePermanentDelete');
$end = strpos($source, 'public function', $start + 10);
$handler = substr($source, $start, $end - $start);
$afterDelete = substr($handler, (int)strpos($handler, 'wpmu_delete_blog('));
check(!str_contains($afterDelete, 'deactivateSite(') && !str_contains($afterDelete, 'deactivateIneligibleSite('), 'The delete handler must not touch the site after wpmu_delete_blog().');

check($GLOBALS['test_logged'] === [[
    'RRZE-MSM: Website deleted',
    ['site_id' => DELETED_SITE, 'url' => 'https://deleted.example.test/', 'user_id' => 7, 'user_login' => 'netadmin'],
]], 'A deleted website must be logged once with ID, former URL and user.');

// A refresh run can publish a row of a website deleted meanwhile. Reading
// the dashboard data must drop it before any widget renders the row.
$GLOBALS['test_existing_sites'] = [1, 3];

function get_sites($args = []) {
    return array_values(array_intersect((array)($args['site__in'] ?? []), $GLOBALS['test_existing_sites']));
}


final class TestDashboardMetrics extends RRZE\MultisiteManager\Metrics\MetricsImplementationService {
    public array $cache = [];
    public array $refreshed = [];

    protected function getStoredDashboardCache(): array {
        return $this->cache;
    }

    public function refreshDashboardSiteStatus(int $siteId, int $statusUpdatedAt = 0): bool {
        $this->refreshed[] = $siteId;
        $this->cache['data']['site_overview'] = array_values(array_filter(
            $this->cache['data']['site_overview'],
            static fn(array $row): bool => (int)$row['id'] !== $siteId
        ));
        return true;
    }

    public function filter(array $cached): array {
        return $this->removeDeletedSitesFromDashboardCache($cached);
    }
}

$GLOBALS['test_actions'] = [];
$metrics = (new ReflectionClass(TestDashboardMetrics::class))->newInstanceWithoutConstructor();
$metrics->cache = ['data' => ['site_overview' => [['id' => 1], ['id' => DELETED_SITE], ['id' => 3]]]];
$filtered = $metrics->filter($metrics->cache);
check($metrics->refreshed === [DELETED_SITE], 'Only the deleted website must be removed from the dashboard cache.');
check(array_column($filtered['data']['site_overview'], 'id') === [1, 3], 'The returned dashboard data must no longer contain the deleted website.');
check($GLOBALS['test_actions'] === ['rrze.log.info'], 'Removing a deleted website must be logged once.');

$metrics->refreshed = [];
$GLOBALS['test_actions'] = [];
$unchanged = $metrics->filter($metrics->cache);
check($metrics->refreshed === [] && $GLOBALS['test_actions'] === [], 'A cache without deleted websites must stay untouched.');
check($unchanged === $metrics->cache, 'A cache without deleted websites must be returned unchanged.');

echo "OK site deletion cleanup\n";
