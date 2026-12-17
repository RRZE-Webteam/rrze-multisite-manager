<?php
/**
 * Regression for the registered image sizes of the storage analysis.
 * In its own request context a website uses and stores its live list; in a
 * collective run (switch_to_blog() from the main site) the stored list is
 * used, and without a valid stored list the sizes are unknown, so no image
 * variant is flagged as unregistered.
 * Run: php tests/Standalone/registered-image-sizes.php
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

spl_autoload_register(function (string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';

    if (str_starts_with($class, $prefix)) {
        $path = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($path)) {
            require_once $path;
        }
    }
});

$GLOBALS['test_blog'] = 1;
$GLOBALS['test_options'] = [];
$GLOBALS['test_live_sizes'] = [];
$GLOBALS['test_writes'] = 0;

function get_current_blog_id() {
    return $GLOBALS['test_blog'];
}

function get_option($name, $default = false) {
    return $GLOBALS['test_options'][$GLOBALS['test_blog']][$name] ?? $default;
}

function update_option($name, $value, $autoload = null) {
    $GLOBALS['test_writes']++;
    $GLOBALS['test_options'][$GLOBALS['test_blog']][$name] = $value;

    return true;
}

function __($text, $domain = 'default') {
    return $text;
}

function wp_doing_ajax() {
    return false;
}

function wp_get_registered_image_subsizes() {
    return $GLOBALS['test_live_sizes'];
}

/** Simulates switch_to_blog(): the request belongs to the first website on the stack. */
function switchTo(int $siteId): void {
    $GLOBALS['_wp_switched_stack'][] = $GLOBALS['test_blog'];
    $GLOBALS['test_blog'] = $siteId;
}

function restoreBlog(): void {
    $GLOBALS['test_blog'] = array_pop($GLOBALS['_wp_switched_stack']);
}

function wp_normalize_path($path) {
    return str_replace('\\', '/', (string)$path);
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . "\n");
        exit(1);
    }
}

$store = new RRZE\MultisiteManager\Metrics\RegisteredImageSizeStore();
$GLOBALS['test_options'] = [1 => ['stylesheet' => 'main-theme'], 7 => ['stylesheet' => 'fau-theme']];

// Website 7 in its own request: live list of its theme, stored with the theme.
$GLOBALS['test_blog'] = 7;
$GLOBALS['_wp_switched_stack'] = [];
$GLOBALS['test_live_sizes'] = ['thumbnail' => [], 'medium' => [], 'fau-hero' => []];
check($store->isOwnRequestContext(), 'A request without switch_to_blog() is the own context.');
check($store->getSlugsForCurrentSite() === ['fau-hero' => true, 'medium' => true, 'thumbnail' => true], 'The own context uses the live list.');
check(($GLOBALS['test_options'][7]['rrze_msm_registered_image_sizes']['theme'] ?? '') === 'fau-theme', 'The live list is stored with the theme.');
$writes = $GLOBALS['test_writes'];
$store->captureCurrentSite();
check($GLOBALS['test_writes'] === $writes, 'An unchanged list must not be written again.');

// Collective run: main site request, switched to website 7. The live list belongs to the main site.
$GLOBALS['test_blog'] = 1;
$GLOBALS['test_live_sizes'] = ['thumbnail' => [], 'medium' => [], 'main-banner' => []];
switchTo(7);
check(!$store->isOwnRequestContext(), 'switch_to_blog() from the main site is not the own context.');
check($store->getSlugsForCurrentSite() === ['fau-hero' => true, 'medium' => true, 'thumbnail' => true], 'A collective run must use the stored list of the website, not the live list of the main site.');
check(($GLOBALS['test_options'][7]['rrze_msm_registered_image_sizes']['slugs'] ?? []) === ['fau-hero', 'medium', 'thumbnail'], 'A collective run must not overwrite the stored list.');

// Theme switched since the list was stored: unknown.
$GLOBALS['test_options'][7]['stylesheet'] = 'other-theme';
check($store->getSlugsForCurrentSite() === null, 'A stored list of another theme must count as unknown.');
$GLOBALS['test_options'][7]['stylesheet'] = 'fau-theme';
restoreBlog();

// Website without stored list in a collective run: unknown.
switchTo(9);
check($store->getSlugsForCurrentSite() === null, 'Without stored list the sizes are unknown.');
restoreBlog();

// switch_to_blog() to the own website stays the own context (individual run in its own Cron).
$GLOBALS['test_blog'] = 7;
$GLOBALS['test_live_sizes'] = ['thumbnail' => [], 'fau-hero' => []];
switchTo(7);
check($store->isOwnRequestContext() && $store->getSlugsForCurrentSite() === ['fau-hero' => true, 'thumbnail' => true], 'A switch to the own website keeps the live list.');
restoreBlog();

// Unknown sizes flag nothing; known sizes flag only unregistered slugs.
$metrics = (new ReflectionClass(RRZE\MultisiteManager\Metrics\MetricsImplementationService::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(RRZE\MultisiteManager\Metrics\MetricsImplementationService::class, 'path'))->setValue($metrics, new RRZE\MultisiteManager\Filesystem\Path());
$collect = new ReflectionMethod($metrics, 'collectAttachmentIndexPathsFromMetadata');
$metadata = ['file' => '2026/11/a.jpg', 'sizes' => ['thumbnail' => ['file' => 'a-150x150.jpg'], 'old-theme-size' => ['file' => 'a-800x400.jpg']]];
$base = ['attachment_id' => 5, 'mime_type' => 'image/jpeg'];
$index = [];
$collect->invokeArgs($metrics, [&$index, $base, $metadata, null]);
check(empty($index['2026/11/a-800x400.jpg']['is_unregistered_image_size']) && empty($index['2026/11/a-150x150.jpg']['is_unregistered_image_size']), 'Unknown sizes must not flag any variant.');
$index = [];
$collect->invokeArgs($metrics, [&$index, $base, $metadata, ['thumbnail' => true]]);
check(!empty($index['2026/11/a-800x400.jpg']['is_unregistered_image_size']) && empty($index['2026/11/a-150x150.jpg']['is_unregistered_image_size']), 'Known sizes must flag only unregistered variants.');

// Dimensions (1.4.15-44): stored with the list, and a record from before is completed once.
$GLOBALS['test_blog'] = 7;
$GLOBALS['_wp_switched_stack'] = [];
$GLOBALS['test_options'][7]['rrze_msm_registered_image_sizes'] = ['slugs' => ['fau-hero', 'thumbnail'], 'theme' => 'fau-theme', 'captured_at' => 100];
$GLOBALS['test_live_sizes'] = ['thumbnail' => ['width' => 150, 'height' => 150, 'crop' => true], 'fau-hero' => ['width' => 2048, 'height' => 512, 'crop' => true]];
$GLOBALS['test_blog'] = 1;
switchTo(7);
$old = $store->getSizesForCurrentSite();
check($old !== null && $old['sizes'] === ['fau-hero' => [], 'thumbnail' => []] && $old['captured_at'] === 100 && !$old['is_live'], 'A record without dimensions still lists its sizes.');
restoreBlog();
$GLOBALS['test_blog'] = 7;
$writes = $GLOBALS['test_writes'];
$store->captureCurrentSite();
check($GLOBALS['test_writes'] === $writes + 1 && ($GLOBALS['test_options'][7]['rrze_msm_registered_image_sizes']['sizes']['fau-hero']['width'] ?? 0) === 2048, 'A record without dimensions is completed by the next admin request.');
$store->captureCurrentSite();
check($GLOBALS['test_writes'] === $writes + 1, 'A completed record is not written again.');

// Website details run in the network admin (main site, switched to website 7):
// they show the sizes website 7 stored, not the live sizes of the main site.
$GLOBALS['test_blog'] = 1;
$GLOBALS['test_live_sizes'] = ['thumbnail' => ['width' => 150, 'height' => 150, 'crop' => true], 'herobanner' => ['width' => 1260, 'height' => 182, 'crop' => true]];
switchTo(7);
$details = (new ReflectionMethod($metrics, 'getCurrentSiteImageSizes'))->invoke($metrics);
check($details['known'] && !$details['is_live'] && array_column($details['rows'], 'slug') === ['fau-hero', 'thumbnail'], 'The details show the stored sizes of the website: ' . json_encode(array_column($details['rows'], 'slug')));
check($details['rows'][0]['width'] === 2048 && $details['rows'][0]['has_dimensions'], 'The details show the stored dimensions.');
restoreBlog();
switchTo(9);
$details = (new ReflectionMethod($metrics, 'getCurrentSiteImageSizes'))->invoke($metrics);
check(!$details['known'] && $details['rows'] === [], 'Without a stored list the details show no sizes of the main site.');
restoreBlog();

echo "PASS: registered image sizes come from the website's own context; collective runs use the stored list, otherwise the sizes are unknown and nothing is flagged.\n";
