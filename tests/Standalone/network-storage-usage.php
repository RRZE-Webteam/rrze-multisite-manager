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
// 3. Widget builds the chart rows: websites only, 100 % = all websites.
$widget = (new ReflectionClass(RRZE\MultisiteManager\Widgets\NetworkStorageUsageWidget::class))->newInstanceWithoutConstructor();
$build = new ReflectionMethod($widget, 'buildStorageUsageItems');
$group = new ReflectionMethod($widget, 'groupSmallStorageUsageItems');
$items = $build->invoke($widget, [
    ['label' => 'Small', 'value' => 10, 'site_id' => 3],
    ['label' => 'Big', 'value' => 700, 'site_id' => 1],
    ['label' => 'Middle', 'value' => 200, 'site_id' => 2],
    ['label' => 'Free storage', 'value' => 50, 'accent' => 'free-storage'],
]);
check(array_column($items, 'label') === ['Big', 'Middle', 'Small'], 'Only website rows, ordered by size; old free storage rows are dropped: ' . implode(', ', array_column($items, 'label')));

$grouped = $group->invoke($widget, $items);
check(array_column($grouped, 'label') === ['Big', 'Middle', 'Other websites (1)'], 'Unexpected order: ' . implode(', ', array_column($grouped, 'label')));
check(array_sum(array_column($grouped, 'value')) === 910, 'The chart must add up to the storage used by all websites.');

// The combined row takes its place by size.
$mixed = [
    ['label' => 'Large', 'value' => 400, 'site_id' => 1],
    ['label' => 'Medium', 'value' => 100, 'site_id' => 2],
];
for ($i = 3; $i <= 12; $i++) {
    $mixed[] = ['label' => 'Tiny ' . $i, 'value' => 20, 'site_id' => $i];
}
$mixedRows = $group->invoke($widget, $build->invoke($widget, $mixed));
check(array_column($mixedRows, 'label') === ['Large', 'Other websites (10)', 'Medium'], 'Rows must be ordered by size: ' . implode(', ', array_column($mixedRows, 'label')));
check($mixedRows[0]['color'] === '#2a78d6' && $mixedRows[2]['color'] === '#eb6834' && $mixedRows[1]['color'] === '#667085', 'Site colours follow the site rank; other websites are dark grey.');

// More large websites than colours: the rest is combined, no colour repeats.
$many = [];
for ($i = 1; $i <= 10; $i++) {
    $many[] = ['label' => 'Site ' . $i, 'value' => 100, 'site_id' => $i];
}
$manyRows = $group->invoke($widget, $build->invoke($widget, $many));
check(count($manyRows) === 9 && in_array('Other websites (2)', array_column($manyRows, 'label'), true), 'At most eight websites may be shown individually.');
check(count(array_unique(array_column($manyRows, 'color'))) === 9, 'Colours must not repeat.');

// Template data: no capacity, no free storage, no note below the chart.
$templateData = new ReflectionMethod($widget, 'getTemplateData');
$networkData = $templateData->invoke($widget, ['site_overview' => [['id' => 1, 'url' => 'https://www.example.org/institute/'], ['id' => 2, 'url' => 'http://b.example.org/']], 'network_storage_usage' => [
    'items' => [['label' => 'A', 'value' => 600, 'site_id' => 1], ['label' => 'B', 'value' => 350, 'site_id' => 2]],
    'total_used_bytes' => 950,
    'total_used_label' => '950 B',
    'total_max_bytes' => 66000,
    'capacity_bytes' => 42000,
    'volume_total_bytes' => 42000,
    'volume_free_bytes' => 30000,
    'unknown_site_count' => 0,
]]);
check($networkData['center_title'] === 'Used' && $networkData['center_value'] === '950 B' && $networkData['summary_label'] === 'Total used storage space: 950 B of 42000 B', 'The chart is limited to the websites, the line above names the volume: ' . $networkData['summary_label']);
check(!in_array('Free storage', array_column($networkData['items'], 'label'), true) && empty($networkData['footer_note']), 'No free storage and no system note in the network widget.');
check(array_column($networkData['items'], 'label') === ['www.example.org/institute', 'b.example.org'], 'The legend must show the URL without scheme: ' . implode(', ', array_column($networkData['items'], 'label')));
check(array_column($build->invoke($widget, [['label' => 'Name only', 'value' => 5, 'site_id' => 9]], [1 => 'https://x.org/']), 'label') === ['Name only'], 'Without a URL the site name stays.');
// URLs longer than 40 characters: host and last segment stay.
$siteLabel = new ReflectionMethod($widget, 'formatSiteLabel');
$shortLabels = [
    'https://www.example.org/institute/' => 'www.example.org/institute',
    'https://www.wiso.uni-erlangen.de/fachbereiche/lehrstuhl/forschung/' => 'www.wiso.uni-erlangen.de/…/forschung',
    'https://www.example.org/a-very-long-single-path-segment-name/' => 'www.example.org/a-very-long-…egment-name',
    'https://www.example.org/one/two/a-very-long-last-segment-of-the-path/' => 'www.example.org/…/a-very-long…f-the-path',
    'https://a-very-long-subdomain-name.of-some-faculty.uni-erlangen.de/x/' => 'a-very-long-subdomai…y.uni-erlangen.de/x',
];
foreach ($shortLabels as $longUrl => $expectedLabel) {
    $shortLabel = $siteLabel->invoke($widget, $longUrl, 'Name');
    check($shortLabel === $expectedLabel && mb_strlen($shortLabel) <= 40, 'URL shortened wrongly: ' . $shortLabel . ' (' . mb_strlen($shortLabel) . ')');
}
check($networkData['mode_note'] === '' && str_contains($widget->getDescription(), 'share of each website'), 'The explanation belongs to the description.');
$unknownData = $templateData->invoke($widget, ['network_storage_usage' => ['items' => [], 'total_used_bytes' => 5, 'total_used_label' => 'At least 5 B', 'unknown_site_count' => 2]]);
check($unknownData['center_value'] === 'At least 5 B' && str_contains($unknownData['mode_note'], 'the total is incomplete'), 'Unknown websites must be named.');
check($unknownData['summary_label'] === 'Total used storage space: At least 5 B', 'Without a volume size the line names only the sum.');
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

echo "PASS: storage value per website (analysis first, then WordPress cache, bounded recalculation, filter), aggregation without analysis values, network widget shows websites only, key figure names the volume.\n";
