<?php
/**
 * Regression for plugin folders in the uploads directory.
 * - Config::getStoragePluginUploadFolders() uses the defaults without a saved
 *   setting and an empty saved list as "none".
 * - Settings::sanitizePluginFolderMap() keeps valid rows only (no paths, no
 *   reserved "sites", no duplicates, no empty rows).
 * - PluginUploadFolderService::applyToAnalysis() removes files in plugin
 *   folders from the unused lists, lowers the counters, lists the folders
 *   with plugin and status and leaves out deleted folders.
 * - deleteFolder() refuses folders of active plugins and unknown folders,
 *   deletes the folder of an inactive plugin completely and does not follow
 *   symbolic links.
 * Run: php tests/Standalone/plugin-upload-folders.php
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
define('HOUR_IN_SECONDS', 3600);

spl_autoload_register(static function (string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';

    if (str_starts_with($class, $prefix)) {
        $path = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($path)) {
            require_once $path;
        }
    }
});

$root = sys_get_temp_dir() . '/rrze-msm-plugin-folders-' . getmypid();
$GLOBALS['test_options'] = [];
$GLOBALS['test_blog'] = 1;
$GLOBALS['test_active'] = ['ws-form/ws-form.php'];

function __($text, $domain = '') {
    return $text;
}

function get_site_option($name, $default = false) {
    return $GLOBALS['test_options'][$name] ?? $default;
}

function sanitize_text_field($value) {
    return trim(strip_tags((string)$value));
}

function size_format($bytes) {
    return (string)$bytes . ' B';
}

function wp_normalize_path($path) {
    return str_replace('\\', '/', (string)$path);
}

function get_current_blog_id() {
    return $GLOBALS['test_blog'];
}

function switch_to_blog($id) {
    $GLOBALS['test_blog'] = (int)$id;
}

function restore_current_blog() {
    $GLOBALS['test_blog'] = 1;
}

function wp_get_upload_dir() {
    return ['basedir' => $GLOBALS['test_uploads'][$GLOBALS['test_blog']] ?? ''];
}

function get_plugins() {
    return [
        'ws-form/ws-form.php' => ['Name' => 'WS Form LITE'],
        'ws-form-pro/ws-form.php' => ['Name' => 'WS Form PRO'],
        'ws-formular/x.php' => ['Name' => 'Other plugin with similar name'],
        'elementor/elementor.php' => ['Name' => 'Elementor'],
        'akismet/akismet.php' => ['Name' => 'Akismet'],
    ] + ($GLOBALS['test_extra_plugins'] ?? []);
}

function _n($single, $plural, $number, $domain = '') {
    return (int)$number === 1 ? $single : $plural;
}

function number_format_i18n($number, $decimals = 0) {
    return number_format((float)$number, $decimals);
}

function is_plugin_active($file) {
    return in_array($file, $GLOBALS['test_active'], true);
}

function esc_attr($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

function esc_html($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

function esc_html__($text, $domain = '') {
    return esc_html($text);
}

function selected($selected, $current, $echo = true) {
    return (string)$selected === (string)$current ? 'selected="selected"' : '';
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . "\n");
        exit(1);
    }
}

function put(string $path, int $bytes): void {
    if (!is_dir(dirname($path))) {
        mkdir(dirname($path), 0777, true);
    }

    file_put_contents($path, str_repeat('x', $bytes));
}

function removeTree(string $path): void {
    if (is_link($path) || is_file($path)) {
        unlink($path);
        return;
    }

    if (!is_dir($path)) {
        return;
    }

    foreach (array_diff((array)scandir($path), ['.', '..']) as $entry) {
        removeTree($path . '/' . $entry);
    }

    rmdir($path);
}

$config = (new ReflectionClass(RRZE\MultisiteManager\Config::class))->newInstanceWithoutConstructor();
(new ReflectionProperty($config, 'config'))->setValue($config, ['option_name' => 'rrze-multisite-manager']);

// 1. Defaults and saved setting
$map = $config->getStoragePluginUploadFolders();
check(($map['ws-form'] ?? '') === 'ws-form' && ($map['wpforms'] ?? '') === 'wpforms' && count($map) === count(array_unique(array_column(RRZE\MultisiteManager\Config::STORAGE_PLUGIN_UPLOAD_FOLDER_DEFAULTS, 'folder'))), 'Without a saved setting the defaults apply, one plugin per folder.');
check(count(RRZE\MultisiteManager\Config::STORAGE_PLUGIN_UPLOAD_FOLDER_DEFAULTS) === count($map), 'The defaults must not contain a folder twice.');
$GLOBALS['test_options']['rrze-multisite-manager'] = ['monitoring_storage_analysis_plugin_upload_folders' => []];
check($config->getStoragePluginUploadFolders() === [], 'An empty saved list means no plugin folders.');
$GLOBALS['test_options']['rrze-multisite-manager'] = ['monitoring_storage_analysis_plugin_upload_folders' => [
    ['folder' => 'ws-form', 'plugin' => 'ws-form'],
    ['folder' => 'elementor', 'plugin' => 'elementor'],
    ['folder' => 'ws-form', 'plugin' => 'akismet'],
    ['folder' => 'sites', 'plugin' => 'akismet'],
    ['folder' => '_protected', 'plugin' => 'rrze-ac'],
]];
check($config->getStoragePluginUploadFolders() === ['ws-form' => 'ws-form', 'elementor' => 'elementor'], 'One assignment per folder (first row wins, older saved lists); "sites" is reserved, "_protected" is a protected folder.');

// 2. Sanitising the setting
$settings = (new ReflectionClass(RRZE\MultisiteManager\Settings::class))->newInstanceWithoutConstructor();
$sanitize = new ReflectionMethod($settings, 'sanitizePluginFolderMap');
$clean = $sanitize->invoke($settings, [
    ['folder' => ' ws-form/ ', 'plugin' => 'ws-form'],
    ['folder' => 'ws-form', 'plugin' => 'ws-form-pro'],
    ['folder' => '../etc', 'plugin' => 'ws-form'],
    ['folder' => 'a/b', 'plugin' => 'ws-form'],
    ['folder' => 'sites', 'plugin' => 'ws-form'],
    ['folder' => 'elementor', 'plugin' => ''],
    ['folder' => '', 'plugin' => ''],
    ['folder' => 'wpforms', 'plugin' => 'wpforms-lite'],
    ['folder' => '_protected', 'plugin' => 'rrze-ac'],
    'garbage',
    '__present' => '1',
]);
check($clean === [['folder' => 'ws-form', 'plugin' => 'ws-form'], ['folder' => 'wpforms', 'plugin' => 'wpforms-lite']], 'Unexpected sanitised rows: ' . json_encode($clean));

// Rendering: one row per entry, no extra empty rows, a template for "Add folder".
$render = new ReflectionMethod($settings, 'renderPluginFolderMapInput');
ob_start();
$render->invoke($settings, 'map', 'opt[map]', [['folder' => 'ws-form', 'plugin' => 'ws-form'], ['folder' => 'old', 'plugin' => 'gone']]);
$html = (string)ob_get_clean();
$tbody = substr($html, strpos($html, '<tbody>'), strpos($html, '</tbody>') - strpos($html, '<tbody>'));
check(substr_count($tbody, '<tr>') === 2 && str_contains($tbody, 'value="ws-form"') && str_contains($tbody, 'gone (not installed)'), 'One row per entry, no empty rows.');
check(str_contains($html, '<template class="rrze-msm-plugin-folder-map-template">') && str_contains($html, 'opt[map][__INDEX__][folder]') && str_contains($html, 'data-next-index="2"'), 'The template row and the add button are missing.');
check(str_contains($html, 'name="opt[map][__present]" value="1"') && substr_count($html, 'rrze-msm-plugin-folder-map-remove') === 3, 'Presence marker and remove buttons are missing.');
ob_start();
$render->invoke($settings, 'map', 'opt[map]', []);
$html = (string)ob_get_clean();
check(substr_count(substr($html, 0, strpos($html, '</tbody>')), '<tr>') === 2, 'An empty list shows the header and exactly one empty row.');

// 3. Adjusting an analysis result
$GLOBALS['test_uploads'] = [7 => $root . '/uploads/sites/7'];
put($root . '/uploads/sites/7/ws-form/css/public.style.css', 40);
put($root . '/uploads/sites/7/ws-form/templates/a/config.json', 2);
put($root . '/outside/keep.txt', 5);
symlink($root . '/outside', $root . '/uploads/sites/7/ws-form/linked');

try {
    $service = new RRZE\MultisiteManager\Metrics\PluginUploadFolderService($config);
    $analysis = [
        'top_level_directories' => [
            ['path' => '2026', 'file_count' => 10, 'size_bytes' => 1000],
            ['path' => 'ws-form', 'file_count' => 2, 'size_bytes' => 42],
            ['path' => 'elementor', 'file_count' => 5, 'size_bytes' => 500],
        ],
        'orphan_files_without_content_matches' => [
            ['path' => 'ws-form/css/public.style.css'],
            ['path' => '2026/11/a.pdf'],
        ],
        'largest_orphan_files' => [['path' => 'ws-form/templates/a/config.json'], ['path' => '2026/11/a.pdf']],
        'orphan_file_count' => 3,
        'orphan_total_bytes' => 100,
        'combined_flagged_file_count' => 4,
        'combined_flagged_total_bytes' => 200,
    ];
    $adjusted = $service->applyToAnalysis(7, $analysis);

    check(array_column($adjusted['orphan_files_without_content_matches'], 'path') === ['2026/11/a.pdf'] && array_column($adjusted['largest_orphan_files'], 'path') === ['2026/11/a.pdf'], 'Files in plugin folders must leave the unused lists.');
    check($adjusted['orphan_file_count'] === 1 && $adjusted['orphan_total_bytes'] === 58 && $adjusted['combined_flagged_file_count'] === 2 && $adjusted['combined_flagged_total_bytes'] === 158, 'Counters must be lowered by the folder totals: ' . json_encode([$adjusted['orphan_file_count'], $adjusted['orphan_total_bytes']]));
    check(count($adjusted['plugin_upload_folders']) === 1 && $adjusted['plugin_upload_folders'][0]['folder'] === 'ws-form', 'Only existing plugin folders are listed (elementor does not exist on disk).');
    check($adjusted['plugin_upload_folders'][0]['plugin_label'] === 'WS Form LITE, WS Form PRO' && $adjusted['plugin_upload_folders'][0]['plugin_status'] === 'active' && $adjusted['plugin_upload_folders'][0]['deletable'] === false, 'An active plugin folder must not be deletable.');
    check(array_column($adjusted['top_level_directories'], 'path') === ['2026', 'ws-form'] && $adjusted['top_level_directories'][1]['plugin_label'] === 'WS Form LITE, WS Form PRO', 'The folder table marks plugin folders and drops deleted ones.');
    check($GLOBALS['test_blog'] === 1, 'The previous website must be restored.');

    // 4. Deleting
    $refused = $service->deleteFolder(7, 'ws-form');
    check($refused['deleted'] === false && is_dir($root . '/uploads/sites/7/ws-form'), 'The folder of an active plugin must not be deleted.');
    check($service->deleteFolder(7, '2026')['deleted'] === false && is_dir($root . '/uploads/sites/7'), 'Folders without plugin assignment must not be deleted.');

    // An active pro edition protects the folder as well; a plugin with a
    // similar name (ws-formular) does not count.
    $GLOBALS['test_active'] = ['ws-form-pro/ws-form.php'];
    check($service->applyToAnalysis(7, $analysis)['plugin_upload_folders'][0]['plugin_status'] === 'active', 'An active edition of the plugin must protect the folder.');
    check($service->matchesPluginSlug('ws-form-pro', 'ws-form') && $service->matchesPluginSlug('wpforms-lite', 'wpforms') && !$service->matchesPluginSlug('ws-formular', 'ws-form'), 'Editions match, similar names do not.');
    $GLOBALS['test_active'] = ['ws-formular/x.php'];
    $inactive = $service->applyToAnalysis(7, $analysis);
    check($inactive['plugin_upload_folders'][0]['plugin_status'] === 'inactive' && $inactive['plugin_upload_folders'][0]['deletable'] === true, 'An inactive plugin folder must be deletable.');

    $deleted = $service->deleteFolder(7, 'ws-form');
    check($deleted['deleted'] === true && $deleted['complete'] === true && !file_exists($root . '/uploads/sites/7/ws-form'), 'The folder of an inactive plugin must be deleted completely: ' . json_encode($deleted));
    check($deleted['files'] === 3 && $deleted['bytes'] === 42, 'Two files and the link were removed: ' . json_encode($deleted));
    check(is_file($root . '/outside/keep.txt'), 'A symbolic link must be removed, never followed.');
    check($service->applyToAnalysis(7, $analysis)['plugin_upload_folders'] === [], 'A deleted folder no longer appears.');

    // 5. Protected folder of rrze-ac: marked, warning only while the plugin
    // is not active, nothing filtered or deletable.
    put($root . '/uploads/sites/7/_protected/2025/01/secret.pdf', 30);
    put($root . '/uploads/sites/7/_protected/2025/01/secret-150x150.jpg', 3);
    $protectedAnalysis = [
        'top_level_directories' => [
            ['path' => '_protected', 'file_count' => 2, 'size_bytes' => 33],
            ['path' => '2026', 'file_count' => 10, 'size_bytes' => 1000],
        ],
        'largest_orphan_files' => [['path' => '_protected/2025/01/old.pdf']],
        'orphan_file_count' => 1,
        'orphan_total_bytes' => 7,
        'warnings' => [['type' => 'info', 'message' => 'earlier']],
    ];
    $GLOBALS['test_extra_plugins'] = ['rrze-ac/rrze-ac.php' => ['Name' => 'RRZE Access Control']];
    $GLOBALS['test_active'] = ['rrze-ac/rrze-ac.php'];
    $protected = $service->applyToAnalysis(7, $protectedAnalysis);
    check($protected['top_level_directories'][0]['protected_label'] === 'RRZE Access Control' && empty($protected['top_level_directories'][0]['plugin_label']), 'The protected folder is marked with its plugin, not as plugin folder.');
    check($protected['protected_upload_folders'][0]['plugin_status'] === 'active' && $protected['protected_upload_folders'][0]['unprotected'] === false && count($protected['warnings']) === 1, 'An active plugin gives no warning.');
    check($protected['orphan_file_count'] === 1 && $protected['orphan_total_bytes'] === 7 && count($protected['largest_orphan_files']) === 1, 'Lists and counters stay unchanged: the files are attachments.');
    check($protected['plugin_upload_folders'] === [], 'A protected folder is never a plugin folder.');

    $GLOBALS['test_active'] = [];
    $protected = $service->applyToAnalysis(7, $protectedAnalysis);
    check($protected['protected_upload_folders'][0]['unprotected'] === true && count($protected['warnings']) === 2, 'An inactive plugin must add a warning.');
    check($protected['warnings'][1]['type'] === 'warning' && str_contains($protected['warnings'][1]['message'], 'The folder _protected contains 2 files protected by RRZE Access Control, but this plugin is not active on this website.'), 'Unexpected warning: ' . json_encode($protected['warnings'][1]));

    $GLOBALS['test_extra_plugins'] = [];
    $protected = $service->applyToAnalysis(7, $protectedAnalysis);
    check(str_contains($protected['warnings'][1]['message'], 'protected by rrze-ac, but this plugin is not installed.'), 'A missing plugin is named by its directory.');
    check($service->deleteFolder(7, '_protected')['deleted'] === false && is_file($root . '/uploads/sites/7/_protected/2025/01/secret.pdf'), 'A protected folder must never be deleted.');

    $protectedAnalysis['top_level_directories'][0]['file_count'] = 0;
    check(count($service->applyToAnalysis(7, $protectedAnalysis)['warnings']) === 1, 'An empty protected folder needs no warning.');
    removeTree($root . '/uploads/sites/7/_protected');
    $protectedAnalysis['top_level_directories'][0]['file_count'] = 2;
    check($service->applyToAnalysis(7, $protectedAnalysis)['protected_upload_folders'] === [], 'A folder that no longer exists is not described.');
} finally {
    removeTree($root);
}

echo "PASS: plugin upload folders: defaults and setting, sanitising, unused lists and counters, status per website, deleting only for inactive plugins without following links, protected folders marked and warned.\n";
