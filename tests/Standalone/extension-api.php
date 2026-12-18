<?php
/**
 * Regression for the extension interface of subplugins (doc/extension-api.md,
 * workbook 1.1). Checks the promised extension points:
 * - Api::VERSION and isCompatible() (semantic versioning);
 * - action "rrze_msm_loaded" with the Api instance (Main);
 * - widgets from "rrze_msm_extension_widgets" in both widget lists
 *   (Dashboard and view management), with ID checks and error isolation;
 * - pages from "rrze_msm_extension_pages" in the MSM menu, super admin only
 *   by default, MSM slugs reserved;
 * - settings tabs from "rrze_msm_extension_settings_tabs" on the MSM settings
 *   page: MSM tabs reserved, form with nonce, errors isolated;
 * - dashboard views from "rrze_msm_extension_views": system views with
 *   widgets of the subplugin, later added widgets, kept while inactive;
 * - processes from "rrze_msm_extension_processes" in the monitoring;
 * - Logger marks every entry with the plugin and follows the MSM options;
 * - lock keys are checked and separated from MSM locks;
 * - Inventory passes on only the documented website fields.
 * Run: php tests/Standalone/extension-api.php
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

$GLOBALS['test_filters'] = [];
$GLOBALS['test_actions'] = [];
$GLOBALS['test_pages'] = [];
$GLOBALS['test_options'] = [];

function __($text, $domain = 'default') {
    return $text;
}

function apply_filters($hook, $value) {
    return $GLOBALS['test_filters'][$hook] ?? $value;
}

function do_action($hook, ...$args) {
    $GLOBALS['test_actions'][] = [$hook, $args];
}

function get_site_option($name, $default = false) {
    return $GLOBALS['test_options'][$name] ?? $default;
}

function update_site_option($name, $value) {
    $GLOBALS['test_options'][$name] = $value;
    return true;
}

function sanitize_text_field($text) {
    return trim(strip_tags((string)$text));
}

function sanitize_key($key) {
    return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)$key));
}

function esc_url_raw($url) {
    return str_starts_with((string)$url, 'https://') ? (string)$url : '';
}

function add_submenu_page($parent, $pageTitle, $menuTitle, $capability, $slug, $callback) {
    $GLOBALS['test_pages'][] = compact('parent', 'pageTitle', 'menuTitle', 'capability', 'slug');

    return 'hook_' . $slug;
}

function rrzeMsmTestPageCallback(): void {
}

function admin_url($path = '') {
    return 'https://example.test/wp-admin/' . $path;
}

function esc_url($url) {
    return (string)$url;
}

function esc_attr($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES);
}

function esc_html($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES);
}

function wp_nonce_field($action) {
    echo '<input type="hidden" name="_wpnonce" value="nonce:' . $action . '">';
}

function submit_button() {
    echo '<button type="submit">Save</button>';
}

function add_query_arg(array $args, string $url) {
    return $url . (str_contains($url, '?') ? '&' : '?') . http_build_query($args);
}

function wp_unslash($value) {
    return $value;
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output, not HTML.
        throw new RuntimeException($message);
    }
}

final class TestSettingsTab implements RRZE\MultisiteManager\Extension\SettingsTabInterface {
    public function __construct(private string $slug, private string $fields = '<input name="x">', private bool $fails = false) {
    }

    public function getSlug(): string {
        return $this->slug;
    }

    public function getTitle(): string {
        return 'Tab ' . $this->slug;
    }

    public function renderFields(): string {
        if ($this->fails) {
            throw new RuntimeException('broken');
        }

        return $this->fields;
    }

    public function save(array $input): bool {
        return true;
    }

    public function renderAdditional(): string {
        return '<form class="own-action"></form>';
    }
}

final class TestSectionedTab implements RRZE\MultisiteManager\Extension\SettingsTabInterface, RRZE\MultisiteManager\Extension\SettingsTabSectionsInterface {
    public string $section = '';

    public function __construct(private string $slug, private array $sections) {
    }

    public function getSlug(): string {
        return $this->slug;
    }

    public function getTitle(): string {
        return 'Network';
    }

    public function getSections(): array {
        return $this->sections;
    }

    public function setSection(string $section): void {
        $this->section = $section;
    }

    public function renderFields(): string {
        return $this->section === 'partners' ? '' : '<input name="section-' . $this->section . '">';
    }

    public function save(array $input): bool {
        return true;
    }

    public function renderAdditional(): string {
        return '<div class="additional-' . $this->section . '"></div>';
    }
}

final class TestExtensionWidget implements RRZE\MultisiteManager\Extension\WidgetInterface {
    public function __construct(private string $id, private bool $fails = false) {
    }

    public function getId(): string {
        return $this->id;
    }

    public function getTitle(): string {
        return 'Title ' . $this->id;
    }

    public function getDescription(): string {
        return '';
    }

    public function getAvailableWidths(): array {
        return ['huge', 'half', 'third', 'half'];
    }

    public function getDefaultWidth(): string {
        return 'third';
    }

    public function render(): string {
        if ($this->fails) {
            throw new RuntimeException('broken');
        }

        return '<p>content</p>';
    }
}

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Extension\Api;
use RRZE\MultisiteManager\Extension\Inventory;
use RRZE\MultisiteManager\Extension\Registry;

$root = dirname(__DIR__, 2);
$config = (new ReflectionClass(Config::class))->newInstanceWithoutConstructor();
$configProperty = new ReflectionProperty(Config::class, 'config');
$configProperty->setValue($config, [
    'option_name' => 'rrze_msm_options',
    'menu_settings' => ['capability' => 'rrze_multisite_manager_access', 'parent_slug' => 'rrze-multisite-manager-dashboard'],
]);
$plugin = (new ReflectionClass(RRZE\MultisiteManager\Plugin::class))->newInstanceWithoutConstructor();
$api = new Api($config);

// Version and compatibility.
check(Api::VERSION === Config::EXTENSION_API_VERSION && preg_match('/^\d+\.\d+\.\d+$/', Api::VERSION) === 1, 'Api::VERSION must be the semantic version from Config.');
check($api->isCompatible(Api::VERSION), 'The own version must be compatible.');
check(!$api->isCompatible((string)((int)explode('.', Api::VERSION)[0] + 1) . '.0.0'), 'A newer major version must not be compatible.');
check(!$api->isCompatible('0.9.0'), 'An older major version must not be compatible.');
check(!$api->isCompatible(explode('.', Api::VERSION)[0] . '.99.0'), 'A newer minor version than available must not be compatible.');
check($api->getCapability() === 'rrze_multisite_manager_access' && $api->getMenuSlug() === 'rrze-multisite-manager-dashboard', 'Capability and menu slug come from the MSM menu settings.');

// Logger: origin in every entry, info only with the MSM option.
$logger = $api->getLogger('RRZE-MSM-Network');
$GLOBALS['test_actions'] = [];
$logger->info('info off');
$logger->error('failed', ['site_id' => 4]);
check(count($GLOBALS['test_actions']) === 1 && $GLOBALS['test_actions'][0][0] === 'rrze.log.error', 'Without info logging only the error is sent.');
check($GLOBALS['test_actions'][0][1][1] === ['site_id' => 4, 'plugin' => 'rrze-msm-network'], 'Every entry carries the context field "plugin".');
$GLOBALS['test_options']['rrze_msm_options'] = ['debugging_logging' => 1];
$GLOBALS['test_actions'] = [];
$logger->info('info on', ['plugin' => 'spoofed']);
$logger->debug('debug off');
$logger->audit('audit');
$logger->warning('warning');
check(array_column($GLOBALS['test_actions'], 0) === ['rrze.log.info', 'rrze.log.info', 'rrze.log.warning'], 'info, audit and warning are sent; debug needs fine-grained debugging.');
check($GLOBALS['test_actions'][0][1][1]['plugin'] === 'rrze-msm-network', 'The plugin field cannot be overwritten by the caller.');

// Locks: invalid keys are refused before any database access.
check($api->acquireLock('Bad Key') === '' && $api->releaseLock('x', 'token') === false && $api->isLocked('../x') === false, 'Invalid lock keys are refused.');
check(Config::EXTENSION_LOCK_PREFIX !== '' && preg_match(Config::EXTENSION_ID_PATTERN, 'msm_network_clone') === 1, 'Valid keys get a prefix that separates them from MSM locks.');

// Widgets: valid ones in, invalid, reserved and duplicate IDs out.
$GLOBALS['test_filters'][Registry::WIDGETS_FILTER] = [
    new TestExtensionWidget('msm_network_status'),
    new TestExtensionWidget('summary'),
    new TestExtensionWidget('Bad ID'),
    new TestExtensionWidget('msm_network_status'),
    new TestExtensionWidget('msm_network_broken', true),
    new stdClass(),
];
$widgets = Registry::getWidgets($plugin, $config, ['summary', 'status']);
check(array_keys($widgets) === ['msm_network_status', 'msm_network_broken'], 'Only valid, unreserved, unique widget IDs are taken: ' . implode(', ', array_keys($widgets)) . '.');
check($widgets['msm_network_status']->getAvailableWidths() === ['half', 'third'], 'Unknown and repeated widths are dropped.');
check($widgets['msm_network_status']->resolveWidth() === 'third', 'The default width of the subplugin is used.');
$templateData = new ReflectionMethod($widgets['msm_network_broken'], 'getTemplateData');
$brokenData = $templateData->invoke($widgets['msm_network_broken'], []);
check($brokenData['content'] === '' && $brokenData['error_message'] !== '', 'A failing widget shows a notice instead of breaking the dashboard.');
check($templateData->invoke($widgets['msm_network_status'], [])['content'] === '<p>content</p>', 'The widget content is passed on.');
check(is_file($root . '/templates/widgets/extension-widget.php'), 'The template of extension widgets must exist.');

// Pages: MSM slugs reserved, super admin only by default.
$GLOBALS['test_filters'][Registry::PAGES_FILTER] = [
    ['slug' => 'rrze-msm-network', 'menu_title' => 'Network', 'callback' => 'rrzeMsmTestPageCallback'],
    ['slug' => 'rrze-msm-network-help', 'menu_title' => 'Help', 'callback' => 'rrzeMsmTestPageCallback', 'super_admin_only' => false],
    ['slug' => 'rrze-multisite-manager-settings', 'menu_title' => 'Hijack', 'callback' => 'rrzeMsmTestPageCallback'],
    ['slug' => 'rrze-msm-network', 'menu_title' => 'Duplicate', 'callback' => 'rrzeMsmTestPageCallback'],
    ['slug' => 'rrze-msm-nocallback', 'menu_title' => 'No callback', 'callback' => 'missingFunction'],
];
check(array_column(Registry::getPages(), 'slug') === ['rrze-msm-network', 'rrze-msm-network-help'], 'Reserved, duplicate and invalid pages are skipped.');
$GLOBALS['test_pages'] = [];
check(Registry::registerPages('parent', 'cap', false) === ['hook_rrze-msm-network-help'], 'Without super admin rights only pages without super_admin_only are registered.');
check($GLOBALS['test_pages'][0]['capability'] === 'cap' && $GLOBALS['test_pages'][0]['parent'] === 'parent', 'Pages use the MSM capability and menu.');
check(count(Registry::registerPages('parent', 'cap', true)) === 2, 'Super admins get all extension pages.');

// Settings tabs: MSM tabs reserved, form with nonce and save action.
$GLOBALS['test_filters'][Registry::SETTINGS_TABS_FILTER] = [
    new TestSettingsTab('msm-network'),
    new TestSettingsTab('general'),
    new TestSettingsTab('msm-network'),
    new TestSettingsTab('msm-network-info', ''),
    new TestSettingsTab('msm-network-broken', '<input>', true),
    new stdClass(),
];
$tabs = Registry::getSettingsTabs();
check(array_keys($tabs) === ['msm-network', 'msm-network-info', 'msm-network-broken'], 'Only valid, unreserved, unique settings tabs are taken: ' . implode(', ', array_keys($tabs)) . '.');
$handler = new RRZE\MultisiteManager\Extension\SettingsTabHandler('rrze-multisite-manager-settings');
ob_start();
$handler->render($tabs['msm-network']);
$markup = (string)ob_get_clean();
check(str_contains($markup, 'name="action" value="' . RRZE\MultisiteManager\Extension\SettingsTabHandler::SAVE_ACTION . '"') && str_contains($markup, 'name="extension_tab" value="msm-network"') && str_contains($markup, 'nonce:rrze_msm_extension_settings_msm-network'), 'The MSM draws the form with save action, tab slug and a nonce per tab.');
check(strpos($markup, '<input name="x">') < strpos($markup, '<button') && strpos($markup, '</form>') < strpos($markup, 'own-action'), 'Fields are inside the form, additional content (own forms) after it.');
ob_start();
$handler->render($tabs['msm-network-info']);
$markup = (string)ob_get_clean();
check(!str_contains($markup, 'name="action"') && !str_contains($markup, '<button') && str_contains($markup, 'own-action'), 'A tab without fields has no settings form.');
ob_start();
$handler->render($tabs['msm-network-broken']);
$markup = (string)ob_get_clean();
check(str_contains($markup, 'is-error') && !str_contains($markup, '<form'), 'A failing tab shows an error notice instead of breaking the settings page.');
$handlerSource = (string)file_get_contents($root . '/includes/Extension/SettingsTabHandler.php');
check(str_contains($handlerSource, 'if (!is_super_admin()) {') && str_contains($handlerSource, 'check_admin_referer(self::NONCE_PREFIX . $slug);'), 'Saving checks super admin rights and the nonce of the tab.');

// Documented markup classes of widget content (1.2.0).
$scss = '';
foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src/sass', FilesystemIterator::SKIP_DOTS)) as $scssFile) {
    $scss .= str_ends_with((string)$scssFile, '.scss') ? (string)file_get_contents((string)$scssFile) : '';
}
foreach (Config::EXTENSION_WIDGET_CLASSES as $widgetClass) {
    check(preg_match('/\\.' . preg_quote($widgetClass, '/') . '(?![a-z0-9_-])/', $scss) === 1, 'The documented widget class ' . $widgetClass . ' must have styles.');
}
foreach (['is-success', 'is-warning', 'is-error'] as $noticeStatus) {
    check(str_contains($scss, '.rrze-msm-notice.' . $noticeStatus), 'The notice status ' . $noticeStatus . ' must have styles.');
}
$noticeMarkup = RRZE\MultisiteManager\Support\WidgetMarkup::notice('Text', 'success', ['url' => 'https://example.test/', 'label' => 'More']);
check(str_starts_with($noticeMarkup, '<div class="rrze-msm-notice is-success"><div class="rrze-msm-notice-content"><p>') && str_contains($noticeMarkup, '</p></div><div class="rrze-msm-notice-actions"><a href="https://example.test/">More</a></div></div>'), 'The notices of the MSM use the documented markup.');
$extensionDoc = (string)file_get_contents($root . '/doc/extension-api.md');
foreach (Config::EXTENSION_WIDGET_CLASSES as $widgetClass) {
    check(preg_match('/class="(?:[^"]* )?' . preg_quote($widgetClass, '/') . '[ "]/', $extensionDoc) === 1, 'The widget class ' . $widgetClass . ' must be documented.');
}

// Sections of settings tabs (1.1.0).
$sectioned = new TestSectionedTab('msm-network', ['settings' => 'Settings', 'partners' => 'Partners']);
unset($_GET['extension_section']);
ob_start();
$handler->render($sectioned);
$markup = (string)ob_get_clean();
check($sectioned->section === 'settings' && str_contains($markup, 'name="section-settings"'), 'Without a requested section the first one is shown.');
check(str_contains($markup, 'class="rrze-msm-subtabs rrze-msm-underline-tabs"') && str_contains($markup, 'rrze-msm-subtab is-active" aria-current="page" href="https://example.test/wp-admin/admin.php?page=rrze-multisite-manager-settings&tab=msm-network&extension_section=settings"'), 'The MSM draws the sections as sub tabs and marks the current one.');
check(str_contains($markup, 'name="extension_section" value="settings"') && strpos($markup, '<nav') < strpos($markup, '<form'), 'The form carries the section; the sub tabs come before it.');
$_GET['extension_section'] = 'partners';
ob_start();
$handler->render($sectioned);
$markup = (string)ob_get_clean();
check($sectioned->section === 'partners' && !str_contains($markup, '<form') && str_contains($markup, 'additional-partners') && str_contains($markup, '<nav'), 'A section without fields has no form, but keeps the sub tabs.');
$_GET['extension_section'] = 'unknown';
ob_start();
$handler->render($sectioned);
ob_end_clean();
check($sectioned->section === 'settings', 'An unknown section falls back to the first one.');
unset($_GET['extension_section']);
$invalid = new TestSectionedTab('msm-network', ['settings' => 'Settings', 'Bad Slug' => 'Bad']);
ob_start();
$handler->render($invalid);
$markup = (string)ob_get_clean();
check($invalid->section === '' && !str_contains($markup, '<nav') && str_contains($markup, '<form'), 'Invalid sections are ignored; the tab is shown without sub tabs.');
$single = new TestSectionedTab('msm-network', ['settings' => 'Settings']);
ob_start();
$handler->render($single);
$markup = (string)ob_get_clean();
check($single->section === 'settings' && !str_contains($markup, '<nav'), 'A single section needs no sub tabs.');
check(str_contains($handlerSource, '$tab->setSection($section);' . "\n            }\n\n            \$saved = \$tab->save(\$input);") && str_contains($handlerSource, 'self::url($this->settingsSlug, $slug, $section)'), 'Saving sets the posted section first and returns to it.');
check((new Api($config))->getSettingsTabUrl('msm-network', 'partners') === 'https://example.test/wp-admin/admin.php?page=rrze-multisite-manager-settings&tab=msm-network&extension_section=partners' && (new Api($config))->getSettingsTabUrl('msm-network') === 'https://example.test/wp-admin/admin.php?page=rrze-multisite-manager-settings&tab=msm-network', 'Api::getSettingsTabUrl() returns the tab and section address.');

// Dashboard views of subplugins.
$viewsOption = 'rrze_multisite_manager_dashboard_views';
$GLOBALS['test_options']['rrze_multisite_manager_monitoring_widget_defaults_version'] = 999;
$GLOBALS['test_filters'][Registry::VIEWS_FILTER] = [
    ['slug' => 'msm-network', 'label' => 'Network', 'widgets' => ['msm-network-peers', 'summary', 'unknown_widget'], 'widths' => ['msm-network-peers' => 'full']],
    ['slug' => 'plugins', 'label' => 'Taken', 'widgets' => ['summary']],
    ['slug' => 'msm-network', 'label' => 'Duplicate', 'widgets' => []],
    ['slug' => 'msm-nolabel', 'label' => '', 'widgets' => []],
];
$available = ['summary', 'plugin_usage', 'msm-network-peers', 'msm-network-queue'];
$viewManager = new RRZE\MultisiteManager\ViewManager();
$views = $viewManager->getViews($available);
check(isset($views['msm-network']) && !isset($views['msm-nolabel']) && $views['plugins']['label'] === 'Plugins', 'Only valid, unreserved, unique extension views are taken.');
check(array_slice(array_keys($views), -2) === ['msm-network', 'all_widgets'], 'Extension views come after the MSM views, before All widgets.');
check($views['msm-network']['widgets'] === ['msm-network-peers', 'summary'] && $views['msm-network']['widths'] === ['msm-network-peers' => 'full'] && !empty($views['msm-network']['system']), 'An extension view is a system view with its preset, available widgets and widths.');
$viewManager->saveViews(['msm-network' => ['widgets_present' => 1, 'widgets' => ['summary']]], $available, '');
check($GLOBALS['test_options'][$viewsOption]['msm-network']['widgets'] === ['summary'] && !empty($GLOBALS['test_options'][$viewsOption]['msm-network']['extension']), 'The administrator can change the widgets of an extension view.');
$GLOBALS['test_filters'][Registry::VIEWS_FILTER][0]['widgets'][] = 'msm-network-queue';
$views = $viewManager->getViews($available);
check($views['msm-network']['widgets'] === ['summary', 'msm-network-queue'], 'Widgets the subplugin adds later are added; removed ones stay removed: ' . implode(', ', $views['msm-network']['widgets']) . '.');
$GLOBALS['test_filters'][Registry::VIEWS_FILTER] = [];
$views = $viewManager->getViews($available);
$viewManager->saveViews([], $available, '');
check(!isset($views['msm-network']) && isset($GLOBALS['test_options'][$viewsOption]['msm-network']), 'The view of an inactive subplugin is hidden but kept for its reactivation.');
$GLOBALS['test_options'][$viewsOption]['msm-own'] = ['label' => 'Own view', 'widgets' => ['summary'], 'system' => false];
$GLOBALS['test_filters'][Registry::VIEWS_FILTER] = [['slug' => 'msm-own', 'label' => 'Taken over', 'widgets' => ['plugin_usage']]];
$views = $viewManager->getViews($available);
check($views['msm-own']['label'] === 'Own view' && empty($views['msm-own']['extension']), 'A subplugin cannot take over a view created by an administrator.');

// Processes in the monitoring.
$GLOBALS['test_filters'][Registry::PROCESSES_FILTER] = [
    ['kind' => 'Website clone', 'state' => 'running', 'target' => 'Site 4', 'target_url' => 'https://example.test/4', 'kind_url' => 'javascript:alert(1)'],
    ['kind' => 'Inventory exchange', 'state' => 'waiting'],
    ['kind' => 'Unknown state', 'state' => 'done'],
    ['state' => 'running'],
];
$activity = ['running' => [], 'waiting' => [], 'network_process_count' => 0];
Registry::addProcesses($activity);
check(count($activity['running']) === 1 && count($activity['waiting']) === 1, 'Only processes with kind and a known state are shown.');
check($activity['running'][0]['group'] === 'extension' && $activity['running'][0]['kind_url'] === '' && $activity['running'][0]['target_url'] === 'https://example.test/4', 'Process rows are normalised, unsafe URLs dropped.');
check($activity['waiting'][0]['target'] === 'Network-wide', 'Without a target the process is network-wide.');

// Inventory passes on only the documented fields.
$normalize = new ReflectionMethod(Inventory::class, 'normalizeSite');
$site = $normalize->invoke(new Inventory($config), 7, ['site_status' => 'active', 'media_bytes' => '1024', 'space_used_bytes' => null, 'websites_total' => 5, 'secret' => 'x']);
check(array_keys($site) === array_merge(['site_id'], Config::EXTENSION_SITE_FIELDS), 'Website rows contain exactly site_id and Config::EXTENSION_SITE_FIELDS.');
check($site['site_id'] === 7 && $site['media_bytes'] === 1024 && $site['space_used_bytes'] === null && $site['site_status'] === 'active', 'Sizes are integers, unmeasured values stay null.');

// Wiring in the MSM.
$main = (string)file_get_contents($root . '/includes/Main.php');
$dashboard = (string)file_get_contents($root . '/includes/Dashboard.php');
$settings = (string)file_get_contents($root . '/includes/Settings.php');
$processActivity = (string)file_get_contents($root . '/includes/ProcessActivity/ProcessActivityService.php');
check(str_contains($main, 'do_action(Extension\\Registry::LOADED_ACTION, new Extension\\Api($this->config));') && Registry::LOADED_ACTION === 'rrze_msm_loaded', 'Main must fire "rrze_msm_loaded" with the Api.');
check(str_contains($dashboard, 'return $widgets + Extension\\Registry::getWidgets(') && str_contains($settings, 'return $widgets + Extension\\Registry::getWidgets('), 'Dashboard and view management must both list extension widgets.');
check(substr_count($dashboard, 'Extension\\Registry::registerPages(') === 2, 'The MSM menu must register extension pages for super admins and other users.');
check(str_contains($processActivity, 'Registry::addProcesses($activity);'), 'The monitoring must show extension processes.');
check(str_contains($settings, "add_action('admin_post_' . Extension\\SettingsTabHandler::SAVE_ACTION") && str_contains($settings, 'foreach (Extension\\Registry::getSettingsTabs() as $slug => $tab) {') && str_contains($settings, '->render($extensionTabs[$currentTab]);') && str_contains($settings, '!isset(Extension\\Registry::getSettingsTabs()[$tab])'), 'The settings page must list, show and save extension tabs.');
check(is_file($root . '/doc/extension-api.md'), 'The interface must be documented in doc/extension-api.md.');

echo "PASS: extension interface " . Api::VERSION . " provides its documented extension points\n";
