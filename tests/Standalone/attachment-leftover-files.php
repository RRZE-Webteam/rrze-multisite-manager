<?php
/**
 * Regression for leftover image files after deleting a media library entry:
 * wp_delete_attachment() only removes files listed in the metadata. Files
 * matching the exact pattern <base>[-WxH|-scaled|-rotated][@2x].<image ext>
 * are removed afterwards unless another entry owns them, they are symbolic
 * links or content references them.
 * Run: php tests/Standalone/attachment-leftover-files.php
 */
declare(strict_types=1);

if (defined('ABSPATH')) {
    throw new RuntimeException('Run this test in a separate PHP process, outside WordPress.');
}
define('ABSPATH', __DIR__ . '/');

spl_autoload_register(static function (string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';

    if (str_starts_with($class, $prefix)) {
        $path = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($path)) {
            require_once $path;
        }
    }
});

$GLOBALS['test_upload_dir'] = sys_get_temp_dir() . '/rrze-msm-leftover-' . getmypid();

function __($text, $domain = 'default') {
    return $text;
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

function wp_delete_file($file) {
    @unlink($file);
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . "\n");
        exit(1);
    }
}

// 1. Base name and exact pattern.
$finder = new RRZE\MultisiteManager\Metrics\AttachmentLeftoverFiles();
check($finder->getBaseName('2026/11/photo-scaled.jpg', ['original_image' => 'photo.jpg']) === 'photo', 'The base name comes from original_image.');
check($finder->getBaseName('2026/11/photo-scaled.jpg', []) === 'photo', 'A trailing -scaled is removed.');
check($finder->getBaseName('2026/11/my.photo.png', []) === 'my.photo', 'Dots inside the name stay.');
$pattern = $finder->getPattern('photo');

foreach (['photo.jpg', 'photo-150x150.jpg', 'photo-150x150@2x.png', 'photo@2x.jpg', 'photo-scaled.jpeg', 'photo-rotated.jpg', 'photo.webp', 'photo-300x200.avif', 'PHOTO-1x1.JPG'] as $name) {
    check(preg_match($pattern, $name) === 1, $name . ' must match the leftover pattern.');
}

foreach (['photograph.jpg', 'photo-1.jpg', 'photo-150x150-300x200.jpg', 'photo.pdf', 'photo-150x150.jpg.bak', 'other-photo-150x150.jpg', 'photo-e1700000000000.jpg'] as $name) {
    check(preg_match($pattern, $name) !== 1, $name . ' must not match the leftover pattern.');
}

$owned = $finder->getOwnedPaths('2026/11/other.jpg', ['original_image' => 'other-orig.jpg', 'sizes' => ['thumbnail' => ['file' => 'other-150x150.jpg', 'sources' => ['image/webp' => ['file' => 'other-150x150.webp']]]], 'sources' => ['image/webp' => ['file' => 'other.webp']]]);
check(array_keys($owned) === ['2026/11/other.jpg', '2026/11/other-orig.jpg', '2026/11/other.webp', '2026/11/other-150x150.jpg', '2026/11/other-150x150.webp'], 'Owned paths include original, sizes and additional formats: ' . implode(', ', array_keys($owned)));

// 2. Removal after deletion.
final class LeftoverMetrics extends RRZE\MultisiteManager\Metrics\MetricsImplementationService {
    public array $removedFromAnalysis = [];
    public array $ownedRequests = [];

    protected function getCurrentSiteAttachmentOwnedPathsInDirectory(string $relativeDir, int $excludeAttachmentId): array {
        $this->ownedRequests[] = [$relativeDir, $excludeAttachmentId];

        return ['2026/11/photo-300x200.jpg' => true];
    }

    protected function searchCurrentSiteFileUsageMatches(string $fileUrl, string $relativePath, int $attachmentId = 0): array {
        return $relativePath === '2026/11/photo-1024x768.jpg' ? [['post_id' => 3]] : [];
    }

    protected function removeCurrentSiteOrphanFileFromAnalysis(string $relativePath, int $sizeBytes): void {
        $this->removedFromAnalysis[] = $relativePath;
    }
}

$dir = $GLOBALS['test_upload_dir'] . '/2026/11';
@mkdir($dir, 0777, true);
foreach (['photo-800x600.jpg', 'photo.webp', 'photo-300x200.jpg', 'photo-1024x768.jpg', 'photograph.jpg', 'photo-1.jpg'] as $name) {
    file_put_contents($dir . '/' . $name, 'x');
}
file_put_contents(sys_get_temp_dir() . '/rrze-msm-leftover-target-' . getmypid() . '.jpg', 'secret');
@symlink(sys_get_temp_dir() . '/rrze-msm-leftover-target-' . getmypid() . '.jpg', $dir . '/photo-640x480.jpg');

$metrics = (new ReflectionClass(LeftoverMetrics::class))->newInstanceWithoutConstructor();
$method = new ReflectionMethod($metrics, 'deleteCurrentSiteAttachmentLeftoverFiles');
$result = $method->invoke($metrics, 10, '2026/11/photo-scaled.jpg', ['original_image' => 'photo.jpg']);
$kept = [];
foreach ($result['kept'] as $entry) {
    $kept[$entry['path']] = $entry['message'];
}

check($result['removed'] === ['2026/11/photo-800x600.jpg', '2026/11/photo.webp'], 'Unlisted variants and formats of the deleted entry are removed: ' . implode(', ', $result['removed']));
check(!is_file($dir . '/photo-800x600.jpg') && !is_file($dir . '/photo.webp'), 'The removed files are gone.');
check($metrics->removedFromAnalysis === $result['removed'], 'Removed files leave the stored analysis.');
check(isset($kept['2026/11/photo-300x200.jpg']) && is_file($dir . '/photo-300x200.jpg'), 'A file another entry owns is kept.');
check(isset($kept['2026/11/photo-1024x768.jpg']) && is_file($dir . '/photo-1024x768.jpg'), 'A referenced file is kept.');
check(isset($kept['2026/11/photo-640x480.jpg']) && is_link($dir . '/photo-640x480.jpg') && is_file(sys_get_temp_dir() . '/rrze-msm-leftover-target-' . getmypid() . '.jpg'), 'A symbolic link is kept, its target untouched.');
check(is_file($dir . '/photograph.jpg') && is_file($dir . '/photo-1.jpg'), 'Files outside the pattern are untouched.');
check($metrics->ownedRequests === [['2026/11', 10]], 'Owned paths of other entries are read once per deletion, excluding the deleted entry.');

foreach (['photo-300x200.jpg', 'photo-1024x768.jpg', 'photograph.jpg', 'photo-1.jpg', 'photo-640x480.jpg'] as $name) {
    @unlink($dir . '/' . $name);
}
@unlink(sys_get_temp_dir() . '/rrze-msm-leftover-target-' . getmypid() . '.jpg');
@rmdir($dir);
@rmdir(dirname($dir));
@rmdir($GLOBALS['test_upload_dir']);

$metrics->ownedRequests = [];
check($method->invoke($metrics, 11, '2026/11/none.jpg', []) === ['removed' => [], 'kept' => []] && $metrics->ownedRequests === [], 'Without candidates nothing is queried.');

echo "PASS: leftover image files of a deleted media library entry are found by an exact pattern and removed unless owned by another entry, linked or referenced.\n";
