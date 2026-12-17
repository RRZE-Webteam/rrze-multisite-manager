<?php
/**
 * Finding 2 (review 15.12.2026): a file without media library entry that the
 * analysis cleared as unreferenced is linked in content afterwards. Deleting
 * it (single deletion and AJAX step) must find the current reference and keep
 * the file; without a reference it stays deletable. The real clearance,
 * ownership and content search methods run; only WordPress and the database
 * are simulated (the fake database evaluates the LIKE conditions on posts).
 * Run: php tests/Standalone/orphan-file-reference-recheck.php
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

$GLOBALS['test_upload_dir'] = sys_get_temp_dir() . '/rrze-msm-recheck-' . getmypid();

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

function untrailingslashit($path) {
    return rtrim((string)$path, '/\\');
}

function wp_get_upload_dir() {
    return ['basedir' => $GLOBALS['test_upload_dir'], 'baseurl' => 'https://example.org/wp-content/uploads'];
}

function wp_parse_url($url, $component = -1) {
    return parse_url((string)$url, $component);
}

function wp_is_writable($path) {
    return is_writable($path);
}

function wp_delete_file($file) {
    @unlink($file);
}

function number_format_i18n($number, $decimals = 0) {
    return number_format((float)$number, (int)$decimals);
}

function get_edit_post_link($postId, $context = 'display') {
    return 'post.php?post=' . (int)$postId;
}

function get_permalink($postId) {
    return 'https://example.org/?p=' . (int)$postId;
}

function switch_to_blog($siteId) {
}

function restore_current_blog() {
}

function get_current_blog_id() {
    return 3;
}

function is_serialized($value) {
    return is_string($value) && preg_match('/^[abisOdN]:/', $value) === 1;
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . "\n");
        exit(1);
    }
}

/** Posts of the website; LIKE '%needle%' conditions are evaluated on post_content. */
final class TestWpdb {
    public string $posts = 'wp_posts';
    public string $postmeta = 'wp_postmeta';
    public array $postRows = [];
    public int $contentQueries = 0;

    public function esc_like($text) {
        return addcslashes((string)$text, '_%\\');
    }

    public function prepare($query, ...$args) {
        return ['query' => $query, 'args' => $args];
    }

    public function get_results($prepared) {
        $needles = [];
        $arg = null;
        $post = [];
        $needle = '';
        $matches = [];

        if (!str_contains((string)$prepared['query'], 'post_content LIKE')) {
            return [];
        }

        $this->contentQueries++;

        foreach ($prepared['args'] as $arg) {
            if (is_string($arg) && str_starts_with($arg, '%')) {
                $needles[] = stripcslashes(trim($arg, '%'));
            }
        }

        foreach ($this->postRows as $post) {
            foreach ($needles as $needle) {
                if (str_contains($post['post_content'], $needle)) {
                    $matches[] = (object)$post;
                    break;
                }
            }
        }

        return $matches;
    }
}

$GLOBALS['wpdb'] = new TestWpdb();

final class TestConfig extends RRZE\MultisiteManager\Config {
    public function __construct() {
    }

    public function getStoragePluginUploadFolders(): array {
        return [];
    }

    public function getStorageAnalysisContentUsageMatchesLimit(): int {
        return 10;
    }
}

final class FakeResults extends RRZE\MultisiteManager\Metrics\StorageAnalysisResultService {
    public array $current = [];

    public function getCurrentResult(): array {
        return $this->current;
    }
}

final class RecheckMetrics extends RRZE\MultisiteManager\Metrics\MetricsImplementationService {
    protected function saveCurrentSiteStorageAnalysisResult(array $analysis): void {
        $this->storageAnalysisResults->current = $analysis;
    }

    protected function clearCurrentSiteStorageAnalysisCaches(): void {
    }
}

$base = $GLOBALS['test_upload_dir'];
@mkdir($base . '/2026/11', 0777, true);
$files = ['control.pdf', 'linked-later.pdf', 'linked-later-step.pdf', 'path-only.pdf'];
$rows = [];

foreach ($files as $file) {
    file_put_contents($base . '/2026/11/' . $file, 'x');
    $rows[] = ['path' => '2026/11/' . $file, 'size_bytes' => 1];
}

// The analysis found no reference for any of the files.
$results = (new ReflectionClass(FakeResults::class))->newInstanceWithoutConstructor();
$results->current = ['orphan_files_without_content_matches' => $rows, 'orphan_file_count' => 4, 'orphan_total_bytes' => 4, 'combined_flagged_file_count' => 4, 'combined_flagged_total_bytes' => 4];
$metrics = (new ReflectionClass(RecheckMetrics::class))->newInstanceWithoutConstructor();
$implementation = RRZE\MultisiteManager\Metrics\MetricsImplementationService::class;
(new ReflectionProperty($implementation, 'path'))->setValue($metrics, new RRZE\MultisiteManager\Filesystem\Path());
(new ReflectionProperty($implementation, 'config'))->setValue($metrics, new TestConfig());
(new ReflectionProperty($implementation, 'serializedValue'))->setValue($metrics, new RRZE\MultisiteManager\Support\SafeSerializedValue());
(new ReflectionProperty($implementation, 'storageAnalysisResults'))->setValue($metrics, $results);

// Afterwards an editor links three of them: full URL, URL in a block, relative path.
$GLOBALS['wpdb']->postRows = [
    ['ID' => 11, 'post_type' => 'page', 'post_title' => 'Downloads', 'post_content' => '<a href="https://example.org/wp-content/uploads/2026/11/linked-later.pdf">PDF</a>'],
    ['ID' => 12, 'post_type' => 'post', 'post_title' => 'News', 'post_content' => '<!-- wp:file {"href":"https://example.org/wp-content/uploads/2026/11/linked-later-step.pdf"} /-->'],
    ['ID' => 13, 'post_type' => 'post', 'post_title' => 'Relative', 'post_content' => '<a href="/wp-content/uploads/2026/11/path-only.pdf">PDF</a>'],
];

$single = $metrics->deleteSiteOrphanFile(3, '2026/11/linked-later.pdf');
check(empty($single['deleted']) && is_file($base . '/2026/11/linked-later.pdf'), 'Single deletion: a file linked after the analysis must be kept: ' . (string)($single['message'] ?? ''));
check(str_contains((string)$single['message'], 'referenced'), 'The reason names the reference: ' . (string)$single['message']);

$step = $metrics->deleteSiteStorageItems(3, 'file', ['2026/11/linked-later-step.pdf', '2026/11/path-only.pdf', '2026/11/control.pdf']);
check(empty($step[0]['deleted']) && is_file($base . '/2026/11/linked-later-step.pdf'), 'AJAX step: a file linked after the analysis must be kept.');
check(empty($step[1]['deleted']) && is_file($base . '/2026/11/path-only.pdf'), 'AJAX step: a reference by site-relative URL must be found.');
check(!empty($step[2]['deleted']) && !is_file($base . '/2026/11/control.pdf'), 'Control: a file without reference stays deletable.');
check(array_column($results->current['orphan_files_without_content_matches'], 'path') === ['2026/11/linked-later.pdf', '2026/11/linked-later-step.pdf', '2026/11/path-only.pdf'], 'Only the deleted control file leaves the stored result.');
check($GLOBALS['wpdb']->contentQueries === 4, 'One content query per file (' . $GLOBALS['wpdb']->contentQueries . ').');

foreach (['linked-later.pdf', 'linked-later-step.pdf', 'path-only.pdf'] as $file) {
    @unlink($base . '/2026/11/' . $file);
}
@rmdir($base . '/2026/11');
@rmdir($base . '/2026');
@rmdir($base);

echo "PASS: files without media library entry that are linked in content after the analysis are kept; without reference they stay deletable.\n";
