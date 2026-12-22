<?php
/**
 * Regression for the network storage usage widget.
 * - SiteSpaceUsageService prefers a completed storage analysis of a website
 *   that is still assigned to the analysis, otherwise
 *   reads WordPress' dirsize_cache, falls back to a time-limited
 *   get_dirsize() and honours pre_get_space_used.
 * - The dashboard aggregation sums this per-website value, not the storage
 *   value of the site overview, and counts websites without a value as unknown.
 * - The widget builds the chart rows (size classes, order, colours), the
 *   ranked bar widgets the top websites (order, limit, URL names).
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
// 3. Widget builds the chart rows: size classes of websites, 100 % = all websites.
$widget = (new ReflectionClass(RRZE\MultisiteManager\Widgets\NetworkStorageUsageWidget::class))->newInstanceWithoutConstructor();
$siteValues = new ReflectionMethod($widget, 'getSiteValues');
$classItems = new ReflectionMethod($widget, 'buildSizeClassItems');
$values = $siteValues->invoke($widget, [
    ['label' => 'Small', 'value' => 10, 'site_id' => 3],
    ['label' => 'Big', 'value' => 700, 'site_id' => 1],
    ['label' => 'Free storage', 'value' => 50, 'accent' => 'free-storage'],
    ['label' => 'Empty', 'value' => 0, 'site_id' => 4],
]);
check($values === [3 => 10, 1 => 700], 'Only websites with a value; old free storage rows are dropped.');

$gb = 1073741824;
// Many websites, none above 5 %: only size classes.
$manySites = [];
for ($i = 1; $i <= 60; $i++) {
    $manySites[$i] = 2 * $gb;
}
for ($i = 61; $i <= 90; $i++) {
    $manySites[$i] = 300 * MB_IN_BYTES;
}
for ($i = 91; $i <= 120; $i++) {
    $manySites[$i] = 5 * MB_IN_BYTES;
}
$manySites[121] = 6 * $gb;
$classRows = $classItems->invoke($widget, $manySites, [121 => 'big.example.org']);
check(array_column($classRows, 'label') === [
    'big.example.org (5368709120 B and more)',
    '1073741824 B to 5368709120 B (60 websites)',
    '104857600 B to 1073741824 B (30 websites)',
    'Under 104857600 B (30 websites)',
], 'Size classes in fixed order with website counts; a class with one website is named after it: ' . implode(' | ', array_column($classRows, 'label')));
check(array_column($classRows, 'value') === [6 * $gb, 120 * $gb, 9000 * MB_IN_BYTES, 150 * MB_IN_BYTES], 'Each class sums the storage of its websites.');
check(array_column($classRows, 'color') === ['#003366', '#004d99', '#0066cc', '#4394e5'], 'Classes use the sequential scale, dark = large.');
check(count(array_unique(array_column($classRows, 'color_dark'))) === 4, 'Dark mode has its own colours per class.');

// Websites above 5 % get their own slice first, in a non-blue colour.
$mixedRows = $classItems->invoke($widget, [1 => 10 * $gb, 2 => 6 * $gb, 3 => 200 * MB_IN_BYTES, 4 => 300 * MB_IN_BYTES, 5 => 5 * MB_IN_BYTES], [1 => 'a.example.org', 2 => 'b.example.org']);
check(array_column($mixedRows, 'label') === ['a.example.org', 'b.example.org', '104857600 B to 1073741824 B (2 websites)', 'Website 5 (Under 104857600 B)'], 'Large websites individually, then the classes of the rest: ' . implode(' | ', array_column($mixedRows, 'label')));
check($mixedRows[0]['color'] === '#eb6834' && $mixedRows[1]['color'] === '#1baf7a', 'Individual websites use the categorical colours in fixed order.');
check(array_sum(array_column($mixedRows, 'value')) === 16 * $gb + 505 * MB_IN_BYTES, 'The ring adds up to all websites.');
$sparseRows = $classItems->invoke($widget, [1 => 10, 2 => 20, 3 => 1000]);
check(count($sparseRows) === 2 && $sparseRows[0]['label'] === 'Website 3' && $sparseRows[1]['label'] === 'Under 104857600 B (2 websites)' && $sparseRows[1]['value'] === 30, 'Empty classes are left out; small websites below 5 % stay grouped.');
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
check(array_sum(array_column($networkData['items'], 'value')) === 950, 'The chart must add up to the storage used by all websites.');

// 4. Ranked bars: the largest websites with their URL as name.
$ranked = (new ReflectionClass(RRZE\MultisiteManager\Widgets\TopStorageSitesWidget::class))->newInstanceWithoutConstructor();
$sites = [];
$rankedValues = [];
for ($i = 1; $i <= 10; $i++) {
    $sites[$i] = ['id' => $i, 'url' => 'https://www.example.org/site-' . $i . '/', 'name' => 'Site ' . $i];
    $rankedValues[$i] = $i * 100;
}
$sites[11] = ['id' => 11, 'url' => '', 'name' => 'Name only'];
$rankedValues[11] = 1500;
$rankedValues[12] = 0;
$rankedRows = (new ReflectionMethod($ranked, 'buildRows'))->invoke($ranked, $rankedValues, $sites);
check(count($rankedRows) === 8, 'At most eight websites are ranked.');
check(array_column($rankedRows, 'label') === ['Name only', 'www.example.org/site-10', 'www.example.org/site-9', 'www.example.org/site-8', 'www.example.org/site-7', 'www.example.org/site-6', 'www.example.org/site-5', 'www.example.org/site-4'], 'Largest first, URL without scheme, the name without URL: ' . implode(', ', array_column($rankedRows, 'label')));
check($rankedRows[0]['share'] === 1.0 && $rankedRows[1]['share'] === round(1000 / 1500, 4), 'Bar length is relative to the largest value.');
check($rankedRows[0]['value_label'] === '1500 B', 'Storage values use size_format().');
$rankedData = (new ReflectionMethod($ranked, 'getSiteValues'))->invoke($ranked, ['network_storage_usage' => ['items' => [['site_id' => 3, 'value' => 7], ['site_id' => 0, 'value' => 9], ['value' => 4]]]]);
check($rankedData === [3 => 7], 'The storage ranking reads the per-website values of the network storage chart.');
$pages = (new ReflectionClass(RRZE\MultisiteManager\Widgets\TopPagesSitesWidget::class))->newInstanceWithoutConstructor();
$posts = (new ReflectionClass(RRZE\MultisiteManager\Widgets\TopPostsSitesWidget::class))->newInstanceWithoutConstructor();
$overview = ['site_overview' => [['id' => 1, 'content_counts' => ['pages' => 12, 'posts' => 3]], ['id' => 2, 'content_counts' => ['pages' => 4, 'posts' => 40]], ['id' => 3]]];
check((new ReflectionMethod($pages, 'getSiteValues'))->invoke($pages, $overview) === [1 => 12, 2 => 4], 'Pages are read from the content counts.');
check((new ReflectionMethod($posts, 'getSiteValues'))->invoke($posts, $overview) === [1 => 3, 2 => 40], 'Posts are read from the content counts.');
// Colour steps by share of the largest value (dark = large).
check(array_column($rankedRows, 'color') === ['#003366', '#004d99', '#004d99', '#004d99', '#0066cc', '#0066cc', '#0066cc', '#0066cc'], 'Ranked bars step along the sequential scale by share: ' . implode(', ', array_column($rankedRows, 'color')));
check($rankedRows[0]['color_dark'] === '#b9dafc', 'In dark mode the largest bar is light.');
// Segmented bars: ranking by the sum of pages, posts and media.
$content = (new ReflectionClass(RRZE\MultisiteManager\Widgets\TopContentSitesWidget::class))->newInstanceWithoutConstructor();
$contentSites = [
    1 => ['id' => 1, 'url' => 'https://a.example.org/', 'content_counts' => ['pages' => 10, 'posts' => 0, 'media' => 5]],
    2 => ['id' => 2, 'url' => 'https://b.example.org/', 'content_counts' => ['pages' => 1, 'posts' => 30, 'media' => 9]],
];
$contentValues = (new ReflectionMethod($content, 'getSiteValues'))->invoke($content, ['site_overview' => array_values($contentSites)]);
check($contentValues === [1 => 15, 2 => 40], 'The content ranking sums pages, posts and media.');
$contentRows = $content->stackedRows($content->buildRows($contentValues, $contentSites), $contentSites);
check(array_column($contentRows, 'label') === ['b.example.org', 'a.example.org'] && array_column($contentRows, 'total') === [40, 15], 'Largest total first, total for the length.');
check(array_keys($contentRows[1]['values']) === ['pages', 'posts', 'media'] && $contentRows[1]['values']['posts'] === ['value' => 0, 'label' => '0'] && $contentRows[0]['values']['posts'] === ['value' => 30, 'label' => '30'], 'Values of every type in fixed order, also 0 for the table.');
$contentSeries = (new ReflectionMethod($content, 'getSeries'))->invoke($content);
check(array_column($contentSeries, 'key') === ['pages', 'posts', 'media'] && $contentSeries[2]['color_dark'] === '#c9bdf2', 'Series in fixed order; media uses series 3 with the light violet in dark mode.');
check(is_file(dirname(__DIR__, 2) . '/templates/widgets/stacked-sites-widget.php') && (new ReflectionMethod($content, 'getTemplateName'))->invoke($content) === 'stacked-sites-widget', 'The widget uses the stacked bar template.');
// URLs longer than 40 characters: host and last segment stay.
$siteLabel = new ReflectionMethod($ranked, 'formatSiteLabel');
$shortLabels = [
    'https://www.example.org/institute/' => 'www.example.org/institute',
    'https://www.wiso.uni-erlangen.de/fachbereiche/lehrstuhl/forschung/' => 'www.wiso.uni-erlangen.de/…/forschung',
    'https://www.example.org/a-very-long-single-path-segment-name/' => 'www.example.org/a-very-long-…egment-name',
    'https://www.example.org/one/two/a-very-long-last-segment-of-the-path/' => 'www.example.org/…/a-very-long…f-the-path',
    'https://a-very-long-subdomain-name.of-some-faculty.uni-erlangen.de/x/' => 'a-very-long-subdomai…y.uni-erlangen.de/x',
];
foreach ($shortLabels as $longUrl => $expectedLabel) {
    $shortLabel = $siteLabel->invoke($ranked, $longUrl, 'Name');
    check($shortLabel === $expectedLabel && mb_strlen($shortLabel) <= 40, 'URL shortened wrongly: ' . $shortLabel . ' (' . mb_strlen($shortLabel) . ')');
}
check($networkData['mode_note'] === '' && str_contains($widget->getDescription(), 'share of more than 5 % appear individually'), 'The explanation belongs to the description.');
$unknownData = $templateData->invoke($widget, ['network_storage_usage' => ['items' => [], 'total_used_bytes' => 5, 'total_used_label' => 'At least 5 B', 'unknown_site_count' => 2]]);
check($unknownData['center_value'] === 'At least 5 B' && str_contains($unknownData['mode_note'], 'the total is incomplete'), 'Unknown websites must be named.');
check($unknownData['summary_label'] === 'Total used storage space: At least 5 B', 'Without a volume size the line names only the sum.');
// Key figures: "of X" names the storage volume, not the quota sum.
$summaryWidget = (new ReflectionClass(RRZE\MultisiteManager\Widgets\SummaryWidget::class))->newInstanceWithoutConstructor();
$storageDetail = new ReflectionMethod($summaryWidget, 'getStorageDetail');
check($storageDetail->invoke($summaryWidget, ['volume_total_label' => '42 GB', 'capacity_label' => '66 GB', 'site_quota_label' => '6 GB']) === 'Limit: 42 GB, quota per website: 6 GB', 'The key figure must name the volume size.');
check($storageDetail->invoke($summaryWidget, ['volume_total_label' => '42 GB', 'has_unlimited_site' => true]) === 'Limit: 42 GB', 'With a known volume, unlimited websites do not hide the size.');
check($storageDetail->invoke($summaryWidget, ['capacity_label' => '66 GB', 'site_quota_label' => '6 GB']) === 'Limit: 66 GB, quota per website: 6 GB', 'Without a volume size the previous maximum stays.');
check($storageDetail->invoke($summaryWidget, ['has_unlimited_site' => true]) === 'At least one website has no storage limit.', 'Unlimited websites without volume size keep their note.');
$storageUsage = new ReflectionMethod($summaryWidget, 'getStorageUsage');
check($storageUsage->invoke($summaryWidget, ['network_storage_usage' => ['total_used_bytes' => 5], 'summary' => ['total_storage_used_bytes' => 9]])['total_used_bytes'] === 5, 'The key figure must read network_storage_usage.');
check($storageUsage->invoke($summaryWidget, ['summary' => ['total_storage_used_bytes' => 9, 'storage_volume_total_label' => '42 GB']])['volume_total_label'] === '42 GB', 'Old payloads must fall back to the summary copies.');

echo "PASS: storage value per website (analysis first, then WordPress cache, bounded recalculation, filter), aggregation without analysis values, network widget shows size classes of websites, ranked bars of the largest websites, key figure names the volume.\n";
