<?php
/**
 * Regression for the selectable widget widths:
 * - Widgets::resolveWidth() takes the first supported candidate, otherwise
 *   the default width (or the widest width if the default is not offered);
 * - renderControls() shows width icons only with more than one width and
 *   marks the current one as pressed;
 * - every dashboard widget offers 100 % and 50 %, except the plugin overview
 *   and the site overview (100 % only); no widget offers a width outside
 *   Config::WIDGET_WIDTHS;
 * - ViewManager stores per view only supported widths that differ from the
 *   widget default and keeps them when a form does not send them.
 * Run: php tests/Standalone/widget-widths.php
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

$GLOBALS['site_options'] = [];

function get_site_option($name, $default = false) {
    return $GLOBALS['site_options'][$name] ?? $default;
}

function update_site_option($name, $value) {
    $GLOBALS['site_options'][$name] = $value;

    return true;
}

// No subplugin views or widgets in this test (Extension\Registry).
function apply_filters($hook, $value) {
    return $value;
}

function __($text, $domain = '') {
    return $text;
}

function esc_attr__($text, $domain = '') {
    return htmlspecialchars((string)$text, ENT_QUOTES);
}

function esc_attr($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES);
}

function esc_html($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES);
}

function sanitize_html_class($class) {
    return preg_replace('/[^A-Za-z0-9_-]/', '', (string)$class);
}

function sanitize_key($key) {
    return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string)$key));
}

function sanitize_title($text) {
    return strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', (string)$text), '-'));
}

function sanitize_text_field($text) {
    return trim((string)$text);
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }
}

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\ViewManager;
use RRZE\MultisiteManager\Widgets\Widgets;

// 1. Width resolution and controls on a widget with the base widths.
$reflection = new ReflectionClass(RRZE\MultisiteManager\Widgets\InactivePluginsWidget::class);
$widget = $reflection->newInstanceWithoutConstructor();

check($widget->resolveWidth() === 'half', 'default width of the base class is 50 %');
check($widget->resolveWidth('', 'full') === 'full', 'empty personal width falls back to the view width');
check($widget->resolveWidth('half', 'full') === 'half', 'personal width wins over the view width');
check($widget->resolveWidth('quarter', 'nonsense') === 'half', 'unsupported widths fall back to the default');
check(substr_count($widget->renderControls('third', 'half'), 'class="rrze-msm-widget-width"') === 3, 'three width icons with 33 %');

$reflection = new ReflectionClass(RRZE\MultisiteManager\Widgets\ProblemSitesWidget::class);
$widget = $reflection->newInstanceWithoutConstructor();

check($widget->getAvailableWidths() === ['full', 'half'], 'base widths are 100 % and 50 %');

$html = $widget->renderControls('full', 'half');
check(substr_count($html, 'class="rrze-msm-widget-width"') === 2, 'two width icons');
check(str_contains($html, 'data-width="full" aria-pressed="true"'), 'current width is pressed');
check(str_contains($html, 'data-width="half" aria-pressed="false"'), 'other width is not pressed');
check(str_contains($html, 'data-view-width="half"'), 'view width is passed to the script');
check(str_contains($html, 'data-width-count="2"'), 'width count for the header spacing');
check(substr_count($html, 'data-direction=') === 2, 'move buttons stay');
check(str_contains($html, 'data-has-info="0"') && !str_contains($html, 'rrze-msm-widget-info-toggle'), 'no info button without info panel');

// Info panel (11.12.2026): description and explanations behind the info button.
$widget = (new ReflectionClass(RRZE\MultisiteManager\Widgets\StatusWidget::class))->newInstanceWithoutConstructor();
$infoControls = $widget->renderControls('full', 'half', true);
check(str_contains($infoControls, 'data-has-info="1"') && str_contains($infoControls, 'class="rrze-msm-widget-info-toggle" aria-expanded="false" aria-controls="rrze-msm-widget-info-status"'), 'info button controls the panel of this widget: ' . $infoControls);
check(strpos($infoControls, 'rrze-msm-widget-info-toggle') < strpos($infoControls, 'rrze-msm-widget-widths'), 'info button comes first in the toolbar');
$panel = $widget->renderInfoPanel('Shares <b>of</b> websites', [['label' => 'Active', 'text' => 'Reachable & public']]);
check(str_starts_with($panel, '<div class="rrze-msm-widget-info" id="rrze-msm-widget-info-status" hidden>'), 'panel is hidden until opened: ' . $panel);
check(str_contains($panel, '<p>Shares &lt;b&gt;of&lt;/b&gt; websites</p>') && str_contains($panel, '<dt>Active</dt><dd>Reachable &amp; public</dd>'), 'description and details are escaped');
check($widget->renderInfoPanel('  ', []) === '', 'no panel without description and details');
$details = (new ReflectionMethod($widget, 'getInfoDetails'))->invoke($widget, ['status_explanations' => ['active_public' => ['label' => 'Active', 'text' => 'Public'], 'x' => ['text' => 'no label']]]);
check($details === [['label' => 'Active', 'text' => 'Public']], 'status explanations become info details');

// Chart widgets default to 33 % (user decision 11.12.2026).
foreach (['StatusWidget', 'OperationalStatusWidget', 'NetworkStorageUsageWidget', 'SystemStorageUsageWidget', 'WebsiteStatusHistoryWidget', 'StorageHistoryWidget', 'StorageAnalysisMonitoringWidget', 'ShortcodeBlockMonitoringWidget', 'ThemeUsageWidget', 'EditorUsageWidget', 'PluginUsageDistributionWidget', 'TopStorageSitesWidget', 'TopPagesSitesWidget', 'TopPostsSitesWidget', 'TopContentSitesWidget'] as $chartClass) {
    $chart = (new ReflectionClass('RRZE\\MultisiteManager\\Widgets\\' . $chartClass))->newInstanceWithoutConstructor();
    check($chart->resolveWidth() === 'third', $chartClass . ': chart widgets default to 33 %');
}

// ExtensionWidget (subplugin widgets) takes widths and default from the
// subplugin; tests/Standalone/extension-api.php checks it.
// Every other widget defaults to 50 %, except the site overview and the
// plugin overview, which only exist at 100 % (user decision 11.12.2026).
$chartClasses = ['StatusWidget', 'OperationalStatusWidget', 'NetworkStorageUsageWidget', 'SystemStorageUsageWidget', 'WebsiteStatusHistoryWidget', 'StorageHistoryWidget', 'StorageAnalysisMonitoringWidget', 'ShortcodeBlockMonitoringWidget', 'ThemeUsageWidget', 'EditorUsageWidget', 'PluginUsageDistributionWidget', 'TopStorageSitesWidget', 'TopPagesSitesWidget', 'TopPostsSitesWidget', 'TopContentSitesWidget'];
foreach (glob(dirname(__DIR__, 2) . '/includes/Widgets/*Widget.php') as $file) {
    $name = basename($file, '.php');
    $reflection = new ReflectionClass('RRZE\\MultisiteManager\\Widgets\\' . $name);

    if ($reflection->isAbstract() || $name === 'ExtensionWidget' || in_array($name, $chartClasses, true)) {
        continue;
    }

    $expectedDefault = in_array($name, ['SiteOverviewWidget', 'PluginUsageWidget'], true) ? 'full' : 'half';
    check($reflection->newInstanceWithoutConstructor()->resolveWidth() === $expectedDefault, $name . ': default width ' . $expectedDefault);
}

// Content type of every widget for the view management (11.12.2026):
// charts, tables, key figures; only the theme overview (cards) has none.
foreach (glob(dirname(__DIR__, 2) . '/includes/Widgets/*Widget.php') as $file) {
    $typeReflection = new ReflectionClass('RRZE\\MultisiteManager\\Widgets\\' . basename($file, '.php'));

    if ($typeReflection->isAbstract() || basename($file, '.php') === 'ExtensionWidget') {
        continue;
    }

    $contentType = $typeReflection->newInstanceWithoutConstructor()->getContentType();
    $expectedType = in_array(basename($file, '.php'), $chartClasses, true) ? 'chart' : ($contentType === '' && basename($file, '.php') === 'ThemeOverviewWidget' ? '' : $contentType);
    check(in_array($contentType, ['chart', 'table', 'figures'], true) || basename($file, '.php') === 'ThemeOverviewWidget', basename($file, '.php') . ': content type set: ' . $contentType);
    check($contentType === $expectedType, basename($file, '.php') . ': chart widgets have content type chart');
}

// 2. Widths of all dashboard widgets.
// Widths agreed with the user on 10.12.2026.
$expected = [
    'SummaryWidget' => ['full', 'half', 'third'],
    'WebsiteStatusWidget' => ['full', 'half', 'third'],
    'StatusWidget' => ['full', 'half', 'third'],
    'OperationalStatusWidget' => ['full', 'half', 'third'],
    'NetworkStorageUsageWidget' => ['full', 'half', 'third'],
    'SystemStorageUsageWidget' => ['full', 'half', 'third'],
    'WebsiteStatusHistoryWidget' => ['full', 'half', 'third'],
    'StorageHistoryWidget' => ['full', 'half', 'third'],
    'StorageAnalysisMonitoringWidget' => ['full', 'half', 'third'],
    'StorageAnalysisBatchPerformanceWidget' => ['full', 'half'],
    'ShortcodeBlockMonitoringWidget' => ['full', 'half', 'third'],
    'NewMonitoringAlertsWidget' => ['full', 'half'],
    'ProblemSitesWidget' => ['full', 'half'],
    'ThemeUsageWidget' => ['full', 'half', 'third'],
    'EditorUsageWidget' => ['full', 'half', 'third'],
    'RecentSitesWidget' => ['full', 'half'],
    'RecentlyUpdatedSitesWidget' => ['full', 'half'],
    'InactiveSitesWidget' => ['full', 'half'],
    'SiteOverviewWidget' => ['full'],
    'ArchivedSitesWidget' => ['full', 'half'],
    'BlockedSitesWidget' => ['full', 'half'],
    'DeletedSitesWidget' => ['full', 'half'],
    'ThemeOverviewWidget' => ['full', 'half'],
    'PluginKeyFiguresWidget' => ['full', 'half', 'third'],
    'PluginUsageWidget' => ['full'],
    'PluginUsageDistributionWidget' => ['full', 'half', 'third'],
    'InactivePluginsWidget' => ['full', 'half', 'third'],
    'InactiveThemesWidget' => ['full', 'half', 'third'],
    // System environment widgets (11.12.2026): key/value tables, 50 % by default.
    'MultisiteConfigurationWidget' => ['full', 'half'],
    'DatabaseConfigurationWidget' => ['full', 'half'],
    'PhpFpmPoolWidget' => ['full', 'half'],
    'OverdueCronEventsWidget' => ['full', 'half'],
    // Ranked bars of the largest websites (11.12.2026), 33 % by default.
    'TopStorageSitesWidget' => ['full', 'half', 'third'],
    'TopPagesSitesWidget' => ['full', 'half', 'third'],
    'TopPostsSitesWidget' => ['full', 'half', 'third'],
    'TopContentSitesWidget' => ['full', 'half', 'third'],
    // Running and waiting processes (15.12.2026), 50 % by default.
    'RunningProcessesWidget' => ['full', 'half', 'third'],
    'WaitingProcessesWidget' => ['full', 'half', 'third'],
];
$seen = [];

foreach (glob(dirname(__DIR__, 2) . '/includes/Widgets/*Widget.php') as $file) {
    $class = 'RRZE\\MultisiteManager\\Widgets\\' . basename($file, '.php');
    $reflection = new ReflectionClass($class);

    if ($reflection->isAbstract() || basename($file, '.php') === 'ExtensionWidget') {
        continue;
    }

    $widget = $reflection->newInstanceWithoutConstructor();
    $widths = $widget->getAvailableWidths();

    foreach ($widths as $width) {
        check(isset(Config::WIDGET_WIDTHS[$width]), basename($file) . ': width ' . $width . ' is defined in Config');
    }

    check(in_array($widget->resolveWidth(), $widths, true), basename($file) . ': default width is available');

    check(isset($expected[basename($file, '.php')]), basename($file) . ': widths agreed');
    check($widths === $expected[basename($file, '.php')], basename($file) . ': agreed widths ' . implode('/', $expected[basename($file, '.php')]));
    $seen[] = basename($file, '.php');

    if ($widths === ['full']) {
        check(!str_contains($widget->renderControls('full', 'full'), 'rrze-msm-widget-width"'), basename($file) . ': no width icons');
    }
}

check(count($seen) === count($expected), 'every agreed widget exists');

check(Widgets::getWidthLabel('half') === '50 %', 'width label');
check(array_sum(array_map(static fn(int $span): int => 12 % $span, Config::WIDGET_WIDTHS)) === 0, 'all widths divide the 12-column grid');

// 3. Widths per view.
$available = ['summary', 'status', 'site_overview'];
$widthOptions = [
    'summary' => ['available' => ['full', 'half'], 'default' => 'full'],
    'status' => ['available' => ['full', 'half'], 'default' => 'half'],
    'site_overview' => ['available' => ['full'], 'default' => 'full'],
];
$manager = new ViewManager();
$views = $manager->getViews($available);

check(($views['default']['widths'] ?? null) === [], 'default views start without widths');

$manager->saveViews(
    [
        'default' => [
            'widgets_present' => '1',
            'widgets' => ['summary', 'status', 'site_overview'],
            'widths' => ['summary' => 'half', 'status' => 'half', 'site_overview' => 'half', 'unknown' => 'full'],
        ],
    ],
    $available,
    'Eigene',
    $widthOptions
);
$views = $manager->getViews($available);

check($views['default']['widths'] === ['summary' => 'half'], 'only supported widths that differ from the default are stored');
check(($views['eigene']['widths'] ?? null) === [], 'new view starts without widths');

$manager->saveViews(['default' => ['label' => 'Default']], $available, '', $widthOptions);
$views = $manager->getViews($available);

check($views['default']['widths'] === ['summary' => 'half'], 'widths stay when the form does not send them');

echo 'PASS: widget widths: resolution, controls, widths of all widgets, widths per view.' . PHP_EOL;
