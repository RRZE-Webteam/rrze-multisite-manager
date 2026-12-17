<?php
/**
 * Shared fixture of the storage analysis page tests: WordPress stubs, the
 * analysis data of website 7 and the render helpers.
 */
declare(strict_types=1);

// Loaded only by the CLI tests after they define ABSPATH.
if (!defined('ABSPATH')) {
    exit;
}
if (PHP_SAPI !== 'cli') {
    exit;
}

$GLOBALS['test_super_admin'] = false;

function _x($text, $context, $domain = 'default') {
    return $text;
}


function __($text, $domain = '') {
    return $text;
}

function _n($single, $plural, $number, $domain = '') {
    return $number === 1 ? $single : $plural;
}

function esc_html($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

function esc_attr($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

function sanitize_email($email) {
    return filter_var((string)$email, FILTER_VALIDATE_EMAIL) ? (string)$email : '';
}

function esc_html__($text, $domain = '') {
    return esc_html($text);
}

function esc_attr__($text, $domain = '') {
    return esc_attr($text);
}

function esc_url($url) {
    return esc_attr($url);
}

function absint($value) {
    return abs((int)$value);
}

function sanitize_key($key) {
    return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string)$key));
}

function wp_unslash($value) {
    return $value;
}

function add_query_arg($args, $url = '') {
    if (is_string($args)) {
        return $url . '&' . $args . '=' . rawurlencode((string)func_get_arg(1));
    }

    return ($url !== '' ? $url . '&' : 'admin.php?') . http_build_query($args);
}

function admin_url($path = '') {
    return 'https://example.org/wp-admin/' . ltrim((string)$path, '/');
}

function get_admin_url($siteId = 0, $path = '') {
    return 'https://example.org/wp-admin/' . $path;
}

function get_option($name) {
    return $name === 'date_format' ? 'd.m.Y' : 'H:i';
}

function esc_url_raw($url) {
    return (string)$url;
}

function apply_filters($hook, $value) {
    return $value;
}

function mysql2date($format, $date) {
    return (string)$date;
}

function wp_date($format, $timestamp) {
    return gmdate('d.m.Y H:i', (int)$timestamp);
}

function wp_create_nonce($action) {
    return 'nonce';
}

function wp_nonce_field($action) {
    echo '<input type="hidden" name="_wpnonce" value="nonce">';
}

define('GB_IN_BYTES', 1073741824);

function size_format($bytes, $decimals = 0) {
    return (string)$bytes . ' B' . ($decimals > 0 ? '/' . $decimals : '');
}

function number_format_i18n($number, $decimals = 0) {
    return number_format((float)$number, $decimals, ',', '.');
}

function is_super_admin() {
    return $GLOBALS['test_super_admin'];
}


$GLOBALS['test_get'] = [];

function get_current_blog_id() {
    return 7;
}

/** Capabilities of the test user; $GLOBALS['test_caps'] simulates other roles, $GLOBALS['test_denied_posts'] entries without delete_post. */
function current_user_can($capability, $objectId = 0) {
    $caps = $GLOBALS['test_caps'] ?? ['manage_options', 'upload_files', 'edit_others_posts', 'delete_post'];

    if ($capability === 'delete_post' && in_array((int)$objectId, (array)($GLOBALS['test_denied_posts'] ?? []), true)) {
        return false;
    }

    return in_array($capability, $caps, true);
}

function sanitize_html_class($class) {
    return preg_replace('/[^A-Za-z0-9_-]/', '', (string)$class);
}

function sanitize_text_field($text) {
    return trim((string)$text);
}

spl_autoload_register(static function (string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';

    if (str_starts_with($class, $prefix)) {
        $path = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($path)) {
            require_once $path;
        }
    }
});

/** The manager capability needs the full configuration; not part of this test. */
class TestStoragePermissions extends RRZE\MultisiteManager\StorageAnalysisPage\Permissions {
    public function canAccessManager(): bool {
        return is_super_admin();
    }

    /** The network setting itself is covered by storage-analysis-permissions.php. */
    public function isEditorAccessEnabled(): bool {
        return (bool)($GLOBALS['test_editor_access'] ?? true);
    }
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . "\n");
        exit(1);
    }
}

function storagePageData(bool $mediaTrash): array {
    $row = ['path' => '2026/11/a.pdf', 'size_bytes' => 2048, 'size_label' => '2 KB', 'type_label' => 'PDF', 'file_url' => 'https://example.org/a.pdf', 'attachment_id' => 0];

    return [
        'site_id' => 7,
        'mode_class' => 'rrze-msm-mode-light',
        'mode_toggle_label' => 'Dark',
        'site_search_placeholder' => '',
        'site_summary' => ['name' => 'Test', 'url' => 'https://example.org/', 'storage' => ['used_label' => '1 GB (last measured)']],
        'site_storage_analysis_is_site_context' => true,
        'site_storage_analysis_base_url' => 'tools.php?page=storage',
        'site_details_url' => '',
        'site_media_library_url' => 'https://example.org/wp-admin/upload.php',
        'show_analysis_request_notice' => false,
        'storage_analysis_is_configured' => true,
        'storage_analysis_tasks_allowed' => true,
        'storage_analysis_status' => ['orphan' => ['status' => 'complete']],
        'storage_analysis_scheduler_status' => ['last_completed_at' => '2026-11-30 10:00:00', 'next_run_timestamp' => 0],
        'storage_analysis_ready' => true,
        'orphan_file_delete_action' => 'admin-post.php',
        'orphan_file_error' => '',
        'orphan_file_delete_notice' => [],
        'network_administrator_email' => '',
        'debug_attachment_id' => 0,
        'attachment_debug' => [],
        'media_trash_enabled' => $mediaTrash,
        'plugin_folder_delete_action' => 'admin-post.php?action=rrze_multisite_manager_delete_plugin_folder',
        'plugin_folder_notice' => [],
        'can_delete_storage_files' => true,
        'can_delete_storage_attachments' => true,
        'media_metadata_analysis' => ['status' => 'complete', 'counts' => ['images' => 3, 'documents' => 1, 'spreadsheets' => 0, 'audio_video' => 0], 'results' => []],
        'storage_analysis' => [
            'orphan_analysis_state' => 'complete',
            'actual_label' => '980 MB',
            'difference_label' => '+20 MB',
            'total_files' => 1234,
            'total_directories' => 12,
            'attachment_stats' => ['attachment_count' => 40, 'derived_variant_count' => 120, 'media_types' => [
                'images' => ['count' => 30, 'bytes' => 900000],
                'video' => ['count' => 0, 'bytes' => 0],
                'documents' => ['count' => 10, 'bytes' => 50000],
            ]],
            'top_level_directories' => [['path' => '2026', 'file_count' => 10, 'size_bytes' => 900, 'size_label' => '900 MB', 'percent' => 92], ['path' => 'ws-form', 'file_count' => 7, 'size_bytes' => 200, 'size_label' => '200 KB', 'percent' => 1, 'plugin_label' => 'WS Form LITE']],
            'plugin_upload_folders' => [
                ['folder' => 'ws-form', 'plugin_label' => 'WS Form LITE', 'plugin_status' => 'inactive', 'file_count' => 7, 'size_bytes' => 204800, 'size_label' => '200 KB', 'deletable' => true],
                ['folder' => 'elementor', 'plugin_label' => 'Elementor', 'plugin_status' => 'active', 'file_count' => 3, 'size_label' => '1 MB', 'deletable' => false],
            ],
            'largest_files' => [$row],
            'used_attachment_files' => [array_merge($row, ['attachment_id' => 5, 'content_usage_label' => '1 post'])],
            'largest_orphan_files' => [$row],
            'orphan_files_found_in_content' => [],
            'orphan_files_without_content_matches' => [$row],
            'unused_attachment_files' => [
                array_merge($row, ['attachment_id' => 9, 'path' => '2026/11/b.jpg', 'size_bytes' => 4096]),
                array_merge($row, ['attachment_id' => 8, 'path' => '2025/03/c.jpg', 'size_bytes' => 1000]),
                array_merge($row, ['attachment_id' => 7, 'path' => '2025/04/d.jpg', 'size_bytes' => 500]),
            ],
            'unused_attachment_file_count' => 3,
            'unused_attachment_total_bytes' => 5596,
            'combined_flagged_file_count' => 2,
            'combined_flagged_total_label' => '6 KB',
        ],
    ];
}

function renderStoragePage(bool $superAdmin, bool $mediaTrash, string $tab = '', array $extraGet = [], array $extraData = []): string {
    $GLOBALS['test_super_admin'] = $superAdmin;
    $_GET = array_merge($tab !== '' ? ['storage_tab' => $tab] : [], $extraGet);
    $permissions = new TestStoragePermissions((new ReflectionClass(RRZE\MultisiteManager\Config::class))->newInstanceWithoutConstructor());

    return (new RRZE\MultisiteManager\StorageAnalysisPage($permissions))->render(array_merge(storagePageData($mediaTrash), $extraData));
}

/** Page with a changed analysis: keys in $analysis replace those of the fixture, $data replaces top-level keys. */
function renderStorageVariant(bool $superAdmin, string $tab, array $get, array $analysis, array $data = []): string {
    $fixture = storagePageData(false);

    return renderStoragePage($superAdmin, false, $tab, $get, array_merge($data, ['storage_analysis' => array_merge($fixture['storage_analysis'], $analysis)]));
}

function get_main_site_id() {
    return 1;
}
