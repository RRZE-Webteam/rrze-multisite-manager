<?php
/**
 * Regression for deleting media library entries from the storage analysis.
 * An attachment is only deleted when the user has the object capability, the
 * stored analysis lists it as unused, it is not a featured image and no
 * content reference is found immediately before deletion.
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

function wp_get_upload_dir() {
    return [
        'basedir' => '/srv/uploads',
        'baseurl' => 'https://example.org/wp-content/uploads',
    ];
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

    protected function isMediaTrashEnabled(): bool {
        return $this->mediaTrash;
    }

    protected function removeCurrentSiteUnusedAttachmentFromAnalysis(int $attachmentId, \WP_Post $attachment): void {
        $this->removedFromAnalysis[] = $attachmentId;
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

check($GLOBALS['test_deleted'] === [], 'wp_delete_attachment() ran although a check failed.');

$result = deleteAttachment($metrics, 10);
check(!empty($result['deleted']), 'An unused attachment with all permissions was not deleted.');
check($GLOBALS['test_deleted'] === [[10, true]], 'Without MEDIA_TRASH the attachment must be deleted permanently.');
check($metrics->removedFromAnalysis === [10], 'The stored analysis was not updated after deletion.');

$GLOBALS['test_deleted'] = [];
$metrics->mediaTrash = true;
$result = deleteAttachment($metrics, 10);
check(!empty($result['deleted']) && $GLOBALS['test_deleted'] === [[10, false]], 'With MEDIA_TRASH the attachment must go to the trash.');
check(str_contains((string)$result['message'], 'trash'), 'The message does not mention the trash.');

echo "PASS: attachment deletion requires delete_post, an unused entry in the analysis, no featured-image use and no content reference; MEDIA_TRASH is honoured.\n";
