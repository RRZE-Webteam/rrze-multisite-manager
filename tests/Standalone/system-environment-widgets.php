<?php
/**
 * Regression for the widgets of the view "System environment"
 * (SystemEnvironmentWidget and its children):
 * - rows of all collected sections form one table; rows flagged page_hidden
 *   (ALTERNATE_WP_CRON while off) are left out;
 * - warnings and link groups are passed on, empty warnings are dropped;
 * - users without super admin rights get a notice instead of the values;
 * - the three widgets default to 50 % and belong to the view
 *   "system_environment".
 * Run: php tests/Standalone/system-environment-widgets.php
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

$GLOBALS['is_super_admin'] = true;

// No subplugin views or widgets in this test (Extension\Registry).
function apply_filters($hook, $value) {
    return $value;
}

function __($text, $domain = '') {
    return $text;
}

function is_super_admin() {
    return $GLOBALS['is_super_admin'];
}

function sanitize_key($key) {
    return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string)$key));
}

function sanitize_text_field($text) {
    return trim((string)$text);
}

function get_site_option($name, $default = false) {
    return $default;
}

function update_site_option($name, $value) {
    return true;
}

function wp_date($format, $timestamp) {
    return gmdate('Y-m-d H:i', (int)$timestamp);
}

function get_option($name, $default = false) {
    return $default;
}

function human_time_diff($from, $to) {
    return (string)round(((int)$to - (int)$from) / 60) . ' min';
}

function wp_get_schedules() {
    return ['hourly' => ['display' => 'Once Hourly']];
}

define('ARRAY_A', 'ARRAY_A');

class WP_Site {
    public $domain = '';
    public $path = '/';
}

function get_sites($args) {
    return $GLOBALS['site_ids'];
}

function get_current_network_id() {
    return 1;
}

function get_site($id) {
    $site = new WP_Site();
    $site->domain = 'site' . (int)$id . '.test';
    $site->path = '/';
    return $site;
}

function untrailingslashit($value) {
    return rtrim((string)$value, '/');
}

function get_admin_url($id = 0, $path = '') {
    return 'https://site' . (int)$id . '.test/wp-admin/' . $path;
}

function is_serialized($data) {
    return is_string($data) && preg_match('/^(?:[aOCsibd]:|N;)/', trim($data)) === 1;
}

function do_action($hook, ...$args) {
    $GLOBALS['test_actions'][] = [$hook, $args];
}

function maybe_unserialize($value) {
    return is_string($value) && $value !== '' ? unserialize($value) : $value;
}

function esc_sql($value) {
    return (string)$value;
}

function number_format_i18n($number, $decimals = 0) {
    return number_format((float)$number, (int)$decimals);
}

function get_site_transient($key) {
    return $GLOBALS['transients'][$key] ?? false;
}

function set_site_transient($key, $value, $expiration = 0) {
    $GLOBALS['transients'][$key] = $value;
    return true;
}

class FakeCronWpdb {
    public string $last_error = '';
    public array $cron = [];
    public array $missing = [];
    public int $queries = 0;

    public function get_blog_prefix($id) {
        return (int)$id === 1 ? 'wp_' : 'wp_' . (int)$id . '_';
    }

    public function suppress_errors($value) {
        return false;
    }

    public function get_results($sql, $output) {
        $this->queries++;
        $this->last_error = '';
        $rows = [];
        preg_match_all('/SELECT (\d+) AS site_id/', $sql, $matches);
        foreach ($matches[1] as $id) {
            if (in_array((int)$id, $this->missing, true)) {
                $this->last_error = 'Table does not exist';
                return [];
            }
            if (isset($this->cron[(int)$id])) {
                // Strings are passed on raw (corrupt or object values).
                $rows[] = ['site_id' => (string)$id, 'option_value' => is_string($this->cron[(int)$id]) ? $this->cron[(int)$id] : serialize($this->cron[(int)$id])];
            }
        }
        return $rows;
    }
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . "\n");
        exit(1);
    }
}

class StubEnvironmentWidget extends RRZE\MultisiteManager\Widgets\SystemEnvironmentWidget {
    public array $collected = [];

    public function getId(): string {
        return 'stub';
    }

    public function getTitle(): string {
        return 'Stub';
    }

    public function getDescription(): string {
        return '';
    }

    protected function collectSections(): array {
        return $this->collected;
    }

    public function data(): array {
        return $this->getTemplateData([]);
    }
}

$widget = (new ReflectionClass(StubEnvironmentWidget::class))->newInstanceWithoutConstructor();
$widget->collected = [
    'sections' => [
        ['key' => 'overview', 'rows' => [['label' => 'Network name', 'value' => 'Net']], 'site_health_links' => [['label' => 'Server', 'url' => 'https://example.test/sh']]],
        ['key' => 'cron', 'rows' => [
            ['label' => 'DISABLE_WP_CRON', 'value' => 'Yes'],
            ['label' => 'ALTERNATE_WP_CRON', 'value' => 'No', 'page_hidden' => true],
            ['label' => 'WP_CRON_LOCK_TIMEOUT', 'value' => '60', 'page_hidden' => false],
        ]],
    ],
    'warnings' => ['Overdue', ''],
    'links' => [['label' => 'Dashboard:', 'links' => [['label' => 'Plugins', 'url' => 'https://example.test/']]]],
];
$data = $widget->data();
check(array_column($data['rows'], 'label') === ['Network name', 'DISABLE_WP_CRON', 'WP_CRON_LOCK_TIMEOUT'], 'Rows of all sections form one table without page_hidden rows.');
check($data['warnings'] === ['Overdue'], 'Warnings are passed on, empty ones dropped.');
check(count($data['link_groups']) === 2 && $data['link_groups'][0]['links'][0]['label'] === 'Server' && $data['link_groups'][1]['links'][0]['label'] === 'Plugins', 'Site Health links of the sections come first, then the widget links.');

$GLOBALS['is_super_admin'] = false;
$data = $widget->data();
check($data['rows'] === [] && $data['warnings'] === [] && $data['link_groups'] === [] && str_contains($data['empty_message'], 'super admins'), 'Without super admin rights no values are shown.');
$GLOBALS['is_super_admin'] = true;

foreach (['MultisiteConfigurationWidget' => 'multisite_configuration', 'DatabaseConfigurationWidget' => 'database_configuration', 'PhpFpmPoolWidget' => 'php_fpm_pool'] as $class => $id) {
    $instance = (new ReflectionClass('RRZE\\MultisiteManager\\Widgets\\' . $class))->newInstanceWithoutConstructor();
    check($instance->getId() === $id, $class . ' has the id ' . $id . '.');
    check($instance->resolveWidth() === 'half', $class . ' defaults to 50 %.');
}

$views = (new RRZE\MultisiteManager\ViewManager())->getViews(['summary', 'multisite_configuration', 'database_configuration', 'php_fpm_pool', 'overdue_cron_events', 'system_storage_usage', 'operational_status', 'storage_history']);
check(($views['system_environment']['widgets'] ?? []) === ['multisite_configuration', 'database_configuration', 'php_fpm_pool', 'overdue_cron_events', 'system_storage_usage', 'operational_status', 'storage_history'], 'The view "system_environment" holds the three configuration widgets and the three charts.');
check(($views['system_environment']['widths'] ?? []) === [], 'The view sets no widths of its own (charts default to 33 %).');
check(!empty($views['system_environment']['system']), 'The view "system_environment" is a system view.');
check(array_search('system_environment', array_keys($views), true) === array_search('all_widgets', array_keys($views), true) - 1, 'The view comes right before "All widgets".');

// Overdue Cron events: only events older than the threshold, oldest first.
$now = 1000000;
$cron = [
    $now - 100 => ['recent_hook' => ['k1' => ['schedule' => false, 'args' => []]]],
    $now - 3600 => ['b_hook' => ['k2' => ['schedule' => 'hourly', 'args' => []]], 'a_hook' => ['k3' => ['schedule' => 'custom', 'args' => []]]],
    $now - 7200 => ['old_hook' => ['k4' => ['args' => []], 'k5' => ['args' => [1]]]],
    'version' => 2,
    $now + 60 => ['future_hook' => ['k6' => []]],
];
$rows = RRZE\MultisiteManager\Widgets\OverdueCronEventsWidget::buildOverdueRows($cron, $now, 300);
check(array_column($rows, 'hook') === ['old_hook', 'old_hook', 'a_hook', 'b_hook'], 'Overdue rows oldest first, recent and future events left out: ' . json_encode(array_column($rows, 'hook')));
check($rows[0]['recurrence'] === 'Once' && $rows[2]['recurrence'] === 'custom' && $rows[3]['recurrence'] === 'Once Hourly', 'Recurrence labels: once, unknown schedule key, schedule display name.');
check($rows[0]['overdue'] === '120 min', 'Overdue time span.');
check(RRZE\MultisiteManager\Widgets\OverdueCronEventsWidget::buildOverdueRows([], $now, 300) === [], 'No events, no rows.');

// Overdue Cron events of all websites: batches, missing tables, cache.
class OverdueProbe extends RRZE\MultisiteManager\Widgets\OverdueCronEventsWidget {
    public function data(): array {
        return $this->getTemplateData([]);
    }
}
$GLOBALS['wpdb'] = new FakeCronWpdb();
$now = time();
$GLOBALS['site_ids'] = range(1, 60);
$GLOBALS['wpdb']->cron = [
    1 => [$now - 3600 => ['main_hook' => ['k' => ['schedule' => 'hourly']]], 'version' => 2],
    7 => [$now - 7200 => ['seven_hook' => ['k' => []]], $now + 60 => ['future' => ['k' => []]]],
    55 => [$now - 600 => ['late_hook' => ['k' => []]]],
    56 => [$now - 10 => ['fresh_hook' => ['k' => []]]],
    // Not decoded: a PHP object and a corrupt value; skipped and logged.
    58 => 'O:8:"stdClass":1:{s:4:"hook";s:3:"bad";}',
    59 => 'a:1:{i:5;s:9:"broken',
];
$GLOBALS['test_actions'] = [];
$GLOBALS['wpdb']->missing = [42];
$GLOBALS['transients'] = [];
$probe = (new ReflectionClass(OverdueProbe::class))->newInstanceWithoutConstructor();
$data = $probe->data();
check(array_column($data['rows'], 'hook') === ['seven_hook', 'main_hook', 'late_hook'], 'Overdue events of all websites, oldest first: ' . json_encode(array_column($data['rows'], 'hook')));
check($data['rows'][0]['site'] === 'site7.test' && str_contains($data['rows'][0]['site_url'], 'site7.test/wp-admin/'), 'Rows name and link the website.');
check(str_contains($data['summary'], 'Overdue events: 3, websites concerned: 3'), 'Summary counts events and websites: ' . $data['summary']);
check(($GLOBALS['test_actions'][0][0] ?? '') === 'rrze.log.warning' && ($GLOBALS['test_actions'][0][1][1]['site_ids'] ?? []) === [58, 59], 'Cron options with objects or corrupt data are skipped (SafeSerializedValue) and logged.');
check($GLOBALS['wpdb']->queries === 2 + 50, 'Two batches; the batch with a missing table is read site by site: ' . $GLOBALS['wpdb']->queries);
$queries = $GLOBALS['wpdb']->queries;
$probe->data();
check($GLOBALS['wpdb']->queries === $queries, 'The second rendering uses the cached reading.');
$GLOBALS['transients'] = [];
$GLOBALS['wpdb']->cron = [];
$data = $probe->data();
check($data['rows'] === [] && $data['empty_status'] === 'success', 'Without overdue events a success notice.');

echo "PASS: system environment widgets (one table, hidden rows, warnings, links, super admin only, 50 %, own view, overdue Cron events).\n";
