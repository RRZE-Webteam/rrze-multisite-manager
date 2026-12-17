<?php
/**
 * Regression for the legend of the "Plugin usage" widget
 * (PluginUsageDistributionWidget): the metrics store the plugin file as
 * label; the widget shows the plugin name from the header instead, keeps the
 * label of unknown files, and strips markup from names.
 * Run: php tests/Standalone/plugin-usage-distribution.php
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

// ABSPATH with an empty wp-admin/includes/plugin.php, as the widget loads it.
$abspath = sys_get_temp_dir() . '/rrze-msm-plugin-usage-distribution-' . getmypid() . '/';
@mkdir($abspath . 'wp-admin/includes', 0777, true);
file_put_contents($abspath . 'wp-admin/includes/plugin.php', "<?php\n");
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

function wp_strip_all_tags($text) {
    return strip_tags((string)$text);
}

function get_plugins() {
    return [
        'rrze-faq/rrze-faq.php' => ['Name' => 'RRZE FAQ'],
        'akismet/akismet.php' => ['Name' => '<b>Akismet</b> Anti-Spam'],
        'empty/empty.php' => ['Name' => ''],
    ];
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }
}

$widget = (new ReflectionClass(RRZE\MultisiteManager\Widgets\PluginUsageDistributionWidget::class))->newInstanceWithoutConstructor();
$method = new ReflectionMethod($widget, 'getTemplateData');
$data = $method->invoke($widget, [
    'plugin_usage' => [
        'distribution' => [
            ['label' => 'rrze-faq/rrze-faq.php', 'value' => 10, 'percent' => 50],
            ['label' => 'akismet/akismet.php', 'value' => 6, 'percent' => 30],
            ['label' => 'gone/gone.php', 'value' => 3, 'percent' => 15],
            ['label' => 'empty/empty.php', 'value' => 1, 'percent' => 5],
        ],
    ],
]);
$labels = array_column($data['items'], 'label');

check($labels[0] === 'RRZE FAQ', 'plugin file replaced by the plugin name');
check($labels[1] === 'Akismet Anti-Spam', 'markup stripped from the name');
check($labels[2] === 'gone/gone.php', 'unknown plugin keeps its file as label');
check($labels[3] === 'empty/empty.php', 'empty name keeps the file as label');
check($data['items'][0]['value'] === 10 && $data['items'][0]['percent'] === 50, 'values unchanged');

$data = $method->invoke($widget, []);
check($data['items'] === [], 'no data, no items');

unlink($abspath . 'wp-admin/includes/plugin.php');
rmdir($abspath . 'wp-admin/includes');
rmdir($abspath . 'wp-admin');
rmdir($abspath);

echo 'PASS: plugin usage legend shows plugin names.' . PHP_EOL;
