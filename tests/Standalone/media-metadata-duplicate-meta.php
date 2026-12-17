<?php
/**
 * Regression 1.4.21: the media metadata analysis joined postmeta per key.
 * An attachment with a meta key stored twice (e.g. two _wp_attached_file or
 * _wp_attachment_image_alt rows) came back as two rows and was listed twice.
 * Checks against SQLite:
 * - every attachment is counted and listed once;
 * - like get_post_meta($id, $key, true) the oldest meta row counts;
 * - image sizes in _wp_attachment_metadata are not separate entries.
 * Run: php tests/Standalone/media-metadata-duplicate-meta.php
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

function rrzeMsmTestAutoload(string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';
    $path = '';

    if (str_starts_with($class, $prefix)) {
        $path = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($path)) {
            require_once $path;
        }
    }
}
spl_autoload_register('rrzeMsmTestAutoload');

function __($text, $domain = 'default') {
    return $text;
}

function number_format_i18n($number) {
    return (string)$number;
}

function current_time($type, $gmt = false) {
    return '2026-12-17 12:00:00';
}

function get_current_blog_id() {
    return 3;
}

function get_admin_url($blogId, $path = '') {
    return 'https://example.test/wp-admin/' . $path;
}

function wp_normalize_path($path) {
    return str_replace('\\', '/', (string)$path);
}

function wp_get_upload_dir() {
    return ['baseurl' => 'https://example.test/uploads'];
}

function trailingslashit($value) {
    return rtrim((string)$value, '/') . '/';
}

function wp_date($format, $timestamp) {
    return gmdate($format, (int)$timestamp);
}

function is_serialized($data) {
    return is_string($data) && preg_match('/^(a|s|i|b|d|N):/', trim($data)) === 1;
}

function rrzeMsmSqlLeft(?string $value, int $length): ?string {
    return $value === null ? null : substr($value, 0, $length);
}

function rrzeMsmSqlOctetLength(?string $value): ?int {
    return $value === null ? null : strlen($value);
}

/** Minimal wpdb on SQLite: prepare(), get_results() and the table names. */
final class MediaMetadataTestDatabase {
    public string $posts = 'wp_posts';
    public string $postmeta = 'wp_postmeta';
    public PDO $pdo;

    public function __construct() {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

        if (class_exists('Pdo\\Sqlite') && $this->pdo instanceof Pdo\Sqlite) {
            $this->pdo->createFunction('LEFT', 'rrzeMsmSqlLeft', 2);
            $this->pdo->createFunction('OCTET_LENGTH', 'rrzeMsmSqlOctetLength', 1);
        } else {
            $this->pdo->sqliteCreateFunction('LEFT', 'rrzeMsmSqlLeft', 2);
            $this->pdo->sqliteCreateFunction('OCTET_LENGTH', 'rrzeMsmSqlOctetLength', 1);
        }

        $this->pdo->exec('CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY, post_title TEXT, post_excerpt TEXT, post_content TEXT, post_type TEXT, post_mime_type TEXT, post_modified_gmt TEXT)');
        $this->pdo->exec('CREATE TABLE wp_postmeta (meta_id INTEGER PRIMARY KEY AUTOINCREMENT, post_id INTEGER, meta_key TEXT, meta_value TEXT)');
    }

    public function prepare(string $query, ...$args): string {
        $position = 0;
        $result = '';
        $length = strlen($query);
        $index = 0;

        for ($index = 0; $index < $length; $index++) {
            if ($query[$index] === '%' && $index + 1 < $length && in_array($query[$index + 1], ['d', 's'], true)) {
                $result .= $query[$index + 1] === 'd' ? (string)(int)$args[$position] : $this->pdo->quote((string)$args[$position]);
                $position++;
                $index++;
                continue;
            }
            $result .= $query[$index];
        }

        return $result;
    }

    public function get_results(string $sql): array {
        return $this->pdo->query($sql)->fetchAll(PDO::FETCH_OBJ);
    }

    public function addAttachment(int $id, string $title, string $mimeType): void {
        $statement = $this->pdo->prepare("INSERT INTO wp_posts VALUES (?, ?, '', '', 'attachment', ?, '2026-12-01 10:00:00')");
        $statement->execute([$id, $title, $mimeType]);
    }

    public function addMeta(int $postId, string $key, string $value): void {
        $statement = $this->pdo->prepare('INSERT INTO wp_postmeta (post_id, meta_key, meta_value) VALUES (?, ?, ?)');
        $statement->execute([$postId, $key, $value]);
    }
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output, not HTML.
        throw new RuntimeException($message);
    }
}

$database = new MediaMetadataTestDatabase();
$GLOBALS['wpdb'] = $database;
$sizes = serialize(['file' => '2026/12/foto.jpg', 'sizes' => [
    'thumbnail' => ['file' => 'foto-150x150.jpg'],
    'medium' => ['file' => 'foto-300x200.jpg'],
    'large' => ['file' => 'foto-1024x683.jpg'],
]]);

// Attachment 5: file, metadata and alt text stored twice; the oldest alt is empty.
$database->addAttachment(5, 'Foto', 'image/jpeg');
$database->addMeta(5, '_wp_attached_file', '2026/12/foto.jpg');
$database->addMeta(5, '_wp_attached_file', '2026/12/foto.jpg');
$database->addMeta(5, '_wp_attachment_metadata', $sizes);
$database->addMeta(5, '_wp_attachment_metadata', $sizes);
$database->addMeta(5, '_wp_attachment_image_alt', '');
$database->addMeta(5, '_wp_attachment_image_alt', 'Alternativtext');
// Attachment 6: regular image without alt text, one row per key.
$database->addAttachment(6, 'Grafik', 'image/png');
$database->addMeta(6, '_wp_attached_file', '2026/12/grafik.png');
// Attachment 7: PDF with one duplicate file row.
$database->addAttachment(7, 'Dokument', 'application/pdf');
$database->addMeta(7, '_wp_attached_file', '2026/12/dokument.pdf');
$database->addMeta(7, '_wp_attached_file', '2026/12/dokument.pdf');

$service = (new ReflectionClass(RRZE\MultisiteManager\Metrics\MediaMetadataAnalysisService::class))->newInstanceWithoutConstructor();
$getDefaultState = new ReflectionMethod($service, 'getDefaultState');
$processState = new ReflectionMethod($service, 'processState');
$state = $processState->invoke($service, $getDefaultState->invoke($service, 3));

$imageIds = array_column((array)$state['results']['images'], 'attachment_id');
$documentIds = array_column((array)$state['results']['documents'], 'attachment_id');
$entryFive = [];

foreach ((array)$state['results']['images'] as $entry) {
    if ((int)$entry['attachment_id'] === 5) {
        $entryFive = $entry;
    }
}

check($state['status'] === 'complete', 'Three attachments fit into one batch, the analysis must be complete.');
check($state['processed'] === 3, 'processed counts attachments, not joined rows: expected 3, got ' . $state['processed'] . '.');
check($state['counts']['images'] === 2, 'Two images expected, got ' . $state['counts']['images'] . '.');
check($state['counts']['documents'] === 1, 'One document expected, got ' . $state['counts']['documents'] . '.');
check(count($imageIds) === count(array_unique($imageIds)), 'An image with duplicate meta rows is listed more than once: ' . implode(', ', $imageIds) . '.');
check(count($documentIds) === 1, 'A document with a duplicate file row is listed more than once: ' . implode(', ', $documentIds) . '.');
check($imageIds === [5, 6] || $imageIds === [6, 5], 'Images 5 and 6 must be listed once each.');
check(($entryFive['fields']['alt'] ?? null) === false, 'Like get_post_meta(..., true) the oldest (empty) alt row counts.');
check(($entryFive['preview_url'] ?? '') === 'https://example.test/uploads/2026/12/foto-300x200.jpg', 'The medium size is only used as preview of the original.');

echo "PASS: media metadata analysis lists each attachment once\n";
