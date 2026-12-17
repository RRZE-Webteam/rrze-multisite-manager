<?php
/**
 * Regression for the widget "Inactive plugins": it shows only plugins that
 * are used nowhere. Before 1.4.9-34 it showed every installed plugin,
 * because hydrateRuntimeState() was called without $onlyProvidedPlugins and
 * replaced the stored list of unused plugins with all installed ones.
 * Network active plugins are excluded too (site_count does not count them).
 * Run: php tests/Standalone/inactive-plugins-filter.php
 */
declare(strict_types=1);

// Standalone CLI code: no direct web access, never inside a WordPress request.
if (!defined('ABSPATH')) {
    if (PHP_SAPI !== 'cli') {
        exit;
    }
} else {
    exit(1);
}

// hydrateRuntimeState() loads wp-admin/includes/plugin.php from ABSPATH.
$abspath = sys_get_temp_dir() . '/rrze-msm-inactive-plugins-' . getmypid() . '/';
@mkdir($abspath . 'wp-admin/includes', 0777, true);
file_put_contents($abspath . 'wp-admin/includes/plugin.php', '<?php');
define('ABSPATH', $abspath);

spl_autoload_register(static function (string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';

    if (str_starts_with($class, $prefix)) {
        $path = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($path)) {
            require_once $path;
        }
    }
});

function __($text, $domain = '') {
    return $text;
}

function get_plugins() {
    return [
        'unused/unused.php' => ['Name' => 'Unused', 'Version' => '1.0'],
        'used/used.php' => ['Name' => 'Used on a site', 'Version' => '1.0'],
        'network/network.php' => ['Name' => 'Network active', 'Version' => '1.0'],
        'later-network/later-network.php' => ['Name' => 'Network activated later', 'Version' => '1.0'],
    ];
}

function get_site_option($name, $default = false) {
    return $name === 'active_sitewide_plugins'
        ? ['network/network.php' => 1, 'later-network/later-network.php' => 1]
        : $default;
}

function get_site_transient($name) {
    return false;
}

function plugin_basename($file) {
    return (string)$file;
}

function wp_strip_all_tags($text) {
    return strip_tags((string)$text);
}

function esc_url_raw($url) {
    return (string)$url;
}

function admin_url($path = '') {
    return 'https://example.test/wp-admin/' . $path;
}

function add_query_arg(array $args, string $url): string {
    return $url . '?' . http_build_query($args);
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }
}

$config = (new ReflectionClass(RRZE\MultisiteManager\Config::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(RRZE\MultisiteManager\Config::class, 'config'))->setValue($config, ['menu_settings' => [
    'plugin_details_slug' => 'rrze-multisite-manager-plugin-details',
]]);
$plugin = (new ReflectionClass(RRZE\MultisiteManager\Plugin::class))->newInstanceWithoutConstructor();
$widget = (new ReflectionClass(RRZE\MultisiteManager\Widgets\InactivePluginsWidget::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(RRZE\MultisiteManager\Widgets\Widgets::class, 'config'))->setValue($widget, $config);
(new ReflectionProperty(RRZE\MultisiteManager\Widgets\Widgets::class, 'plugin'))->setValue($widget, $plugin);

// Stored list of the analysis: "later-network" had site_count 0 when the
// list was built but has been network activated since.
$data = (new ReflectionMethod($widget, 'getTemplateData'))->invoke($widget, [
    'plugin_usage' => [
        'inactive_plugins' => [
            ['file' => 'unused/unused.php', 'site_count' => 0],
            ['file' => 'later-network/later-network.php', 'site_count' => 0],
        ],
    ],
]);
$files = array_column($data['items'], 'file');

check($files === ['unused/unused.php'], 'only the unused plugin is shown: ' . implode(', ', $files));
check($data['items'][0]['name'] === 'Unused' && str_contains($data['items'][0]['details_url'], 'plugin=unused%2Funused.php'), 'name and details link kept');

// Direct filter: site use and network activation both exclude.
$filtered = RRZE\MultisiteManager\Widgets\InactivePluginsWidget::filterUnusedPlugins([
    ['file' => 'a', 'site_count' => 0],
    ['file' => 'b', 'site_count' => 3],
    ['file' => 'c', 'site_count' => 0, 'network_active' => true],
    'broken',
]);
check(array_column($filtered, 'file') === ['a'], 'filter keeps only unused plugins');

$empty = (new ReflectionMethod($widget, 'getTemplateData'))->invoke($widget, []);
check($empty['items'] === [], 'no stored list: empty, not all installed plugins');

@unlink($abspath . 'wp-admin/includes/plugin.php');
@rmdir($abspath . 'wp-admin/includes');
@rmdir($abspath . 'wp-admin');
@rmdir($abspath);

echo 'PASS: inactive plugins shows only plugins used nowhere (not on a website, not network active).' . PHP_EOL;
