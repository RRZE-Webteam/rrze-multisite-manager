<?php
/**
 * Regression for the editor access to the local analyses (task 1.1.5):
 * Permissions with super admin, administrator, editor (network setting on,
 * off, never saved) and author; the Config getter of the setting; the menu
 * capability; and the gate of the bulk deletion (media library entries also
 * for editors, files without entry only for administrators).
 * Run: php tests/Standalone/storage-analysis-permissions.php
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

const ROLE_CAPS = [
    'super' => [],
    'administrator' => ['manage_options', 'upload_files', 'edit_others_posts', 'delete_post'],
    'editor' => ['upload_files', 'edit_others_posts', 'delete_post'],
    'author' => ['upload_files', 'delete_post'],
];

$GLOBALS['test_role'] = 'administrator';
$GLOBALS['test_options'] = [];

function is_super_admin(): bool {
    return $GLOBALS['test_role'] === 'super';
}

function current_user_can($capability, ...$args): bool {
    return is_super_admin() || in_array($capability, ROLE_CAPS[$GLOBALS['test_role']], true);
}

function get_current_blog_id(): int {
    return 7;
}

function get_site_option($name, $default = false) {
    return $GLOBALS['test_options'];
}

function sanitize_email($email): string {
    return filter_var((string)$email, FILTER_VALIDATE_EMAIL) ? (string)$email : '';
}

function get_current_network_id(): int {
    return 1;
}

function get_network_option($networkId, $name, $default = false) {
    return $name === 'admin_email' ? 'network-admin@example.test' : $default;
}

function __($text, $domain = '') {
    return $text;
}

class TestJsonExit extends RuntimeException {
}

function wp_send_json_error($data = null, $status = null): void {
    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output, not HTML.
    throw new TestJsonExit('error ' . (string)$status);
}

function check_ajax_referer($action, $field): void {
    throw new TestJsonExit('authorized');
}

function absint($value): int {
    return abs((int)$value);
}

function sanitize_key($key): string {
    return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string)$key));
}

function sanitize_text_field($text): string {
    return trim((string)$text);
}

function wp_unslash($value) {
    return $value;
}

function assertSame($expected, $actual, string $message): void {
    if ($expected !== $actual) {
        fwrite(STDERR, 'FAIL: ' . $message . ' (expected ' . var_export($expected, true) . ', got ' . var_export($actual, true) . ")\n");
        exit(1);
    }
}

$config = (new ReflectionClass(RRZE\MultisiteManager\Config::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(RRZE\MultisiteManager\Config::class, 'config'))->setValue($config, [
    'option_name' => 'rrze-multisite-manager',
    'menu_settings' => ['capability' => 'rrze_multisite_manager_access'],
]);
$permissions = new RRZE\MultisiteManager\StorageAnalysisPage\Permissions($config);

// The network setting: on by default while never saved, then as saved.
$GLOBALS['test_options'] = [];
assertSame(true, $config->isLocalAnalysisEditorAccessEnabled(), 'Editor access is on while the setting was never saved');
$GLOBALS['test_options'] = ['monitoring_show_local_analysis_request_notice' => 1];
assertSame(true, $config->isLocalAnalysisEditorAccessEnabled(), 'Saved options from before the setting keep the default');
$GLOBALS['test_options'] = ['monitoring_local_analysis_editor_access' => 0];
assertSame(false, $config->isLocalAnalysisEditorAccessEnabled(), 'A saved "off" switches editor access off');
$GLOBALS['test_options'] = ['monitoring_local_analysis_editor_access' => 1];
assertSame(true, $config->isLocalAnalysisEditorAccessEnabled(), 'A saved "on" keeps editor access on');

// Address of the request notice: setting, otherwise network administrator.
$GLOBALS['test_options'] = [];
assertSame('network-admin@example.test', $config->getLocalAnalysisRequestEmail(), 'Without setting the network administrator address is used');
$GLOBALS['test_options'] = ['monitoring_local_analysis_request_email' => 'webteam@example.test'];
assertSame('webteam@example.test', $config->getLocalAnalysisRequestEmail(), 'The configured request address is used');
$GLOBALS['test_options'] = ['monitoring_local_analysis_request_email' => 'no address'];
assertSame('network-admin@example.test', $config->getLocalAnalysisRequestEmail(), 'An invalid address falls back to the network administrator');

/** @return array<string, bool|string> */
function matrix($permissions): array {
    return [
        'storage' => $permissions->canViewStorageAnalysis(7),
        'shortcodes' => $permissions->canViewShortcodeBlockAnalysis(7),
        'files' => $permissions->canDeleteFiles(7),
        'attachments' => $permissions->canDeleteAttachments(7),
        'request' => $permissions->canRequestAnalysis(),
        'media-unused' => $permissions->canSeeCategory('media-unused', 7),
        'variants' => $permissions->canSeeCategory('variants', 7),
        'deletable' => $permissions->canSeeCategory('deletable', 7),
        'plugin-folders' => $permissions->canSeeCategory('plugin-folders', 7),
        'menu' => $permissions->getLocalMenuCapability(),
    ];
}

$GLOBALS['test_options'] = ['monitoring_local_analysis_editor_access' => 1];

$GLOBALS['test_role'] = 'editor';
assertSame(
    ['storage' => true, 'shortcodes' => true, 'files' => false, 'attachments' => true, 'request' => false, 'media-unused' => true, 'variants' => true, 'deletable' => false, 'plugin-folders' => false, 'menu' => 'upload_files'],
    matrix($permissions),
    'Editor with access: both pages, media library categories, delete attachments only, no requests'
);
assertSame(false, $permissions->isLocalEditor(8), 'Editor access applies only to the current website');

$GLOBALS['test_role'] = 'author';
assertSame(
    ['storage' => false, 'shortcodes' => false, 'files' => false, 'attachments' => false, 'request' => false, 'media-unused' => false, 'variants' => false, 'deletable' => false, 'plugin-folders' => false, 'menu' => 'upload_files'],
    matrix($permissions),
    'Authors get no access (the Tools entry is registered only for administrators and editors)'
);

$GLOBALS['test_role'] = 'administrator';
assertSame(
    ['storage' => true, 'shortcodes' => true, 'files' => true, 'attachments' => true, 'request' => false, 'media-unused' => true, 'variants' => true, 'deletable' => true, 'plugin-folders' => true, 'menu' => 'upload_files'],
    matrix($permissions),
    'Administrators keep their rights'
);

$GLOBALS['test_role'] = 'super';
assertSame(true, $permissions->canDeleteFiles(7) && $permissions->canDeleteAttachments(7) && $permissions->canSeeCategory('used', 7), 'Super admins keep all rights');

$GLOBALS['test_options'] = ['monitoring_local_analysis_editor_access' => 0];
$GLOBALS['test_role'] = 'editor';
assertSame(
    ['storage' => false, 'shortcodes' => false, 'files' => false, 'attachments' => false, 'request' => false, 'media-unused' => false, 'variants' => false, 'deletable' => false, 'plugin-folders' => false, 'menu' => 'manage_options'],
    matrix($permissions),
    'Editor access switched off: no access, menu capability manage_options'
);
$GLOBALS['test_role'] = 'administrator';
assertSame(true, $permissions->canViewStorageAnalysis(7) && $permissions->canDeleteFiles(7), 'Administrators do not depend on the setting');

// Bulk deletion gate: editors pass for media library entries only.
$handler = new RRZE\MultisiteManager\StorageAnalysisPage\BulkDeleteHandler((new ReflectionClass(RRZE\MultisiteManager\MetricsService::class))->newInstanceWithoutConstructor(), $permissions);

/** Outcome of the permission gate: "authorized" or "error 403". */
function bulkGate($handler, string $kind): string {
    $_POST = ['site_id' => '7', 'kind' => $kind, 'items' => ['9'], 'nonce' => 'x'];

    try {
        $handler->handle();
    } catch (TestJsonExit $exit) {
        return $exit->getMessage();
    }

    return 'no exit';
}

$GLOBALS['test_options'] = ['monitoring_local_analysis_editor_access' => 1];
$GLOBALS['test_role'] = 'editor';
assertSame('authorized', bulkGate($handler, 'attachment'), 'Editors may bulk-delete media library entries (each checked with delete_post)');
assertSame('error 403', bulkGate($handler, 'file'), 'Editors must not bulk-delete files without a media library entry');
$GLOBALS['test_role'] = 'author';
assertSame('error 403', bulkGate($handler, 'attachment'), 'Authors must not bulk-delete');
$GLOBALS['test_role'] = 'administrator';
assertSame('authorized', bulkGate($handler, 'file'), 'Administrators may bulk-delete files');

echo "OK storage-analysis-permissions\n";
