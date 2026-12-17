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

// Standalone CLI code: no direct web access, never inside a WordPress request.
if (!defined('ABSPATH')) {
    if (PHP_SAPI !== 'cli') {
        exit;
    }
} else {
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
check(array_keys($owned) === ['2026/11/other.jpg', '2026/11/other-orig.jpg', '2026/11/other-150x150.jpg', '2026/11/other.webp', '2026/11/other-150x150.webp'], 'Owned paths include original, sizes and additional formats: ' . implode(', ', array_keys($owned)));

// The analysis index counts additional formats like the deletion check does.
$indexMetrics = (new ReflectionClass(RRZE\MultisiteManager\Metrics\MetricsImplementationService::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(RRZE\MultisiteManager\Metrics\MetricsImplementationService::class, 'path'))->setValue($indexMetrics, new RRZE\MultisiteManager\Filesystem\Path());
$index = [];
$collect = new ReflectionMethod($indexMetrics, 'collectAttachmentIndexPathsFromMetadata');
$collect->invokeArgs($indexMetrics, [&$index, ['attachment_id' => 7], ['file' => '2026/11/other.jpg', 'sizes' => ['thumbnail' => ['file' => 'other-150x150.jpg', 'sources' => ['image/webp' => ['file' => 'other-150x150.webp']]]], 'sources' => ['image/webp' => ['file' => 'other.webp']]], null]);
check(isset($index['2026/11/other.webp'], $index['2026/11/other-150x150.webp'], $index['2026/11/other-150x150.jpg']), 'The analysis index must include additional formats: ' . implode(', ', array_keys($index)));
foreach (array_keys($owned) as $path) {
    check(isset($index[$path]) || $path === '2026/11/other-orig.jpg', $path . ' is owned for deletion but missing in the analysis index.');
}

// PDF (no "file" in the metadata): the preview image and its sizes lie next to
// the PDF and belong to it (case from the live system, 15.12.2026).
$pdfIndex = [];
$pdfMetadata = ['sizes' => ['full' => ['file' => 'estudio_corona-hygienea1_eingang-pdf.jpg', 'mime-type' => 'image/jpeg'], 'thumbnail' => ['file' => 'estudio_corona-hygienea1_eingang-pdf-106x150.jpg', 'mime-type' => 'image/jpeg']], 'filesize' => 123];
$collect->invokeArgs($indexMetrics, [&$pdfIndex, ['attachment_id' => 8, 'mime_type' => 'application/pdf'], $pdfMetadata, null, '2020/04/estudio_corona-hygienea1_eingang.pdf']);
check(isset($pdfIndex['2020/04/estudio_corona-hygienea1_eingang-pdf.jpg'], $pdfIndex['2020/04/estudio_corona-hygienea1_eingang-pdf-106x150.jpg']), 'PDF preview images must be indexed in the PDF\'s directory: ' . implode(', ', array_keys($pdfIndex)));
check(!isset($pdfIndex['estudio_corona-hygienea1_eingang-pdf.jpg']), 'PDF preview images must not be indexed without directory.');
check(array_keys($finder->getOwnedPaths('2020/04/estudio_corona-hygienea1_eingang.pdf', $pdfMetadata)) === ['2020/04/estudio_corona-hygienea1_eingang.pdf', '2020/04/estudio_corona-hygienea1_eingang-pdf.jpg', '2020/04/estudio_corona-hygienea1_eingang-pdf-106x150.jpg'], 'The deletion check assigns the previews to the PDF the same way.');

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

// Finding 1: the directory of the deleted entry was replaced by a link.
$outside = sys_get_temp_dir() . '/rrze-msm-leftover-outside-' . getmypid();
@mkdir($outside, 0777, true);
@mkdir($GLOBALS['test_upload_dir'] . '/2026', 0777, true);
file_put_contents($outside . '/photo-800x600.jpg', 'keep');
@symlink($outside, $GLOBALS['test_upload_dir'] . '/2026/07');
$result = $method->invoke($metrics, 12, '2026/07/photo.jpg', []);
check($result['removed'] === [] && is_file($outside . '/photo-800x600.jpg'), 'No leftover search in a directory reached through a link.');
@unlink($GLOBALS['test_upload_dir'] . '/2026/07');
@unlink($outside . '/photo-800x600.jpg');
@rmdir($outside);
@rmdir($GLOBALS['test_upload_dir'] . '/2026');
@rmdir($GLOBALS['test_upload_dir']);

echo "PASS: leftover image files of a deleted media library entry are found by an exact pattern and removed unless owned by another entry, linked or referenced.\n";
