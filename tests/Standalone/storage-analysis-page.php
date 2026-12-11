<?php
/**
 * Regression for the storage analysis page template (Stage 1 of the rebuild).
 * Renders templates/site-storage-analysis-page.php with a fixed analysis for a
 * super admin and for a website admin and checks the central output:
 * - website admins see one storage value, no used-files table, no internal
 *   comparison; super admins keep their diagnosis;
 * - no "Top 10" chart, folder table with 20 rows per page and share bars;
 * - no inline script;
 * - the delete dialog carries the wording for files, media library entries
 *   and the trash setting, plus sizes on every selectable row.
 * Run: php tests/Standalone/storage-analysis-page.php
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

$GLOBALS['test_super_admin'] = false;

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

    return 'admin.php?' . http_build_query($args);
}

function get_admin_url($siteId = 0, $path = '') {
    return 'https://example.org/wp-admin/' . $path;
}

function get_option($name) {
    return $name === 'date_format' ? 'd.m.Y' : 'H:i';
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

function size_format($bytes) {
    return (string)$bytes . ' B';
}

function number_format_i18n($number, $decimals = 0) {
    return number_format((float)$number, $decimals, ',', '.');
}

function is_super_admin() {
    return $GLOBALS['test_super_admin'];
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . "\n");
        exit(1);
    }
}

function renderStoragePage(bool $superAdmin, bool $mediaTrash): string {
    $GLOBALS['test_super_admin'] = $superAdmin;
    $site_id = 7;
    $mode_class = 'rrze-msm-mode-light';
    $mode_toggle_label = 'Dark';
    $site_search_placeholder = '';
    $site_summary = ['name' => 'Test', 'url' => 'https://example.org/', 'storage' => ['used_label' => '1 GB (last measured)']];
    $site_storage_analysis_is_site_context = true;
    $site_storage_analysis_base_url = 'tools.php?page=storage';
    $site_details_url = '';
    $site_media_library_url = '';
    $show_analysis_request_notice = false;
    $storage_analysis_is_configured = true;
    $storage_analysis_tasks_allowed = true;
    $storage_analysis_status = ['orphan' => ['status' => 'complete']];
    $storage_analysis_scheduler_status = ['last_completed_at' => '2026-11-30 10:00:00', 'next_run_timestamp' => 0];
    $storage_analysis_ready = true;
    $orphan_file_delete_action = 'admin-post.php';
    $orphan_file_error = '';
    $orphan_file_delete_notice = [];
    $network_administrator_email = '';
    $debug_attachment_id = 0;
    $attachment_debug = [];
    $media_trash_enabled = $mediaTrash;
    $plugin_folder_delete_action = 'admin-post.php?action=rrze_multisite_manager_delete_plugin_folder';
    $plugin_folder_notice = [];
    $can_delete_storage_files = true;
    $row = ['path' => '2026/11/a.pdf', 'size_bytes' => 2048, 'size_label' => '2 KB', 'type_label' => 'PDF', 'file_url' => 'https://example.org/a.pdf', 'attachment_id' => 0];
    $storage_analysis = [
        'orphan_analysis_state' => 'complete',
        'actual_label' => '980 MB',
        'difference_label' => '+20 MB',
        'summary_rows' => [
            ['label' => 'Previously measured storage usage', 'value' => '1 GB'],
            ['label' => 'Found in the uploads directory', 'value' => '980 MB'],
            ['label' => 'Files', 'value' => '1.234'],
        ],
        'top_level_directories' => [['path' => '2026', 'file_count' => 10, 'size_bytes' => 900, 'size_label' => '900 MB', 'percent' => 92], ['path' => 'ws-form', 'file_count' => 7, 'size_bytes' => 200, 'size_label' => '200 KB', 'percent' => 1, 'plugin_label' => 'WS Form LITE']],
        'plugin_upload_folders' => [
            ['folder' => 'ws-form', 'plugin_label' => 'WS Form LITE', 'plugin_status' => 'inactive', 'file_count' => 7, 'size_label' => '200 KB', 'deletable' => true],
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
        'combined_flagged_file_count' => 2,
        'combined_flagged_total_label' => '6 KB',
    ];

    ob_start();
    require dirname(__DIR__, 2) . '/templates/site-storage-analysis-page.php';

    return (string)ob_get_clean();
}

$admin = renderStoragePage(false, false);
$super = renderStoragePage(true, true);

// One storage value for website admins, the comparison for super admins.
check(str_contains($admin, 'Used storage') && !str_contains($admin, 'Detected size') && !str_contains($admin, 'Last measured storage usage'), 'Website admins must see exactly one storage value.');
check(!str_contains($admin, 'Previously measured storage usage') && !str_contains($admin, '+20 MB difference'), 'Website admins must not see the internal comparison.');
check(str_contains($super, 'Detected size') && str_contains($super, 'Last measured storage usage') && str_contains($super, '+20 MB difference'), 'Super admins keep the comparison.');

// Used media files only for super admins, rendered once.
check(!str_contains($admin, 'data-table-id="used-attachment-files"'), 'Website admins must not see the list of used files.');
check(substr_count($super, 'data-table-id="used-attachment-files"') === 1, 'The used files must be rendered exactly once for super admins.');

// Removed: Top 10 chart, dead debug block, inline script.
check(!str_contains($admin, 'Top 10 storage consumers') && !str_contains($admin, 'Attachment debug'), 'Top 10 chart and dead debug block must be gone.');
check(!str_contains($admin, '<script'), 'The page must not contain inline JavaScript.');

// Folder table: 20 per page, share as bar plus text.
check(str_contains($admin, 'data-table-id="top-level-directories" data-default-per-page="20"'), 'The folder table must show 20 rows per page.');
check(str_contains($admin, 'rrze-msm-share-bar-fill" style="width: 92%;"') && str_contains($admin, '<span class="rrze-msm-share-value">92%</span>'), 'The share column needs a bar and the percentage as text.');

// Plain language and the explanation.
check(str_contains($admin, 'Files that may no longer be needed') && str_contains($admin, 'How was this checked?'), 'Plain-language heading and explanation are missing.');
check(!str_contains($admin, 'Potentially orphaned files</h2>'), 'The old technical heading must be gone.');

// Delete dialog: wording, trash flag and sizes.
check(str_contains($admin, 'data-media-trash="0"') && str_contains($super, 'data-media-trash="1"'), 'The dialog must carry the MEDIA_TRASH state.');
check(str_contains($admin, 'data-message-file=') && str_contains($admin, 'data-message-attachment-trash=') && str_contains($admin, 'id="rrze-msm-orphan-file-delete-limits"'), 'The dialog needs the wording for files, attachments, trash and the limits note.');
check(str_contains($admin, 'name="attachment_ids[]" value="9" data-size-bytes="4096"'), 'Selectable media rows need their size.');
check(str_contains($admin, 'name="relative_paths[]" value="2026/11/a.pdf" data-size-bytes="2048"'), 'Selectable file rows need their size.');

// Folder column and WordPress-style folder filter for media files without detected use.
check(str_contains($admin, 'data-sort-key="folder"') && str_contains($admin, '<tr data-folder="2025"'), 'The folder column is missing.');
check(str_contains($admin, 'class="rrze-msm-site-table-folder-filter"') && str_contains($admin, 'rrze-msm-site-table-folder-filter-apply'), 'The folder filter with its button is missing.');
check(str_contains($admin, '<option value="2026">2026 (1 file, 4096 B)</option>') && str_contains($admin, '<option value="2025">2025 (2 files, 1500 B)</option>'), 'Folder options need count and size per folder.');
check(strpos($admin, '<option value="2026">') < strpos($admin, '<option value="2025">'), 'Folders must be listed newest first.');

// Plugin folders: marked in the folder table, listed with status, deletable only when inactive.
check(str_contains($admin, 'Plugin: WS Form LITE') && str_contains($admin, 'id="rrze-msm-plugin-folders"'), 'Plugin folders must be marked and listed.');
check(substr_count($admin, 'name="action" value="rrze_multisite_manager_delete_plugin_folder"') === 1 && str_contains($admin, 'name="folder" value="ws-form"') && !str_contains($admin, 'name="folder" value="elementor"'), 'Only the folder of an inactive plugin may offer deletion.');
check(str_contains($admin, 'name="confirm_delete" value="1" required') && str_contains($admin, 'Not deletable while the plugin is active'), 'Deleting needs the confirmation; active plugins explain why not.');

echo "PASS: storage analysis page shows one storage value to website admins, hides diagnosis, removes chart and inline script, and words the delete dialog.\n";
