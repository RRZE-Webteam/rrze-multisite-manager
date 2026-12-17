<?php
/**
 * Regression for plugin deletion (uninstall.php / Uninstaller): the central
 * tables, all MSM network options and site transients (of every network),
 * MSM site meta and MSM user meta are removed; the manual website status
 * records (Config::UNINSTALL_RETAINED_SITE_META), foreign keys with similar
 * names and the options tables of the websites stay. The generated SQL runs
 * against SQLite, so the LIKE escaping is checked for real.
 * Run: php tests/Standalone/uninstall-cleanup.php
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
define('WP_UNINSTALL_PLUGIN', 'rrze-multisite-manager/rrze-multisite-manager.php');

$GLOBALS['test_actions'] = [];
$GLOBALS['test_deleted_site_options'] = [];

function do_action($hook, ...$args): void {
    $GLOBALS['test_actions'][] = [$hook, $args];
}

function delete_site_option($name): bool {
    $GLOBALS['test_deleted_site_options'][] = $name;

    return true;
}

/** Minimal wpdb on SQLite; LIKE gets the MySQL default escape character. */
class TestWpdb {
    public string $base_prefix = 'wp_';
    public string $sitemeta = 'wp_sitemeta';
    public string $blogmeta = 'wp_blogmeta';
    public string $usermeta = 'wp_usermeta';
    public string $last_error = '';
    public array $queries = [];
    public PDO $pdo;

    public function __construct() {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    }

    public function esc_like(string $text): string {
        return addcslashes($text, '_%\\');
    }

    public function prepare(string $query, ...$args): string {
        $pdo = $this->pdo;
        $i = 0;

        return preg_replace_callback('/%s/', static function () use (&$i, $args, $pdo): string {
            return $pdo->quote((string)$args[$i++]);
        }, $query);
    }

    public function query(string $sql) {
        $this->queries[] = $sql;
        $sql = preg_replace("/LIKE ('(?:[^']|'')*')/", "LIKE $1 ESCAPE '\\'", $sql);
        $sql = str_replace('`', '"', $sql);

        return $this->pdo->exec($sql);
    }

    public function keys(string $table): array {
        return $this->pdo->query("SELECT meta_key FROM {$table} ORDER BY meta_key")->fetchAll(PDO::FETCH_COLUMN);
    }
}

function assertSame($expected, $actual, string $message): void {
    if ($expected !== $actual) {
        fwrite(STDERR, 'FAIL: ' . $message . "\nexpected " . var_export($expected, true) . "\ngot " . var_export($actual, true) . "\n");
        exit(1);
    }
}

$wpdb = new TestWpdb();
$GLOBALS['wpdb'] = $wpdb;

foreach (['wp_sitemeta', 'wp_blogmeta', 'wp_usermeta', 'wp_2_options'] as $table) {
    $column = $table === 'wp_2_options' ? 'option_name' : 'meta_key';
    $wpdb->pdo->exec("CREATE TABLE {$table} (id INTEGER PRIMARY KEY, {$column} TEXT)");
}
$wpdb->pdo->exec('CREATE TABLE wp_rrze_msm_analysis_runs (id INTEGER)');
$wpdb->pdo->exec('CREATE TABLE wp_rrze_msm_analysis_mediaindex (id INTEGER)');
$wpdb->pdo->exec('CREATE TABLE wp_other_plugin_table (id INTEGER)');

$sitemeta = [
    'rrze-multisite-manager',
    'rrze_msm_analysis_schema',
    'rrze_msm_storage_analysis_batch_lock',
    'rrze_multisite_manager_dashboard_views',
    '_site_transient_rrze_msm_site_details_5',
    '_site_transient_timeout_rrze_msm_site_details_5',
    '_site_transient_rrze_multisite_manager_dashboard_metrics_v7_1',
    '_site_transient_timeout_rrze_multisite_manager_dashboard_metrics_v7_1',
    // Not MSM: must stay.
    'rrze-multisite-manager-backup',
    'rrzeXmsm_lookalike',
    'rrze_msmother',
    '_site_transient_rrze_log_cache',
    'site_admins',
];
$blogmeta = [
    'rrze_msm_archived_at',
    'rrze_msm_deleted_at',
    'rrze_msm_spam_at',
    'rrze_msm_status_note',
    'rrze_msm_status_user_id',
    'rrze_msm_monitoring_note',
    'rrze_msm_operational_status',
    'rrze_msm_monitoring_history',
    'rrze_msm_site_detail_cache_version',
    'other_plugin_meta',
];
$usermeta = ['rrze_msm_widget_orders', 'rrze_last_login', 'rrze_users_activity', 'wp_capabilities'];
$siteOptions = ['rrze_msm_registered_image_sizes', 'rrze_msm_site_storage_analysis_result'];

foreach (['wp_sitemeta' => $sitemeta, 'wp_blogmeta' => $blogmeta, 'wp_usermeta' => $usermeta] as $table => $keys) {
    foreach ($keys as $key) {
        $wpdb->pdo->exec("INSERT INTO {$table} (meta_key) VALUES (" . $wpdb->pdo->quote($key) . ')');
    }
}
foreach ($siteOptions as $key) {
    $wpdb->pdo->exec('INSERT INTO wp_2_options (option_name) VALUES (' . $wpdb->pdo->quote($key) . ')');
}

require dirname(__DIR__, 2) . '/uninstall.php';

$tables = $wpdb->pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);
assertSame(['wp_2_options', 'wp_blogmeta', 'wp_other_plugin_table', 'wp_sitemeta', 'wp_usermeta'], $tables, 'Central MSM tables are dropped, foreign tables stay');

$expectedSitemeta = ['_site_transient_rrze_log_cache', 'rrze-multisite-manager-backup', 'rrzeXmsm_lookalike', 'rrze_msmother', 'site_admins'];
sort($expectedSitemeta);
assertSame($expectedSitemeta, $wpdb->keys('wp_sitemeta'), 'All MSM network options and site transients are removed, nothing else (escaped "_" in LIKE)');

$expectedBlogmeta = ['other_plugin_meta', 'rrze_msm_archived_at', 'rrze_msm_deleted_at', 'rrze_msm_monitoring_note', 'rrze_msm_spam_at', 'rrze_msm_status_note', 'rrze_msm_status_user_id'];
assertSame($expectedBlogmeta, $wpdb->keys('wp_blogmeta'), 'Site meta: manual status records stay, monitoring and cache values are removed');

assertSame(['rrze_last_login', 'rrze_users_activity', 'wp_capabilities'], $wpdb->keys('wp_usermeta'), 'User meta: only MSM keys are removed, login data of other plugins stays');

$remainingOptions = $wpdb->pdo->query('SELECT option_name FROM wp_2_options ORDER BY option_name')->fetchAll(PDO::FETCH_COLUMN);
assertSame($siteOptions, $remainingOptions, 'Options tables of the websites are not touched');

$siteQueries = array_filter($wpdb->queries, static function (string $sql): bool {
    return str_contains($sql, '_options');
});
assertSame([], array_values($siteQueries), 'No query per website');

assertSame(['rrze-multisite-manager'], $GLOBALS['test_deleted_site_options'], 'Main settings are also deleted through the API (object cache)');
assertSame('rrze.log.info', $GLOBALS['test_actions'][0][0] ?? '', 'The deletion is logged through rrze.log.info');
assertSame(['tables' => 14, 'network_options' => 8, 'site_meta' => 3, 'user_meta' => 1], $GLOBALS['test_actions'][0][1][1] ?? null, 'The log names the deleted rows per area');

echo "OK uninstall-cleanup\n";
