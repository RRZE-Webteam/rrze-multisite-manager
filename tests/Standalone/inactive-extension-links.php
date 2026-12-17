<?php
/**
 * Regression for the widgets "Inactive themes" and "Inactive plugins": the
 * name links to the theme or plugin details page; entries without stylesheet
 * or plugin file stay plain text; the name is escaped.
 * Run: php tests/Standalone/inactive-extension-links.php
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

function __($text, $domain = '') {
    return $text;
}

function esc_html__($text, $domain = '') {
    return htmlspecialchars((string)$text, ENT_QUOTES);
}

function esc_html($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES);
}

function esc_attr($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES);
}

function esc_url($url) {
    return htmlspecialchars((string)$url, ENT_QUOTES);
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

// Every PHP notice or warning (e.g. an undefined template variable) fails the test.
set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
    fwrite(STDERR, 'FAIL: PHP warning: ' . $message . ' in ' . $file . ':' . $line . PHP_EOL);
    exit(1);
});

$config = (new ReflectionClass(RRZE\MultisiteManager\Config::class))->newInstanceWithoutConstructor();
$property = new ReflectionProperty(RRZE\MultisiteManager\Config::class, 'config');
$property->setValue($config, ['menu_settings' => [
    'theme_details_slug' => 'rrze-multisite-manager-theme-details',
    'plugin_details_slug' => 'rrze-multisite-manager-plugin-details',
]]);

$widget = (new ReflectionClass(RRZE\MultisiteManager\Widgets\InactiveThemesWidget::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(RRZE\MultisiteManager\Widgets\Widgets::class, 'config'))->setValue($widget, $config);
$data = (new ReflectionMethod($widget, 'getTemplateData'))->invoke($widget, [
    'themes' => [
        ['name' => 'FAU <Elemental>', 'stylesheet' => 'fau-elemental', 'version' => '1.0', 'description' => '', 'site_count' => 0],
        ['name' => 'In use', 'stylesheet' => 'in-use', 'version' => '1.0', 'description' => '', 'site_count' => 4],
        ['name' => 'Without stylesheet', 'version' => '1.0', 'description' => '', 'site_count' => 0],
    ],
]);

check($data['items'][0]['details_url'] === 'https://example.test/wp-admin/admin.php?page=rrze-multisite-manager-theme-details&theme=fau-elemental', 'theme details url');
check($data['items'][1]['details_url'] === '', 'no url without stylesheet');

$items = $data['items'];
// Variables that Widgets::render() passes to every widget template.
$widget_classes = $widget_id = $widget_title = $widget_description = $widget_controls = $widget_info = '';
ob_start();
require dirname(__DIR__, 2) . '/templates/widgets/inactive-themes-widget.php';
$html = (string)ob_get_clean();

check(str_contains($html, '<a href="https://example.test/wp-admin/admin.php?page=rrze-multisite-manager-theme-details&amp;theme=fau-elemental">FAU &lt;Elemental&gt;</a>'), 'theme name linked and escaped');
check(!str_contains($html, '>Without stylesheet</a>') && str_contains($html, 'Without stylesheet'), 'theme without stylesheet stays text');

// Plugins: link from the plugin file (the URL part; hydrateRuntimeState
// needs WordPress and is covered by the plugin overview).
$pluginWidget = (new ReflectionClass(RRZE\MultisiteManager\Widgets\InactivePluginsWidget::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(RRZE\MultisiteManager\Widgets\Widgets::class, 'config'))->setValue($pluginWidget, $config);
$url = (new ReflectionMethod($pluginWidget, 'getPluginDetailsPageUrl'))->invoke($pluginWidget, 'rrze-faq/rrze-faq.php');
check($url === 'https://example.test/wp-admin/admin.php?page=rrze-multisite-manager-plugin-details&plugin=rrze-faq%2Frrze-faq.php', 'plugin details url');

$items = [
    ['name' => 'RRZE FAQ', 'details_url' => $url, 'version' => '2.0', 'description' => ''],
    ['name' => 'Unknown', 'details_url' => '', 'version' => '', 'description' => ''],
];
ob_start();
require dirname(__DIR__, 2) . '/templates/widgets/inactive-plugins-widget.php';
$html = (string)ob_get_clean();

check(str_contains($html, '>RRZE FAQ</a>'), 'plugin name linked');
check(!str_contains($html, '>Unknown</a>'), 'plugin without url stays text');

echo 'PASS: inactive themes and plugins link to their details pages.' . PHP_EOL;
