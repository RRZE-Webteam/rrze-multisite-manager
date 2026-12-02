<?php
/**
 * Regression for the network storage usage widget.
 * - SiteSpaceUsageService prefers a completed storage analysis of a website
 *   that is still assigned to the analysis, otherwise
 *   reads WordPress' dirsize_cache, falls back to a time-limited
 *   get_dirsize() and honours pre_get_space_used.
 * - The dashboard aggregation sums this per-website value, not the storage
 *   value of the site overview, and counts websites without a value as unknown.
 * - The widget builds the chart rows (order, colours, free storage, grouping).
 * Run: php tests/Standalone/network-storage-usage.php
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
define('ABSPATH', __DIR__ . '/');
define('MB_IN_BYTES', 1048576);
define('WP_START_TIMESTAMP', microtime(true) - 100.0);

spl_autoload_register('rrzeMsmNetworkStorageUsageAutoload');

function rrzeMsmNetworkStorageUsageAutoload(string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';

    if (str_starts_with($class, $prefix)) {
        $path = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($path)) {
            require_once $path;
        }
    }
}

$GLOBALS['test_blog'] = 1;
$GLOBALS['test_blog_stack'] = [];
$GLOBALS['test_transients'] = [];
$GLOBALS['test_filter_value'] = false;
$GLOBALS['test_dirsize_calls'] = [];
$GLOBALS['test_dirsize_results'] = [];

function __($message, $domain = '') {
    return $message;
}

function number_format_i18n($number, $decimals = 0) {
    return number_format((float)$number, $decimals);
}

function _n($single, $plural, $number, $domain = '') {
    return $number === 1 ? $single : $plural;
}

function size_format($bytes) {
    return (string)$bytes . ' B';
}

function untrailingslashit($path) {
    return rtrim((string)$path, '/\\');
}

function switch_to_blog($siteId) {
    $GLOBALS['test_blog_stack'][] = $GLOBALS['test_blog'];
    $GLOBALS['test_blog'] = (int)$siteId;

    return true;
}

function restore_current_blog() {
    $GLOBALS['test_blog'] = (int)array_pop($GLOBALS['test_blog_stack']);

    return true;
}

function apply_filters($hook, $value) {
    return $hook === 'pre_get_space_used' ? $GLOBALS['test_filter_value'] : $value;
}

function wp_upload_dir($time = null, $createDir = true) {
    return ['basedir' => sys_get_temp_dir() . '/rrze-msm-site-' . $GLOBALS['test_blog']];
}

function get_transient($name) {
    return $GLOBALS['test_transients'][$GLOBALS['test_blog']][$name] ?? false;
}

function get_dirsize($directory, $maxExecutionTime = null) {
    $GLOBALS['test_dirsize_calls'][] = [$GLOBALS['test_blog'], $maxExecutionTime];

    return $GLOBALS['test_dirsize_results'][$GLOBALS['test_blog']] ?? null;
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . "\n");
        exit(1);
    }
}

// 1. SiteSpaceUsageService
class TestStorageAnalysisResults extends RRZE\MultisiteManager\Metrics\StorageAnalysisResultService {
    public array $meta = [];

    public function getMeta(int $siteId): array {
        return $this->meta[$siteId] ?? [];
    }
}

function rrzeMsmIsAssignedToStorageAnalysis(int $siteId): bool {
    return in_array($siteId, $GLOBALS['test_assigned_sites'], true);
}

$GLOBALS['test_assigned_sites'] = [5, 6];
$analysisResults = new TestStorageAnalysisResults();
$service = new RRZE\MultisiteManager\Metrics\SiteSpaceUsageService($analysisResults, 'rrzeMsmIsAssignedToStorageAnalysis');
$analysisResults->meta[5] = ['generated_at' => '2026-11-30 10:00:00', 'actual_bytes' => 123456];
$analysisResults->meta[6] = ['generated_at' => '', 'actual_bytes' => 999];
$GLOBALS['test_transients'][5]['dirsize_cache'] = [sys_get_temp_dir() . '/rrze-msm-site-5' => 1];

check($service->getSiteSpaceUsedBytes(5) === 123456, 'A completed storage analysis must take priority over WordPress.');
check($GLOBALS['test_dirsize_calls'] === [] && $GLOBALS['test_blog_stack'] === [], 'With an analysis value, WordPress must not be asked.');
check($service->getSiteSpaceUsedBytes(6) === 0, 'An unfinished analysis must not be used; WordPress counts the missing directory as 0.');

// A website removed from the analysis keeps its old result, which must be ignored.
$GLOBALS['test_assigned_sites'] = [];
check($service->getSiteSpaceUsedBytes(5) === 1, 'The old result of an unassigned website must be ignored in favour of WordPress.');
$serviceWithoutCheck = new RRZE\MultisiteManager\Metrics\SiteSpaceUsageService($analysisResults);
check($serviceWithoutCheck->getSiteSpaceUsedBytes(5) === 1, 'Without an assignment check, no analysis value may be used.');
$GLOBALS['test_assigned_sites'] = [5, 6];

$cachedDir = sys_get_temp_dir() . '/rrze-msm-site-2';
$scanDir = sys_get_temp_dir() . '/rrze-msm-site-3';
@mkdir($scanDir);
$GLOBALS['test_transients'][2]['dirsize_cache'] = [$cachedDir => 4096];

check($service->getSiteSpaceUsedBytes(2) === 4096, 'The WordPress dirsize_cache was not used.');
check($GLOBALS['test_dirsize_calls'] === [], 'get_dirsize() ran although the cache had a value.');
check($GLOBALS['test_blog'] === 1 && $GLOBALS['test_blog_stack'] === [], 'The previous website was not restored.');

$GLOBALS['test_dirsize_results'][3] = 8192;
check($service->getSiteSpaceUsedBytes(3, 5.0) === 8192, 'A missing cache was not recalculated with get_dirsize().');
check(count($GLOBALS['test_dirsize_calls']) === 1 && $GLOBALS['test_dirsize_calls'][0][0] === 3, 'get_dirsize() did not run in the context of the website.');
check($GLOBALS['test_dirsize_calls'][0][1] >= 105, 'The time limit must include the time already spent since WP_START_TIMESTAMP.');

$GLOBALS['test_dirsize_results'][3] = null;
check($service->getSiteSpaceUsedBytes(3) === null, 'A timed-out calculation must return null.');

check($service->getSiteSpaceUsedBytes(4) === 0, 'A missing upload directory counts as 0 bytes, as in WordPress.');

$GLOBALS['test_filter_value'] = 2;
check($service->getSiteSpaceUsedBytes(3) === 2 * MB_IN_BYTES, 'The pre_get_space_used filter was ignored.');
$GLOBALS['test_filter_value'] = false;
@rmdir($scanDir);

// 2. Dashboard aggregation uses the WordPress value
$metrics = (new ReflectionClass(RRZE\MultisiteManager\Metrics\MetricsImplementationService::class))->newInstanceWithoutConstructor();
$accumulate = new ReflectionMethod($metrics, 'accumulateDashboardBatchStorageUsage');
$finalize = new ReflectionMethod($metrics, 'finalizeDashboardBatchStorageUsage');
$state = ['items' => [], 'total_used_bytes' => 0, 'total_max_bytes' => 0, 'has_unlimited_site' => false, 'unknown_site_count' => 0];
$args = [&$state, 10, 'Alpha', ['used_bytes' => 999999, 'max_bytes' => 1000], 600];
$accumulate->invokeArgs($metrics, $args);
$args = [&$state, 11, 'Beta', ['max_bytes' => 1000], 300];
$accumulate->invokeArgs($metrics, $args);
$usage = $finalize->invoke($metrics, $state);

check($usage['total_used_bytes'] === 900, 'The analysis value was used instead of the WordPress value.');
check($usage['total_max_bytes'] === 2000 && $usage['percent'] === 45, 'Quota or percentage are wrong.');
check($usage['unknown_site_count'] === 0, 'A website without analysis value was counted as unknown.');

// Rows of a run started before the update have no space_used_bytes key and
// fall back to the previous storage value; a present null stays unknown.
$spaceUsed = new ReflectionMethod($metrics, 'getDashboardSpaceUsedBytes');
check($spaceUsed->invoke($metrics, ['storage' => ['used_bytes' => 77]]) === 77, 'Old intermediate rows must fall back to the storage value.');
check($spaceUsed->invoke($metrics, ['space_used_bytes' => null, 'storage' => ['used_bytes' => 77]]) === null, 'A determined "unknown" must not fall back.');
check($spaceUsed->invoke($metrics, ['space_used_bytes' => 5, 'storage' => ['used_bytes' => 77]]) === 5, 'The new value must take priority.');

$args = [&$state, 12, 'Gamma', ['used_bytes' => 50, 'max_bytes' => 1000], null];
$accumulate->invokeArgs($metrics, $args);
$usage = $finalize->invoke($metrics, $state);
check($usage['unknown_site_count'] === 1 && $usage['percent'] === null, 'A website without WordPress value must be unknown.');

// Quota per website: one size, or a range if websites differ; partial
// states of a batch are merged, states without the fields are tolerated.
check($usage['site_quota_label'] === '1000 B' && $usage['site_quota_count'] === 3, 'Equal quotas must be shown as one size.');
$quotaState = ['items' => [], 'total_used_bytes' => 0, 'total_max_bytes' => 0];
$args = [&$quotaState, 20, 'Small quota', ['max_bytes' => 500], 1];
$accumulate->invokeArgs($metrics, $args);
$partialState = ['items' => [], 'total_used_bytes' => 0, 'total_max_bytes' => 0];
$args = [&$partialState, 21, 'Large quota', ['max_bytes' => 4000], 1];
$accumulate->invokeArgs($metrics, $args);
$args = [&$partialState, 22, 'Unlimited', ['max_bytes' => 0, 'is_unlimited' => true], 1];
$accumulate->invokeArgs($metrics, $args);
$merge = new ReflectionMethod($metrics, 'mergeDashboardStorageUsageState');
$mergeArgs = [&$quotaState, $partialState];
$merge->invokeArgs($metrics, $mergeArgs);
$quotaUsage = $finalize->invoke($metrics, $quotaState);
check($quotaUsage['site_quota_label'] === '500 B to 4000 B' && $quotaUsage['site_quota_count'] === 2, 'Different quotas must be shown as a range: ' . $quotaUsage['site_quota_label']);
$oldState = ['items' => [], 'total_used_bytes' => 0, 'total_max_bytes' => 0];
$mergeArgs = [&$oldState, ['total_max_bytes' => 10]];
$merge->invokeArgs($metrics, $mergeArgs);
check($finalize->invoke($metrics, $oldState)['site_quota_label'] === '', 'States without quota fields must not produce a quota label.');
// Overbooked quotas: 11 websites x 6 GB on a 42 GB volume. The capacity is
// the volume, not the quota sum; an unknown volume keeps the quota sum.
class TestVolumeMetrics extends RRZE\MultisiteManager\Metrics\MetricsImplementationService {
    public array $volume = ['total' => null, 'free' => null];

    public function __construct() {
    }

    protected function getUploadVolumeCapacity(): array {
        return $this->volume;
    }
}

$volumeMetrics = new TestVolumeMetrics();
$volumeState = ['items' => [], 'total_used_bytes' => 30, 'total_max_bytes' => 66, 'has_unlimited_site' => false, 'unknown_site_count' => 0];
$volumeMetrics->volume = ['total' => 42, 'free' => 8];
$volumeUsage = $finalize->invoke($volumeMetrics, $volumeState);
check($volumeUsage['capacity_bytes'] === 42 && $volumeUsage['total_max_bytes'] === 66, 'A volume smaller than the quota sum must become the capacity.');
check($volumeUsage['percent'] === 71 && $volumeUsage['capacity_label'] === '42 B', 'The percentage must refer to the volume: ' . var_export($volumeUsage['percent'], true));
$volumeMetrics->volume = ['total' => 500, 'free' => 400];
check($finalize->invoke($volumeMetrics, $volumeState)['capacity_bytes'] === 66, 'A larger volume must not raise the capacity above the quota sum.');
$volumeMetrics->volume = ['total' => null, 'free' => null];
check($finalize->invoke($volumeMetrics, $volumeState)['capacity_bytes'] === 66, 'Without a volume size the quota sum stays the capacity.');
// 3. Widget builds the chart rows
$widget = (new ReflectionClass(RRZE\MultisiteManager\Widgets\NetworkStorageUsageWidget::class))->newInstanceWithoutConstructor();
$build = new ReflectionMethod($widget, 'buildStorageUsageItems');
$group = new ReflectionMethod($widget, 'groupSmallStorageUsageItems');
$capacity = [
    'items' => [
        ['label' => 'Small', 'value' => 10, 'site_id' => 3],
        ['label' => 'Big', 'value' => 700, 'site_id' => 1],
        ['label' => 'Middle', 'value' => 200, 'site_id' => 2],
        ['label' => 'Free storage', 'value' => 50, 'accent' => 'free-storage'],
    ],
    'total_used_bytes' => 910,
    'total_max_bytes' => 1000,
    'has_unlimited_site' => false,
    'unknown_site_count' => 0,
];
$items = $build->invoke($widget, $capacity, $capacity['items']);
check(array_column($items, 'label') === ['Big', 'Middle', 'Small', 'Free storage'], 'Unexpected chart rows: ' . implode(', ', array_column($items, 'label')));
check($items[3]['value'] === 90 && !empty($items[3]['is_free_storage']) && empty($items[3]['hide_legend']), 'The free storage row must be rebuilt from the totals and appear in the legend.');

$grouped = $group->invoke($widget, $items);
check(array_column($grouped, 'label') === ['Big', 'Middle', 'Other websites (1)', 'Free storage'], 'Unexpected order: ' . implode(', ', array_column($grouped, 'label')));

// The combined row takes its place by size; free storage stays last.
$mixed = [
    ['label' => 'Large', 'value' => 400, 'site_id' => 1],
    ['label' => 'Medium', 'value' => 100, 'site_id' => 2],
];
for ($i = 3; $i <= 12; $i++) {
    $mixed[] = ['label' => 'Tiny ' . $i, 'value' => 20, 'site_id' => $i];
}
$mixedUsage = ['total_used_bytes' => 700, 'total_max_bytes' => 1200, 'has_unlimited_site' => false, 'unknown_site_count' => 0];
$mixedRows = $group->invoke($widget, $build->invoke($widget, $mixedUsage, $mixed));
check(array_column($mixedRows, 'label') === ['Large', 'Other websites (10)', 'Medium', 'Free storage'], 'Rows must be ordered by size with free storage last: ' . implode(', ', array_column($mixedRows, 'label')));
check($mixedRows[0]['color'] === '#2a78d6' && $mixedRows[2]['color'] === '#eb6834', 'Site colours must follow the site rank, not the position after sorting.');
$colors = array_column($grouped, 'color');
check(count($colors) === 4 && count(array_unique($colors)) === 4, 'Every row needs its own colour: ' . implode(', ', $colors));
check($colors[2] === '#667085' && $colors[3] === '#d0d5dd', 'Other websites and free storage must use the two neutral greys.');

// More large websites than colours: the rest is combined, no colour repeats.
$many = [];
for ($i = 1; $i <= 10; $i++) {
    $many[] = ['label' => 'Site ' . $i, 'value' => 100, 'site_id' => $i];
}
$manyUsage = ['total_used_bytes' => 1000, 'total_max_bytes' => 0, 'has_unlimited_site' => true, 'unknown_site_count' => 0];
$manyRows = $group->invoke($widget, $build->invoke($widget, $manyUsage, $many));
check(count($manyRows) === 9 && in_array('Other websites (2)', array_column($manyRows, 'label'), true), 'At most eight websites may be shown individually.');
check(count(array_unique(array_column($manyRows, 'color'))) === 9, 'Colours must not repeat.');

// Volume limit: free space is the smaller of remaining capacity and free
// space on the volume; the rest of the volume is other data, shown before
// the free storage. Old payloads without capacity_bytes keep the quota sum.
$volumeLimited = [
    'total_used_bytes' => 30,
    'total_max_bytes' => 66,
    'capacity_bytes' => 42,
    'volume_total_bytes' => 42,
    'volume_free_bytes' => 8,
    'has_unlimited_site' => false,
    'unknown_site_count' => 0,
];
$volumeRows = $group->invoke($widget, $build->invoke($widget, $volumeLimited, [
    ['label' => 'A', 'value' => 20, 'site_id' => 1],
    ['label' => 'B', 'value' => 10, 'site_id' => 2],
]));
check(array_column($volumeRows, 'label') === ['A', 'B', 'Other data on the storage volume', 'Free storage'], 'Unexpected volume rows: ' . implode(', ', array_column($volumeRows, 'label')));
check(array_sum(array_column($volumeRows, 'value')) === 42 && $volumeRows[3]['value'] === 8 && $volumeRows[2]['value'] === 4, 'The chart must add up to the volume size.');
check(count(array_unique(array_column($volumeRows, 'color'))) === 4, 'The other-data row needs its own colour.');
$summaryLabel = new ReflectionMethod($widget, 'getSummaryLabel');
check($summaryLabel->invoke($widget, $volumeLimited + ['total_used_label' => '30 B']) === '30 B of 42 B used (71%)', 'The summary must name the volume as maximum.');
$modeNote = new ReflectionMethod($widget, 'getModeNote');
$overrun = new ReflectionMethod($widget, 'getQuotaOverrunNote');
$withQuota = $volumeLimited + ['site_quota_label' => '6 B', 'site_quota_count' => 11];
check(!str_contains($modeNote->invoke($widget, $withQuota), '66 B') && !str_contains($modeNote->invoke($widget, $withQuota), 'Storage quota per website'), 'Above the chart there must be no quota or overbooking note.');
check($overrun->invoke($widget, $volumeLimited) === 'Note: Assigned quota (66 B) exceeds the available storage space on the system (42 B)', 'The overbooking note below the chart is wrong.');
$networkTemplateData = (new ReflectionMethod($widget, 'getTemplateData'))->invoke($widget, ['network_storage_usage' => $volumeLimited]);
check($networkTemplateData['footer_note_is_warning'] === true && str_starts_with($networkTemplateData['footer_note'], 'Note: Assigned quota'), 'The overbooking note must be marked as a warning.');
$plainQuota = $volumeLimited;
unset($plainQuota['capacity_bytes']);
$plainQuota['total_max_bytes'] = 40;
check($overrun->invoke($widget, $plainQuota) === '', 'Without overbooking there is no note below the chart.');
check($overrun->invoke($widget, array_merge($volumeLimited, ['has_unlimited_site' => true])) === '', 'With unlimited websites there is no overbooking note.');
$bigOther = $volumeLimited;
$bigOther['volume_free_bytes'] = 1;
$bigOtherRows = $group->invoke($widget, $build->invoke($widget, $bigOther, [
    ['label' => 'A', 'value' => 20, 'site_id' => 1],
    ['label' => 'B', 'value' => 10, 'site_id' => 2],
]));
check(array_column($bigOtherRows, 'label') === ['A', 'Other data on the storage volume', 'B', 'Free storage'], 'Other data on the volume must take its place by size: ' . implode(', ', array_column($bigOtherRows, 'label')));
$oldPayload = $volumeLimited;
unset($oldPayload['capacity_bytes'], $oldPayload['volume_total_bytes'], $oldPayload['volume_free_bytes']);
$oldRows = $build->invoke($widget, $oldPayload, [['label' => 'A', 'value' => 30, 'site_id' => 1]]);
check(end($oldRows)['value'] === 36 && count($oldRows) === 2, 'Old payloads must keep the quota sum as capacity.');
// Key figures: "of X" names the storage volume, not the quota sum.
$summaryWidget = (new ReflectionClass(RRZE\MultisiteManager\Widgets\SummaryWidget::class))->newInstanceWithoutConstructor();
$storageDetail = new ReflectionMethod($summaryWidget, 'getStorageDetail');
check($storageDetail->invoke($summaryWidget, ['volume_total_label' => '42 GB', 'capacity_label' => '66 GB', 'site_quota_label' => '6 GB']) === 'of 42 GB, quota per website 6 GB', 'The key figure must name the volume size.');
check($storageDetail->invoke($summaryWidget, ['volume_total_label' => '42 GB', 'has_unlimited_site' => true]) === 'of 42 GB', 'With a known volume, unlimited websites do not hide the size.');
check($storageDetail->invoke($summaryWidget, ['capacity_label' => '66 GB', 'site_quota_label' => '6 GB']) === 'of 66 GB, quota per website 6 GB', 'Without a volume size the previous maximum stays.');
check($storageDetail->invoke($summaryWidget, ['has_unlimited_site' => true]) === 'at least one site is unlimited', 'Unlimited websites without volume size keep their note.');
$storageUsage = new ReflectionMethod($summaryWidget, 'getStorageUsage');
check($storageUsage->invoke($summaryWidget, ['network_storage_usage' => ['total_used_bytes' => 5], 'summary' => ['total_storage_used_bytes' => 9]])['total_used_bytes'] === 5, 'The key figure must read network_storage_usage.');
check($storageUsage->invoke($summaryWidget, ['summary' => ['total_storage_used_bytes' => 9, 'storage_volume_total_label' => '42 GB']])['volume_total_label'] === '42 GB', 'Old payloads must fall back to the summary copies.');
$unknown = $capacity;
$unknown['unknown_site_count'] = 2;
$items = $build->invoke($widget, $unknown, $unknown['items']);
check(!in_array('Free storage', array_column($items, 'label'), true), 'Free storage must not be shown while websites are unknown.');

echo "PASS: storage value per website (analysis first, then WordPress cache, bounded recalculation, filter), aggregation without analysis values, widget chart rows, capacity limited by the storage volume.\n";
