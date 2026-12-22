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
 * - Inventory passes on only the documented website fields, and the key
 *   figures and website states of the dashboard cache (1.4.0);
 * - stat tile and status key classes are styled and documented (1.4.0).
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

function number_format_i18n($number, $decimals = 0) {
    return number_format((float)$number, (int)$decimals, ',', '.');
}

function sanitize_html_class($class, $fallback = '') {
    $class = (string)preg_replace('/[^A-Za-z0-9_-]/', '', (string)$class);
    return $class !== '' ? $class : $fallback;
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

function esc_html__($text, $domain = 'default') {
    return esc_html($text);
}

function _nx($single, $plural, $number, $context, $domain = 'default') {
    return (int)$number === 1 ? $single : $plural;
}

function _x($text, $context, $domain = 'default') {
    return $text;
}

function esc_attr__($text, $domain = 'default') {
    return esc_attr($text);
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

// Key figures and website states (1.4.0).
$normalizeFigures = new ReflectionMethod(Inventory::class, 'normalizeFigures');
$figures = $normalizeFigures->invoke(new Inventory($config), [
    'summary' => ['total_sites' => 100, 'active_sites' => 92, 'total_users' => '250', 'super_admins' => 3, 'total_plugins' => 80, 'network_active_plugins' => 12, 'total_themes' => 9, 'network_enabled_themes' => 4, 'secret' => 'x'],
    'status_distribution' => [['status_key' => 'active_public', 'value' => 90], ['status_key' => 'blocked', 'value' => 2], ['status_key' => 'unknown', 'value' => 5], 'junk'],
    'operational_status_distribution' => [['status_key' => 'technically_reachable', 'value' => 80], ['status_key' => 'dns_missing', 'value' => -4]],
    'network_storage_usage' => ['total_used_bytes' => 5000, 'volume_total_bytes' => null, 'capacity_bytes' => 90000],
]);
check(array_keys($figures) === ['sites_total', 'sites_active', 'users_total', 'super_admins', 'plugins_total', 'plugins_network_active', 'themes_total', 'themes_network_enabled', 'storage_used_bytes', 'storage_volume_bytes', 'storage_capacity_bytes', 'site_status', 'operational_status'], 'Dashboard figures contain exactly the documented keys.');
check($figures['users_total'] === 250 && $figures['super_admins'] === 3 && $figures['themes_network_enabled'] === 4 && $figures['sites_active'] === 92 && $figures['storage_used_bytes'] === 5000 && $figures['storage_volume_bytes'] === null && $figures['storage_capacity_bytes'] === 90000, 'Key figures are integers, an unknown volume stays null.');
check($figures['site_status'] === ['active_public' => 90, 'active_private' => 0, 'archived' => 0, 'blocked' => 2, 'deleted' => 0], 'Website states: every documented key, unknown keys dropped.');
check(array_keys($figures['operational_status']) === ['automatic', 'technically_reachable', 'provisioning', 'dns_missing', 'technically_unreachable', 'out_of_service'] && $figures['operational_status']['technically_reachable'] === 80 && $figures['operational_status']['dns_missing'] === 0, 'Operational states: every documented key, negative values 0.');
check(array_keys(array_merge($figures['site_status'], $figures['operational_status'])) === array_keys(Config::EXTENSION_STATUS_KEY_CLASSES), 'Every state key has a status key class.');
check((new Api($config))->getStatusKeyClasses() === Config::EXTENSION_STATUS_KEY_CLASSES, 'Api::getStatusKeyClasses() gives the status key classes.');

// Segmented bars and status colours (1.5.0).
$bars = (new Api($config))->renderSegmentedBars([['label' => 'Net <b>', 'url' => 'https://a.example/', 'share' => 1, 'value_label' => '12', 'aria_label' => 'Net: 12', 'parts' => [['value' => 10, 'color' => '#43A047', 'color_dark' => '#43A047', 'title' => 'Active: 10']]]], [['label' => 'Active', 'color' => '#43A047', 'color_dark' => '#43A047']], 'Websites');
check($bars === RRZE\MultisiteManager\Support\WidgetMarkup::segmentedBars([['label' => 'Net <b>', 'url' => 'https://a.example/', 'share' => 1, 'value_label' => '12', 'aria_label' => 'Net: 12', 'parts' => [['value' => 10, 'color' => '#43A047', 'color_dark' => '#43A047', 'title' => 'Active: 10']]]], [['label' => 'Active', 'color' => '#43A047', 'color_dark' => '#43A047']], 'Websites') && str_contains($bars, 'role="img" aria-label="Net: 12"') && !str_contains($bars, '<b>'), 'Api::renderSegmentedBars() draws the MSM markup, escaped, with a text alternative.');
check((new Api($config))->renderSegmentedBars([], [], 'x') === '', 'Without rows there is no markup.');
$statusColors = (new Api($config))->getSiteStatusColors();
$hexColors = 0;
foreach ($statusColors as $statusColor) {
    $hexColors += preg_match('/^#[0-9a-f]{6}$/i', (string)$statusColor);
}
check(array_keys($statusColors) === array_keys(Config::EXTENSION_STATUS_KEY_CLASSES) && $hexColors === count($statusColors), 'Api::getSiteStatusColors() gives a hex colour for every state.');
// Stacked bars (1.7.0).
$stackedSeries = [['key' => 'a', 'label' => 'Uploads <i>', 'color' => '#4394e5', 'color_dark' => '#4394e5'], ['key' => 'b', 'label' => 'Database', 'color' => '#f0f0f0', 'color_dark' => 'red;x']];
$stackedRows = [
    ['label' => 'Net <b>', 'url' => 'https://a.example/', 'total' => 100, 'total_label' => '100 GB', 'values' => ['a' => ['value' => 95, 'label' => '95 GB'], 'b' => ['value' => 5, 'label' => '5 GB']]],
    ['label' => 'Small', 'total' => 50, 'total_label' => '50 GB', 'values' => ['a' => ['value' => 50, 'label' => '50 GB'], 'b' => ['value' => null, 'label' => '']]],
];
$stacked = (new Api($config))->renderStackedBars($stackedRows, $stackedSeries, 'Storage');
check(str_contains($stacked, 'class="rrze-msm-stacked-chart"') && str_contains($stacked, 'data-rrze-msm-stacked-view="table"') && str_contains($stacked, '<div class="rrze-msm-trend-chart-table rrze-msm-stacked-table" hidden>'), 'Stacked bars: chart, toggle and table hidden behind the toggle.');
check(substr_count($stacked, 'class="rrze-msm-stacked-part ') === 3 && substr_count($stacked, 'tabindex="0"') === 3 && str_contains($stacked, 'aria-label="Uploads &lt;i&gt;: 95 GB (95 %)"') && str_contains($stacked, 'data-rrze-msm-tip-share="5 %"'), 'Stacked bars: every known part a focusable segment with part, value and share; unknown parts not drawn.');
check(substr_count($stacked, 'rrze-msm-stacked-part-value') === 2 && str_contains($stacked, '>95 GB</span>') && !str_contains($stacked, '>5 GB</span>'), 'Stacked bars: values only in segments that are wide enough.');
check(str_contains($stacked, '--rrze-msm-bar-share:0.5') && str_contains($stacked, '<a href="https://a.example/">Net &lt;b&gt;</a>') && str_contains($stacked, '<td class="rrze-msm-col-numeric">–</td>') && !str_contains($stacked, '<b>') && !str_contains($stacked, 'red;x'), 'Stacked bars: length relative to the largest row, link, "–" for unknown values, everything escaped, only hex colours.');
check(\RRZE\MultisiteManager\Presentation\StackedBarChart::textColor('#4394e5') === '#1e1e1e' && \RRZE\MultisiteManager\Presentation\StackedBarChart::textColor('#1d4ed8') === '#ffffff' && \RRZE\MultisiteManager\Presentation\StackedBarChart::textColor('#f0f0f0') === '#1e1e1e', 'Stacked bars: text colour with the higher contrast.');
check((new Api($config))->renderStackedBars([], $stackedSeries, 'x') === '' && str_contains((string)file_get_contents($root . '/doc/extension-api.md'), '`renderStackedBars(array $rows, array $series, string $label): string`'), 'Stacked bars: empty without rows, documented.');
$stackedScript = (string)file_get_contents($root . '/src/js/rrze-multisite-manager.js');
check(str_contains($stackedScript, 'function initStackedCharts()') && str_contains($stackedScript, "addEventListener('focus', showTip)") && str_contains($stackedScript, "event.key === 'Escape'"), 'Stacked bars: script with tooltip on focus, closable with Escape.');
$storageColors = (new Api($config))->getStorageColors();
check(array_keys($storageColors) === ['filesystem', 'database'] && preg_match('/^#[0-9a-f]{6}$/i', $storageColors['database']['dark']) === 1 && str_contains($extensionDoc, '`getStorageColors(): array`'), 'Api::getStorageColors() gives light and dark colours of file system and database, documented.');
$extensionDoc = (string)file_get_contents($root . '/doc/extension-api.md');
check(str_contains($extensionDoc, '`renderSegmentedBars(array $rows, array $legend, string $label): string`') && str_contains($extensionDoc, '### Segmented bars'), 'renderSegmentedBars() is documented.');
foreach (Config::EXTENSION_STATUS_KEY_CLASSES as $statusClass) {
    check(str_contains($scss, '.rrze-msm-stat-key.' . $statusClass . ' '), 'The status key class ' . $statusClass . ' must have styles.');
    check(str_contains($extensionDoc, '`Config::EXTENSION_STATUS_KEY_CLASSES`'), 'The status key classes must be documented.');
}
$tiles = RRZE\MultisiteManager\Support\WidgetMarkup::statTiles([['label' => 'Sites', 'value' => 5, 'detail' => 'of which 4 active', 'key_class' => 'rrze-msm-status-active']]);
check($tiles === '<ul class="rrze-msm-stat-tiles"><li class="rrze-msm-stat-tile"><span class="rrze-msm-stat-label"><span class="rrze-msm-stat-key rrze-msm-status-active" aria-hidden="true"></span>Sites</span><span class="rrze-msm-stat-value">5</span><span class="rrze-msm-stat-detail">of which 4 active</span></li></ul>', 'The stat tiles of the MSM use the documented markup.');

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

// Ring chart of the MSM widgets (1.8.0).
$pie = (new Api($config))->renderPieChart([['label' => 'Active <b>', 'value' => 3, 'status_key' => 'active_public'], ['label' => 'Archived', 'value' => 1, 'status_key' => 'archived'], ['label' => 'Empty', 'value' => 0, 'status_key' => 'deleted']], 'Nothing', true);
check(str_contains($pie, 'rrze-msm-pie-donut') && substr_count($pie, 'class="rrze-msm-pie-slice ') === 2 && str_contains($pie, 'Active &lt;b&gt;') && !str_contains($pie, '<b>') && !str_contains($pie, 'Empty'), 'Ring chart: one slice per value above 0, labels escaped.');
check(str_contains($pie, '--rrze-msm-series:' . $config->getSiteStatusColor('active_public')) && str_contains($pie, '75 %') && str_contains($pie, '4 websites'), 'Ring chart: colour of the website state, share, total as websites.');
$categoryPie = (new Api($config))->renderPieChart([['label' => 'A', 'value' => 2, 'accent' => 'category'], ['label' => 'B', 'value' => 2, 'accent' => 'category']], 'Nothing');
check(substr_count($categoryPie, 'class="rrze-msm-pie-slice ') === 2 && !str_contains($categoryPie, 'websites') && str_contains($categoryPie, '50 %'), 'Ring chart: category colours, plain numbers without website counts.');
check(str_contains((new Api($config))->renderPieChart([['label' => 'A', 'value' => 0]], 'Nothing <i>'), 'Nothing &lt;i&gt;') && str_contains((string)file_get_contents($root . '/doc/extension-api.md'), '`renderPieChart(array $items, string $emptyMessage, bool $websiteCounts = false): string`'), 'Ring chart: notice without values, documented.');

// Table with filter, rows per page and pagination (1.9.0).
$GLOBALS['test_options'][$config->getOptionName()] = ['dashboard_activity_site_limit' => 25];
$filterTable = (new Api($config))->renderFilterTable(['Name', 'Local', 'Partner <b>'], [['name' => 'Akismet', 'cells' => ['Akismet', '5.3', '']], ['name' => 'Ünicode <i>', 'cells' => ['Ünicode <i>', '', '1.0']]], ['table_id' => 'msm-network-plugins', 'filter_label' => 'Filter plugins:', 'filter_placeholder' => 'Search by plugin name']);
check(str_contains($filterTable, 'class="rrze-msm-site-table-wrap rrze-msm-server-sorted rrze-msm-extension-table" data-table-id="msm-network-plugins" data-default-per-page="25"') && str_contains($filterTable, 'class="rrze-msm-site-table-search" id="rrze-msm-filter-msm-network-plugins" placeholder="Search by plugin name"') && str_contains($filterTable, '<label for="rrze-msm-filter-msm-network-plugins">Filter plugins:</label>'), 'Filter table: markup of the MSM tables, filter field with label, default rows from the setting.');
check(str_contains($filterTable, '<option value="25" selected="selected">Default (25)</option><option value="10">10</option><option value="30">30</option><option value="50">50</option><option value="100">100</option>') && str_contains($filterTable, 'rrze-msm-site-table-pagination'), 'Filter table: "Show:" with the default first, then the MSM steps; pagination below.');
check(str_contains($filterTable, '<th scope="col">Partner &lt;b&gt;</th>') && str_contains($filterTable, '<tr data-sort-name="ünicode &lt;i&gt;"><th scope="row">Ünicode &lt;i&gt;</th><td></td><td>1.0</td></tr>') && !str_contains($filterTable, '<i>') && !str_contains($filterTable, '<b>'), 'Filter table: first cell as row header, filter text in lower case, everything escaped.');
$GLOBALS['test_options'][$config->getOptionName()] = ['dashboard_activity_site_limit' => 10];
check(substr_count((new Api($config))->renderFilterTable(['Name'], [['name' => 'a', 'cells' => ['a']]]), '<option ') === 4 && (new Api($config))->renderFilterTable(['Name'], []) === '' && str_contains((string)file_get_contents($root . '/doc/extension-api.md'), '`renderFilterTable(array $columns, array $rows, array $args = []): string`'), 'Filter table: default 10 not listed twice, empty without rows, documented.');

// Links to plugin and theme details (1.10.0).
check((new Api($config))->getPluginDetailsUrl('akismet/akismet.php') === 'https://example.test/wp-admin/admin.php?page=rrze-multisite-manager-plugin-details&plugin=akismet%2Fakismet.php' && (new Api($config))->getThemeDetailsUrl('fau') === 'https://example.test/wp-admin/admin.php?page=rrze-multisite-manager-theme-details&theme=fau', 'Detail addresses of plugin and theme pages of the MSM.');
$linkedTable = (new Api($config))->renderFilterTable(['Name'], [['name' => 'A', 'cells' => ['A <b>'], 'url' => 'https://example.test/x?a=1&b=2'], ['name' => 'B', 'cells' => ['B'], 'url' => 'javascript:alert(1)'], ['name' => 'C', 'cells' => ['C']]]);
check(str_contains($linkedTable, '<th scope="row"><a href="https://example.test/x?a=1&b=2">A &lt;b&gt;</a></th>') && str_contains($linkedTable, '<th scope="row">B</th>') && str_contains($linkedTable, '<th scope="row">C</th>') && !str_contains($linkedTable, 'javascript'), 'Filter table: first cell linked with an http(s) address only.');
check((new Api($config))->isCompatible('1.9.0') && (new Api($config))->isCompatible('1.10.0') && !(new Api($config))->isCompatible('1.99.0'), 'Version 1.10.0 and later are newer than 1.9.0 (numeric comparison).');

// Status icons and hidden column labels (1.11.0).
$statusTable = (new Api($config))->renderFilterTable(['Name', ['label' => 'Version status', 'hidden' => true], 'Local'], [['name' => 'A', 'cells' => ['A', ['status' => 'ok', 'label' => 'Same <version>'], '1']], ['name' => 'B', 'cells' => ['B', ['status' => 'unknown', 'label' => 'No version', 'color' => 'warning'], '']], ['name' => 'C', 'cells' => ['C', ['status' => 'bogus', 'label' => 'x'], '']]]);
check(str_contains($statusTable, '<th scope="col"><span class="screen-reader-text">Version status</span></th>'), 'Filter table: hidden column label only for screen readers.');
check(str_contains($statusTable, '<td class="rrze-msm-status-cell"><span class="rrze-msm-status-icon is-ok" title="Same &lt;version&gt;"><svg ') && str_contains($statusTable, '<path d="M9 12L11 14L15 10"/>') && str_contains($statusTable, '<span class="screen-reader-text">Same &lt;version&gt;</span>'), 'Filter table: status icon of the design system with word as tooltip and for screen readers, escaped.');
check(str_contains($statusTable, 'rrze-msm-status-icon is-warning" title="No version"') && str_contains($statusTable, 'M9.75 10.25C9.75') && str_contains($statusTable, '<td class="rrze-msm-status-cell"></td>'), 'Filter table: colour of another status on request, unknown status draws nothing.');
check(str_contains((string)file_get_contents($root . '/src/sass/widgets/_widget-base.scss'), '.rrze-msm-status-icon.is-critical'), 'Status icon colours are styled.');

// Address of a dashboard view and widget anchor (1.12.0).
check((new Api($config))->getDashboardViewUrl('msm-network') === 'https://example.test/wp-admin/admin.php?page=rrze-multisite-manager-dashboard&view=msm-network' && (new Api($config))->getDashboardViewUrl('msm-network', 'msm_network_inventory_3') === 'https://example.test/wp-admin/admin.php?page=rrze-multisite-manager-dashboard&view=msm-network#rrze-msm-widget-msm_network_inventory_3', 'Address of a dashboard view, optionally with jump to a widget.');
check(Api::getWidgetAnchor('Ab <x>') === 'rrze-msm-widget-abx' && str_contains((string)file_get_contents($root . '/templates/widgets/extension-widget.php'), 'id="<?php echo esc_attr(\\RRZE\\MultisiteManager\\Extension\\Api::getWidgetAnchor((string)$widget_id)); ?>"'), 'Extension widgets carry the anchor id.');
// Action for the assets of extensions (1.12.0).
$GLOBALS['test_actions'] = [];
$_GET = ['page' => 'rrze-multisite-manager-settings', 'tab' => 'views'];
RRZE\MultisiteManager\Extension\AssetsAction::fire($config, 'default');
$_GET = ['page' => 'rrze-multisite-manager-settings', 'tab' => 'nonsense'];
RRZE\MultisiteManager\Extension\AssetsAction::fire($config, 'default');
$_GET = ['page' => 'rrze-multisite-manager-dashboard', 'view' => 'msm-network'];
RRZE\MultisiteManager\Extension\AssetsAction::fire($config, 'msm-network');
$_GET = ['page' => 'rrze-multisite-manager-plugin-details', 'tab' => 'x'];
RRZE\MultisiteManager\Extension\AssetsAction::fire($config, 'default');
$_GET = [];
$fired = [];

foreach ($GLOBALS['test_actions'] as $action) {
    if ($action[0] === 'rrze_msm_extension_enqueue_assets') {
        $fired[] = $action;
    }
}

check(count($fired) === 4 && $fired[0] === ['rrze_msm_extension_enqueue_assets', ['settings', ['page' => 'rrze-multisite-manager-settings', 'tab' => 'views', 'view' => '']]] && $fired[1][1][1]['tab'] === 'general', 'Asset action on the settings page with the checked tab (built-in tab; unknown tab is general).');
check($fired[2][1] === ['dashboard', ['page' => 'rrze-multisite-manager-dashboard', 'tab' => '', 'view' => 'msm-network']] && $fired[3][1] === ['other', ['page' => 'rrze-multisite-manager-plugin-details', 'tab' => '', 'view' => '']] && str_contains((string)file_get_contents($root . '/includes/Dashboard.php'), 'Extension\\AssetsAction::fire($this->config, $this->getCurrentViewSlug());'), 'Asset action on the dashboard with the view, on other MSM pages as "other"; fired from the MSM asset loading.');

echo "PASS: extension interface " . Api::VERSION . " provides its documented extension points\n";
