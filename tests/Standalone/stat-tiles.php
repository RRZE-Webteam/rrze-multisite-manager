<?php
/**
 * Regression for the key figure widgets as stat tiles (StatTile of the RRZE
 * WordPress Design System, without trends):
 * - Widgets::renderStatTiles(): label, formatted value, optional detail,
 *   status key before the label only, escaped output;
 * - plugin key figures: plugins, network plugins, active, inactive,
 *   drop-ins, MU plugins; active + inactive = installed; unknown usage shows
 *   a dash instead of wrong numbers;
 * - "Key figures" and "Website status" use the tiles, the plugin overview
 *   has no own cards any more.
 * Run: php tests/Standalone/stat-tiles.php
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

$abspath = sys_get_temp_dir() . '/rrze-msm-stat-tiles-' . getmypid() . '/';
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

function _x($text, $context, $domain = '') {
    return $text;
}

function esc_html($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES);
}

function esc_attr($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES);
}

function sanitize_html_class($class) {
    return preg_replace('/[^A-Za-z0-9_-]/', '', (string)$class);
}

function number_format_i18n($number, $decimals = 0) {
    return number_format((float)$number, (int)$decimals, ',', '.');
}

function get_plugins() {
    return [
        'a/a.php' => ['Name' => 'A'],
        'b/b.php' => ['Name' => 'B'],
        'c/c.php' => ['Name' => 'C'],
        'd/d.php' => ['Name' => 'D'],
    ];
}

function get_mu_plugins() {
    return ['mu-one.php' => [], 'mu-two.php' => []];
}

function get_dropins() {
    return ['object-cache.php' => []];
}

function get_site_option($name, $default = false) {
    return $name === 'active_sitewide_plugins' ? ['a/a.php' => 1] : $default;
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

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }
}

$config = (new ReflectionClass(RRZE\MultisiteManager\Config::class))->newInstanceWithoutConstructor();
$plugin = (new ReflectionClass(RRZE\MultisiteManager\Plugin::class))->newInstanceWithoutConstructor();
$widget = (new ReflectionClass(RRZE\MultisiteManager\Widgets\PluginKeyFiguresWidget::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(RRZE\MultisiteManager\Widgets\Widgets::class, 'config'))->setValue($widget, $config);
(new ReflectionProperty(RRZE\MultisiteManager\Widgets\Widgets::class, 'plugin'))->setValue($widget, $plugin);

// 1. Tile renderer.
$html = $widget->renderStatTiles([
    ['label' => 'Websites <all>', 'value' => 12345, 'detail' => 'of which 3 active'],
    ['label' => 'Archived', 'value' => 4, 'key_class' => 'rrze-msm-status-archive'],
    ['label' => 'Storage', 'value' => '12 GB'],
    'broken',
]);
check(substr_count($html, '<li class="rrze-msm-stat-tile">') === 3, 'three tiles');
check(str_contains($html, '>Websites &lt;all&gt;</span><span class="rrze-msm-stat-value">12.345</span><span class="rrze-msm-stat-detail">of which 3 active</span>'), 'label escaped, number formatted, detail');
check(str_contains($html, '<span class="rrze-msm-stat-label"><span class="rrze-msm-stat-key rrze-msm-status-archive" aria-hidden="true"></span>Archived</span>'), 'status key before the label');
check(substr_count($html, 'rrze-msm-stat-key') === 1, 'no key without key_class');
check(str_contains($html, '<span class="rrze-msm-stat-value">12 GB</span>'), 'text value kept');
check($widget->renderStatTiles([]) === '', 'no tiles: no markup');

// 2. Plugin key figures: a network active, b used on a website, c and d unused.
$data = (new ReflectionMethod($widget, 'getTemplateData'))->invoke($widget, [
    'plugin_usage' => [
        'plugins' => [
            ['file' => 'a/a.php', 'site_count' => 0],
            ['file' => 'b/b.php', 'site_count' => 2],
        ],
    ],
]);
$values = array_column($data['tiles'], 'value', 'label');
check($values === ['Plugins' => 4, 'Network plugins' => 1, 'Active plugins' => 2, 'Inactive plugins' => 2, 'Drop-ins' => 1, 'MU plugins' => 2], 'plugin key figures: ' . json_encode($values));
check($values['Active plugins'] + $values['Inactive plugins'] === $values['Plugins'], 'active and inactive add up to installed');

// 3. Usage not determined yet: dash instead of "all inactive".
$data = (new ReflectionMethod($widget, 'getTemplateData'))->invoke($widget, []);
$values = array_column($data['tiles'], 'value', 'label');
check($values['Active plugins'] === '–' && $values['Inactive plugins'] === '–' && $values['Plugins'] === 4, 'unknown usage shows a dash');

// 4. Templates.
$root = dirname(__DIR__, 2) . '/templates/widgets/';
check(!str_contains((string)file_get_contents($root . 'plugin-usage-widget.php'), 'rrze-msm-plugin-summary'), 'plugin overview has no own cards');
foreach (['summary-widget.php', 'website-status-widget.php', 'plugin-key-figures-widget.php'] as $template) {
    check(str_contains((string)file_get_contents($root . $template), 'renderStatTiles('), $template . ' uses the stat tiles');
}

@unlink($abspath . 'wp-admin/includes/plugin.php');
@rmdir($abspath . 'wp-admin/includes');
@rmdir($abspath . 'wp-admin');
@rmdir($abspath);

echo 'PASS: stat tiles, plugin key figures, key figure widgets use the tiles.' . PHP_EOL;
