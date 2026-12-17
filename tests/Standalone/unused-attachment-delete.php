<?php
/**
 * Regression for deleting media library entries from the storage analysis.
 * An attachment is only deleted when the user has the object capability, the
 * stored analysis lists it as unused, it is not a featured image, site icon
 * or logo and no content reference is found immediately before deletion.
 * Run: php tests/Standalone/unused-attachment-delete.php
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

spl_autoload_register('rrzeMsmUnusedAttachmentDeleteAutoload');

function rrzeMsmUnusedAttachmentDeleteAutoload(string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';

    if (str_starts_with($class, $prefix)) {
        $path = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($path)) {
            require_once $path;
        }
    }
}

$GLOBALS['test_capabilities'] = [];
$GLOBALS['test_deleted'] = [];

function __($message, $domain = '') {
    return $message;
}

function wp_normalize_path($path) {
    return str_replace('\\', '/', (string)$path);
}

function trailingslashit($path) {
    return rtrim((string)$path, '/\\') . '/';
}

function _n($single, $plural, $number, $domain = '') {
    return (int)$number === 1 ? $single : $plural;
}

function number_format_i18n($number, $decimals = 0) {
    return (string)$number;
}

function wp_get_upload_dir() {
    return [
        'basedir' => '/srv/uploads',
        'baseurl' => 'https://example.org/wp-content/uploads',
    ];
}

function wp_get_post_parent_id($postId) {
    return (int)($GLOBALS['test_post_parents'][(int)$postId] ?? 0);
}

function get_post_type($postId = null) {
    return (string)($GLOBALS['test_post_types'][(int)$postId] ?? 'attachment');
}

function get_post($postId) {
    if (in_array((int)$postId, [10, 11, 12, 13, 14], true)) {
        $post = new WP_Post();
        $post->ID = (int)$postId;
        $post->post_type = 'attachment';
        $post->post_mime_type = 'image/jpeg';

        return $post;
    }

    return null;
}

function get_post_meta($postId, $key = '', $single = false) {
    return $key === '_wp_attached_file' ? '2026/11/file-' . (int)$postId . '.jpg' : '';
}

function get_option($name, $default = false) {
    return $GLOBALS['test_options'][$name] ?? $default;
}

function current_user_can($capability, $objectId = 0) {
    return in_array($capability . ':' . (int)$objectId, $GLOBALS['test_capabilities'], true);
}

function wp_delete_attachment($postId, $forceDelete = false) {
    $GLOBALS['test_deleted'][] = [(int)$postId, (bool)$forceDelete];

    return get_post($postId);
}

class WP_Post {
    public int $ID = 0;
    public string $post_type = '';
    public string $post_mime_type = '';
}

class TestWpdb {
    public string $postmeta = 'wp_postmeta';

    public function prepare($query, ...$args) {
        return ['query' => $query, 'args' => $args];
    }

    public function get_var($prepared) {
        return in_array('13', (array)($prepared['args'] ?? []), true) ? '99' : null;
    }
}

$GLOBALS['wpdb'] = new TestWpdb();

class UnusedAttachmentMetrics extends RRZE\MultisiteManager\Metrics\MetricsImplementationService {
    public array $analysis = [];
    public array $referencedAttachmentIds = [];
    public bool $mediaTrash = false;
    public array $removedFromAnalysis = [];

    protected function getCurrentSiteStorageAnalysisForDeletion(): mixed {
        return $this->analysis;
    }

    protected function searchCurrentSiteFileUsageMatches(string $fileUrl, string $relativePath, int $attachmentId = 0): array {
        return in_array($attachmentId, $this->referencedAttachmentIds, true) ? [['post_id' => 5]] : [];
    }

    public function isMediaTrashEnabled(): bool {
        return $this->mediaTrash;
    }

    protected function removeCurrentSiteUnusedAttachmentFromAnalysis(int $attachmentId, \WP_Post $attachment): void {
        $this->removedFromAnalysis[] = $attachmentId;
    }

    public array $leftoverCalls = [];

    protected function deleteCurrentSiteAttachmentLeftoverFiles(int $attachmentId, string $normalizedPath, array $metadata): array {
        $this->leftoverCalls[] = $attachmentId;

        return ['removed' => [], 'kept' => [['path' => '2026/11/file-10-800x600.jpg', 'message' => 'is referenced']]];
    }
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . "\n");
        exit(1);
    }
}

function deleteAttachment(UnusedAttachmentMetrics $metrics, int $attachmentId): array {
    $method = new ReflectionMethod($metrics, 'deleteCurrentSiteUnusedAttachment');

    return $method->invoke($metrics, $attachmentId);
}

$metrics = (new ReflectionClass(UnusedAttachmentMetrics::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(RRZE\MultisiteManager\Metrics\MetricsImplementationService::class, 'path'))->setValue($metrics, new RRZE\MultisiteManager\Filesystem\Path());
$metrics->analysis = [
    'unused_attachment_files' => [
        ['attachment_id' => 10],
        ['attachment_id' => 12],
        ['attachment_id' => 13],
        ['attachment_id' => 14],
    ],
];
$metrics->referencedAttachmentIds = [14];
$GLOBALS['test_capabilities'] = ['delete_post:10', 'delete_post:11', 'delete_post:13', 'delete_post:14'];

$result = deleteAttachment($metrics, 999);
check(empty($result['deleted']), 'A missing attachment was reported as deleted.');

$result = deleteAttachment($metrics, 12);
check(empty($result['deleted']), 'An attachment was deleted without the delete_post capability.');

$result = deleteAttachment($metrics, 11);
check(empty($result['deleted']), 'An attachment that the analysis does not list as unused was deleted.');

$result = deleteAttachment($metrics, 13);
check(empty($result['deleted']), 'A featured image was deleted.');

$result = deleteAttachment($metrics, 14);
check(empty($result['deleted']), 'An attachment referenced in content was deleted.');

$GLOBALS['test_options'] = ['site_icon' => '10'];
$result = deleteAttachment($metrics, 10);
check(empty($result['deleted']) && str_contains((string)$result['message'], 'site icon'), 'An attachment used as site icon was deleted.');
$GLOBALS['test_options'] = ['site_logo' => 10];
check(empty(deleteAttachment($metrics, 10)['deleted']), 'An attachment used as logo was deleted.');

// A cropped site icon or logo (attachment 99) was made from attachment 10
// ("Uploaded to" the original): the original counts as used, too.
$GLOBALS['test_options'] = ['site_icon' => 99];
$GLOBALS['test_post_parents'] = [99 => 10];
check(empty(deleteAttachment($metrics, 10)['deleted']), 'The original of a cropped site icon was deleted.');
$GLOBALS['test_options'] = ['site_logo' => 98];
$GLOBALS['test_post_parents'] = [98 => 99, 99 => 10];
check(empty(deleteAttachment($metrics, 10)['deleted']), 'The original of a crop of a crop used as logo was deleted.');
$identity = new RRZE\MultisiteManager\Metrics\SiteIdentityImageService();
check(array_keys($identity->getAttachmentIds()) === [98, 99, 10], 'The whole chain of originals counts as used.');
$GLOBALS['test_post_parents'] = [98 => 500];
$GLOBALS['test_post_types'] = [500 => 'page'];
check(array_keys($identity->getAttachmentIds()) === [98], 'A page the logo was uploaded to is no original.');
$GLOBALS['test_post_parents'] = [98 => 97, 97 => 98];
$GLOBALS['test_post_types'] = [];
check(array_keys($identity->getAttachmentIds()) === [98, 97], 'A cyclic chain of parents ends.');
$GLOBALS['test_options'] = [];
$GLOBALS['test_post_parents'] = [];

check($GLOBALS['test_deleted'] === [], 'wp_delete_attachment() ran although a check failed.');

$result = deleteAttachment($metrics, 10);
check(!empty($result['deleted']), 'An unused attachment with all permissions was not deleted.');
check($GLOBALS['test_deleted'] === [[10, true]], 'Without MEDIA_TRASH the attachment must be deleted permanently.');
check($metrics->removedFromAnalysis === [10], 'The stored analysis was not updated after deletion.');
check($metrics->leftoverCalls === [10] && ($result['leftovers_kept'][0]['path'] ?? '') === '2026/11/file-10-800x600.jpg' && str_contains((string)$result['message'], 'kept'), 'After a permanent deletion leftover image files are checked and kept ones reported.');

$GLOBALS['test_deleted'] = [];
$metrics->mediaTrash = true;
$result = deleteAttachment($metrics, 10);
check(!empty($result['deleted']) && $GLOBALS['test_deleted'] === [[10, false]], 'With MEDIA_TRASH the attachment must go to the trash.');
check(str_contains((string)$result['message'], 'trash'), 'The message does not mention the trash.');
check($metrics->leftoverCalls === [10], 'Files of an entry moved to the trash must stay.');

echo "PASS: attachment deletion requires delete_post, an unused entry in the analysis, no featured-image, site-icon or logo use and no content reference; MEDIA_TRASH is honoured.\n";
