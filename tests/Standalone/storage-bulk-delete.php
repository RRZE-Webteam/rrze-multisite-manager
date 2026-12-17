<?php
/**
 * Regression for the bulk deletion of the storage analysis page: one AJAX
 * step accepts at most Config::STORAGE_BULK_DELETE_STEP_SIZE entries of one
 * kind and runs each through the checked single deletion; files without a
 * media library entry are not deleted when they are symbolic links and are
 * removed through wp_delete_file(); an outdated analysis is detected.
 * Run: php tests/Standalone/storage-bulk-delete.php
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
define('DAY_IN_SECONDS', 86400);
define('MB_IN_BYTES', 1048576);

spl_autoload_register(static function (string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';

    if (str_starts_with($class, $prefix)) {
        $path = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($path)) {
            require_once $path;
        }
    }
});

$GLOBALS['test_upload_dir'] = sys_get_temp_dir() . '/rrze-msm-bulk-' . getmypid();
$GLOBALS['test_deleted_files'] = [];

function __($text, $domain = 'default') {
    return $text;
}

function absint($value) {
    return abs((int)$value);
}

function wp_normalize_path($path) {
    return str_replace('\\', '/', (string)$path);
}

function trailingslashit($path) {
    return rtrim((string)$path, '/\\') . '/';
}

function wp_get_upload_dir() {
    return ['basedir' => $GLOBALS['test_upload_dir'], 'baseurl' => 'https://example.org/wp-content/uploads'];
}

function wp_is_writable($path) {
    return is_writable($path);
}

function wp_delete_file($file) {
    $GLOBALS['test_deleted_files'][] = $file;
    @unlink($file);
}

function untrailingslashit($path) {
    return rtrim((string)$path, '/\\');
}

function number_format_i18n($number, $decimals = 0) {
    return number_format((float)$number, (int)$decimals);
}

function is_serialized($value) {
    return is_string($value) && preg_match('/^[abisOdN]:/', $value) === 1;
}

function get_the_title($postId) {
    return (int)$postId === 5 ? 'Registered <b>image</b>' : '';
}

function wp_strip_all_tags($text) {
    return strip_tags((string)$text);
}

function switch_to_blog($siteId) {
    $GLOBALS['test_blog_switches'][] = (int)$siteId;
}

function restore_current_blog() {
    $GLOBALS['test_blog_switches'][] = 'restore';
}

function get_current_blog_id() {
    return 3;
}

/** Counts the per-directory attachment queries. */
final class TestWpdb {
    public string $postmeta = 'wp_postmeta';
    public string $posts = 'wp_posts';
    public array $queries = [];
    public string $lastQuery = '';

    public function esc_like($text) {
        return addcslashes((string)$text, '_%\\');
    }

    public function prepare($query, ...$args) {
        return ['query' => $query, 'args' => $args];
    }

    public function get_results($prepared) {
        $this->queries[] = $prepared['args'];
        $this->lastQuery = (string)$prepared['query'];

        return [(object)['post_id' => 5, 'attached_file' => '2026/12/registered.jpg', 'attachment_metadata' => serialize(['sizes' => ['thumbnail' => ['file' => 'registered-150x150.jpg']]])]];
    }
}

$GLOBALS['wpdb'] = new TestWpdb();

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . "\n");
        exit(1);
    }
}

final class TestConfig extends RRZE\MultisiteManager\Config {
    public function __construct() {
    }

    public function getStoragePluginUploadFolders(): array {
        return ['plugin-folder' => 'Some plugin'];
    }
}

final class OrphanDeleteMetrics extends RRZE\MultisiteManager\Metrics\MetricsImplementationService {
    public array $removed = [];
    public array $ownerDirectories = [];

    protected function getCurrentSiteAttachmentPathOwners(string $relativeDir): array {
        $this->ownerDirectories[] = $relativeDir;

        return ['2026/11/attached.jpg' => 5];
    }

    protected function isCurrentSiteOrphanFileClearedForDeletion(string $relativePath): bool {
        return $relativePath !== '2026/11/not-cleared.jpg';
    }

    protected function removeCurrentSiteOrphanFileFromAnalysis(string $relativePath, int $sizeBytes): void {
        $this->removed[] = $relativePath;
    }

    protected function clearCurrentSiteStorageAnalysisCaches(): void {
    }

    /** The content re-check has its own test (orphan-file-reference-recheck.php). */
    protected function searchCurrentSiteFileUsageMatches(string $fileUrl, string $relativePath, int $attachmentId = 0): array {
        return [];
    }
}

/** Records the calls of one step instead of deleting. */
final class RecordingMetrics extends RRZE\MultisiteManager\MetricsService {
    public array $calls = [];

    public function __construct() {
    }

    public function deleteSiteStorageItems(int $siteId, string $kind, array $items): array {
        $results = [];

        foreach ($items as $item) {
            $this->calls[] = [$kind, $siteId, $item];
            $results[] = $item === 'keep.jpg'
                ? ['deleted' => false, 'message' => 'still referenced']
                : ['deleted' => true, 'message' => 'ok', 'leftovers_kept' => $item === '12' ? [['path' => '2026/x-800x600.jpg', 'message' => 'is referenced']] : []];
        }

        return $results;
    }
}

// 1. One step: kind, size limit, normalization.
$metrics = new RecordingMetrics();
$handler = new RRZE\MultisiteManager\StorageAnalysisPage\BulkDeleteHandler($metrics, (new ReflectionClass(RRZE\MultisiteManager\StorageAnalysisPage\Permissions::class))->newInstanceWithoutConstructor());
$limit = RRZE\MultisiteManager\Config::STORAGE_BULK_DELETE_STEP_SIZE;
check($handler->normalizeItems('folder', ['a.jpg']) === null, 'An unknown kind must be refused.');
check($handler->normalizeItems('file', []) === null && $handler->normalizeItems('file', ['  ']) === null, 'An empty step must be refused.');
check($handler->normalizeItems('file', array_map('strval', range(1, $limit + 1))) === null, 'A step above the step size must be refused.');
check(count((array)$handler->normalizeItems('file', array_map('strval', range(1, $limit)))) === $limit, 'A full step must be accepted.');
check($handler->normalizeItems('attachment', ['12', '12', 'x', '0', '7']) === ['12', '7'], 'Attachment IDs are cleaned and deduplicated.');
check($handler->normalizeItems('file', [' 2026/a.jpg ', '2026/a.jpg']) === ['2026/a.jpg'], 'File paths are trimmed and deduplicated.');

$results = $handler->deleteItems(3, 'file', ['a.jpg', 'keep.jpg']);
check($metrics->calls === [['file', 3, 'a.jpg'], ['file', 3, 'keep.jpg']], 'One step hands all files to one deletion step.');
check($results[0]['deleted'] && !$results[1]['deleted'] && $results[1]['message'] === 'still referenced', 'A refused entry is reported with its reason.');
$results = $handler->deleteItems(3, 'attachment', ['12']);
check(end($metrics->calls) === ['attachment', 3, '12'] && $results[0]['kept'] === ['2026/x-800x600.jpg: is referenced'], 'Attachments run through the deletion step; kept image files are reported.');

// 2. Single file deletion: symbolic link, wp_delete_file(), existing checks.
$base = $GLOBALS['test_upload_dir'];
@mkdir($base . '/2026/11', 0777, true);
@mkdir($base . '/plugin-folder/x', 0777, true);
file_put_contents($base . '/2026/11/orphan.jpg', 'x');
file_put_contents($base . '/2026/11/not-cleared.jpg', 'x');
file_put_contents($base . '/2026/11/attached.jpg', 'x');
file_put_contents($base . '/plugin-folder/x/a.jpg', 'x');
file_put_contents(sys_get_temp_dir() . '/rrze-msm-outside-' . getmypid() . '.txt', 'secret');
@symlink(sys_get_temp_dir() . '/rrze-msm-outside-' . getmypid() . '.txt', $base . '/2026/11/link.jpg');

$orphans = (new ReflectionClass(OrphanDeleteMetrics::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(RRZE\MultisiteManager\Metrics\MetricsImplementationService::class, 'path'))->setValue($orphans, new RRZE\MultisiteManager\Filesystem\Path());
(new ReflectionProperty(RRZE\MultisiteManager\Metrics\MetricsImplementationService::class, 'config'))->setValue($orphans, new TestConfig());
$delete = new ReflectionMethod($orphans, 'deleteCurrentSiteOrphanFile');

$result = $delete->invoke($orphans, '2026/11/link.jpg');
check(empty($result['deleted']) && str_contains((string)$result['message'], 'symbolic link') && is_file(sys_get_temp_dir() . '/rrze-msm-outside-' . getmypid() . '.txt') && is_link($base . '/2026/11/link.jpg'), 'A symbolic link must not be deleted: ' . (string)($result['message'] ?? ''));
check(empty($delete->invoke($orphans, '2026/11/attached.jpg')['deleted']) && is_file($base . '/2026/11/attached.jpg'), 'A file with a media library entry must not be deleted.');
check(end($orphans->ownerDirectories) === '2026/11', 'Only the media library entries of the file\'s directory are looked up.');
check(empty($delete->invoke($orphans, '2026/11/not-cleared.jpg')['deleted']), 'A file the analysis did not clear must not be deleted.');
check(empty($delete->invoke($orphans, 'plugin-folder/x/a.jpg')['deleted']), 'A file in a plugin folder must not be deleted.');
check(empty($delete->invoke($orphans, '../outside.txt')['deleted']), 'A path outside the uploads directory must not be deleted.');
$result = $delete->invoke($orphans, '2026/11/orphan.jpg');
check(!empty($result['deleted']) && !is_file($base . '/2026/11/orphan.jpg') && $GLOBALS['test_deleted_files'] === [$base . '/2026/11/orphan.jpg'] && $orphans->removed === ['2026/11/orphan.jpg'], 'A cleared file is deleted through wp_delete_file() and removed from the result.');
check(empty($delete->invoke($orphans, '2026/11/orphan.jpg')['deleted']), 'A file that no longer exists is reported, not deleted twice.');

// Finding 1 (review 15.12.2026): a folder replaced by a link after the analysis.
$outside = sys_get_temp_dir() . '/rrze-msm-outside-dir-' . getmypid();
@mkdir($outside, 0777, true);
file_put_contents($outside . '/victim.jpg', 'keep');
@symlink($outside, $base . '/2026/10');
$result = $delete->invoke($orphans, '2026/10/victim.jpg');
check(empty($result['deleted']) && is_file($outside . '/victim.jpg') && str_contains((string)$result['message'], 'symbolic link'), 'A file behind a linked parent folder must not be deleted: ' . (string)($result['message'] ?? ''));
@mkdir($base . '/2026/09/deep', 0777, true);
@symlink($outside, $base . '/2026/09/deep/linked');
check(empty($delete->invoke($orphans, '2026/09/deep/linked/victim.jpg')['deleted']) && is_file($outside . '/victim.jpg'), 'A link deeper in the path must be refused as well.');
$guard = new RRZE\MultisiteManager\Filesystem\UploadPathGuard();
@symlink($base, $base . '-linked-base');
file_put_contents($base . '/2026/11/normal.jpg', 'x');
check($guard->isSafe($base . '-linked-base', '2026/11/normal.jpg') && !$guard->isSafe($base, '2026/10/victim.jpg') && !$guard->isSafe($base, '2026/../2026/11/normal.jpg') && $guard->isSafe($base, ''), 'The uploads directory itself may be a link; links below it, dot segments and paths outside are refused.');
@unlink($base . '-linked-base');
@unlink($base . '/2026/11/normal.jpg');

@unlink($base . '/2026/11/link.jpg');
@unlink(sys_get_temp_dir() . '/rrze-msm-outside-' . getmypid() . '.txt');
@unlink($base . '/2026/09/deep/linked');
@rmdir($base . '/2026/09/deep');
@rmdir($base . '/2026/09');
@unlink($base . '/2026/10');
foreach (['2026/11/not-cleared.jpg', '2026/11/attached.jpg', 'plugin-folder/x/a.jpg'] as $file) {
    @unlink($base . '/' . $file);
}
foreach (['2026/11', '2026', 'plugin-folder/x', 'plugin-folder', ''] as $dir) {
    @rmdir($base . '/' . $dir);
}

// 3. One deletion step: one website switch, one write of the result, one query per directory.
final class FakeResults extends RRZE\MultisiteManager\Metrics\StorageAnalysisResultService {
    public array $current = [];

    public function getCurrentResult(): array {
        return $this->current;
    }
}

final class StepMetrics extends RRZE\MultisiteManager\Metrics\MetricsImplementationService {
    public array $writes = [];

    protected function saveCurrentSiteStorageAnalysisResult(array $analysis): void {
        $this->writes[] = $analysis;
        $this->storageAnalysisResults->current = $analysis;
    }

    protected function clearCurrentSiteStorageAnalysisCaches(): void {
    }

    /** The content re-check has its own test (orphan-file-reference-recheck.php). */
    protected function searchCurrentSiteFileUsageMatches(string $fileUrl, string $relativePath, int $attachmentId = 0): array {
        return [];
    }
}

@mkdir($base . '/2026/12', 0777, true);
foreach (['a.jpg', 'b.jpg', 'c.jpg', 'registered.jpg'] as $file) {
    file_put_contents($base . '/2026/12/' . $file, 'xx');
}

$rows = [];
foreach (['a.jpg', 'b.jpg', 'c.jpg', 'registered.jpg'] as $file) {
    $rows[] = ['path' => '2026/12/' . $file, 'size_bytes' => 2];
}

$results = (new ReflectionClass(FakeResults::class))->newInstanceWithoutConstructor();
$results->current = ['orphan_files_without_content_matches' => $rows, 'orphan_file_count' => 4, 'orphan_total_bytes' => 8, 'combined_flagged_file_count' => 4, 'combined_flagged_total_bytes' => 8];
$step = (new ReflectionClass(StepMetrics::class))->newInstanceWithoutConstructor();
$implementation = RRZE\MultisiteManager\Metrics\MetricsImplementationService::class;
(new ReflectionProperty($implementation, 'path'))->setValue($step, new RRZE\MultisiteManager\Filesystem\Path());
(new ReflectionProperty($implementation, 'config'))->setValue($step, new TestConfig());
(new ReflectionProperty($implementation, 'serializedValue'))->setValue($step, new RRZE\MultisiteManager\Support\SafeSerializedValue());
(new ReflectionProperty($implementation, 'storageAnalysisResults'))->setValue($step, $results);
$GLOBALS['test_blog_switches'] = [];
$GLOBALS['wpdb']->queries = [];

$stepResults = $step->deleteSiteStorageItems(3, 'file', ['2026/12/a.jpg', '2026/12/b.jpg', '2026/12/registered.jpg', '2026/12/c.jpg']);
check(array_map(static function ($r) { return !empty($r['deleted']); }, $stepResults) === [true, true, false, true], 'Results keep the order of the step.');
check(str_contains((string)$stepResults[2]['message'], '“Registered image” (ID 5)') && ($stepResults[2]['owner_attachment_id'] ?? 0) === 5 && is_file($base . '/2026/12/registered.jpg'), 'A file a media library entry owns is refused, naming the entry: ' . (string)$stepResults[2]['message']);
check(str_contains($GLOBALS['wpdb']->lastQuery, "INNER JOIN wp_posts p") && str_contains($GLOBALS['wpdb']->lastQuery, "p.post_type = 'attachment'"), 'Only existing media library entries own files, not leftover _wp_attached_file rows of deleted posts.');
check(count($step->writes) === 1, 'The stored result must be written once per step, not once per file (' . count($step->writes) . ' writes).');
check(array_column($step->writes[0]['orphan_files_without_content_matches'], 'path') === ['2026/12/registered.jpg'] && $step->writes[0]['orphan_file_count'] === 1, 'The single write contains all deletions of the step.');
check(count($GLOBALS['wpdb']->queries) === 1 && $GLOBALS['wpdb']->queries[0] === ['2026/12/%'], 'One attachment query per directory and step, not the whole index.');
check($GLOBALS['test_blog_switches'] === [3, 'restore'], 'The website is switched once per step.');

$GLOBALS['wpdb']->queries = [];
file_put_contents($base . '/2026/12/a.jpg', 'xx');
$results->current['orphan_files_without_content_matches'][] = ['path' => '2026/12/a.jpg', 'size_bytes' => 2];
check(!empty($step->deleteSiteOrphanFile(3, '2026/12/a.jpg')['deleted']) && count($step->writes) === 2 && count($GLOBALS['wpdb']->queries) === 1, 'Outside a step a single deletion writes immediately and does not reuse the cache.');

// Finding 1 in the AJAX step: cleared path, parent folder now a link.
@symlink($outside, $base . '/2026/08');
$results->current['orphan_files_without_content_matches'][] = ['path' => '2026/08/victim.jpg', 'size_bytes' => 4];
$stepResults = $step->deleteSiteStorageItems(3, 'file', ['2026/08/victim.jpg']);
check(empty($stepResults[0]['deleted']) && is_file($outside . '/victim.jpg'), 'The bulk step must refuse a file behind a linked parent folder.');
@unlink($base . '/2026/08');
@unlink($outside . '/victim.jpg');
@rmdir($outside);

@unlink($base . '/2026/12/registered.jpg');
@rmdir($base . '/2026/12');
@rmdir($base . '/2026');
@rmdir($base);

// 4. Outdated analysis locks "select all matches".
final class TestFreshness extends RRZE\MultisiteManager\StorageAnalysisPage\AnalysisFreshness {
    public int $lastChange = 0;

    protected function getLastContentChange(int $siteId): int {
        return $this->lastChange;
    }
}

$freshness = new TestFreshness();
$now = (int)strtotime('2026-12-15 12:00:00 UTC');
$freshness->lastChange = (int)strtotime('2026-12-10 08:00:00 UTC');
check($freshness->getStaleReason(3, '2026-12-14 12:00:00', $now) === '', 'A recent analysis without later content changes is current.');
check($freshness->getStaleReason(3, '2026-11-20 12:00:00', $now) === 'age', 'An analysis older than the configured days is outdated.');
$freshness->lastChange = (int)strtotime('2026-12-15 09:00:00 UTC');
check($freshness->getStaleReason(3, '2026-12-14 12:00:00', $now) === 'content', 'Content changed after the analysis makes it outdated.');
check($freshness->getStaleReason(3, '', $now) === '', 'Without an analysis date nothing is reported.');

echo "PASS: bulk deletion steps are limited and checked per entry, write the result once and query attachments per directory; symbolic links are never deleted, files go through wp_delete_file(); outdated analyses are detected.\n";
