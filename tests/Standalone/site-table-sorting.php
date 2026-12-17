<?php
/**
 * Regression for the sorting of server-paginated site tables:
 * - renderSiteTable() and renderStatusSiteTable() sort all rows on the server
 *   before paginating, so page 1 of "Most recently created sites" starts with
 *   the newest site, and mark the wrapper as server-sorted so a click on a
 *   column header reloads the page instead of sorting only the visible rows;
 * - a requested sort column and direction from the URL wins over the default
 *   and is reflected in data-sort-key / data-sort-direction;
 * - the dashboard batch payload takes the newest sites by registration date,
 *   not the first sites in site ID order;
 * - "Problematic websites" shows since when each website has its current
 *   operational status.
 * Run: php tests/Standalone/site-table-sorting.php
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

function _n($single, $plural, $number, $domain = '') {
    return $number === 1 ? $single : $plural;
}

function esc_html__($text, $domain = '') {
    return htmlspecialchars((string)$text, ENT_QUOTES);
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

function esc_url($url) {
    return (string)$url;
}

function sanitize_key($key) {
    return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string)$key));
}

function sanitize_html_class($class) {
    return preg_replace('/[^A-Za-z0-9_-]/', '', (string)$class);
}

function sanitize_text_field($text) {
    return trim((string)$text);
}

function wp_unslash($value) {
    return $value;
}

function absint($value) {
    return abs((int)$value);
}

function admin_url($path = '') {
    return 'https://example.test/wp-admin/' . $path;
}

function add_query_arg($args, $url) {
    return $url . '?' . http_build_query($args);
}

function number_format_i18n($number) {
    return (string)$number;
}

function selected($selected, $current, $display = true) {
    return (string)$selected === (string)$current ? ' selected="selected"' : '';
}

function wp_date($format, $timestamp) {
    return gmdate($format, (int)$timestamp);
}

function get_date_from_gmt($date, $format = 'Y-m-d H:i:s') {
    return gmdate($format, (int)strtotime($date . ' GMT'));
}

function wp_kses_allowed_html($context = '') {
    return [];
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }
}

/** Badges need the full plugin configuration; they are not part of this test. */
class ProblemSitesTestWidget extends RRZE\MultisiteManager\Widgets\ProblemSitesWidget {
    protected function renderWebsiteOverviewOperationalStatusBadges(array $site): string {
        return '';
    }
}

function buildSites(): array {
    $sites = [];

    // Site ID order is the opposite of the registration order.
    for ($id = 1; $id <= 15; $id++) {
        $sites[] = [
            'id' => 0,
            'site_id_for_test' => $id,
            'name' => 'Site ' . chr(64 + $id),
            'name_sort' => 'site ' . strtolower(chr(64 + $id)),
            'url' => '',
            'registered_timestamp' => 2000000000 - ($id * 86400),
            'last_updated_timestamp' => 1900000000 + ($id * 3600),
            'admin_email' => '',
        ];
    }

    return $sites;
}

function rowNames(string $html): array {
    preg_match_all('/<strong>([^<]+)<\/strong>/', $html, $matches);

    return $matches[1];
}

$reflection = new ReflectionClass(RRZE\MultisiteManager\Widgets\RecentSitesWidget::class);
$widget = $reflection->newInstanceWithoutConstructor();
$sites = buildSites();
$_GET = [];

// Default: newest first across all pages, wrapper marked as server-sorted.
$html = $widget->renderSiteTable(array_reverse($sites), ['table_id' => 'recent_sites', 'default_per_page' => 10, 'sort_key' => 'registered', 'sort_direction' => 'desc']);
$names = rowNames($html);
check(count($names) === 10, 'page 1 shows 10 rows');
check($names[0] === 'Site A', 'newest site is on top of page 1, got ' . $names[0]);
check($names[9] === 'Site J', 'page 1 ends with the 10th newest site, got ' . $names[9]);
check(str_contains($html, 'rrze-msm-server-sorted'), 'site table is marked as server-sorted');
check(str_contains($html, 'data-sort-key="registered"') && str_contains($html, 'data-sort-direction="desc"'), 'default sort is announced');

// A requested column from the URL sorts across all pages.
$_GET = ['rrze_msm_recent_sites_sort' => 'registered', 'rrze_msm_recent_sites_order' => 'asc'];
$html = $widget->renderSiteTable($sites, ['table_id' => 'recent_sites', 'default_per_page' => 10, 'sort_key' => 'registered', 'sort_direction' => 'desc']);
$names = rowNames($html);
check($names[0] === 'Site O', 'ascending registration puts the oldest site first, got ' . $names[0]);
check(str_contains($html, 'data-sort-direction="asc"'), 'requested direction is announced');

$_GET = ['rrze_msm_recent_sites_sort' => 'last_updated', 'rrze_msm_recent_sites_order' => 'desc'];
$html = $widget->renderSiteTable($sites, ['table_id' => 'recent_sites', 'default_per_page' => 10, 'sort_key' => 'registered', 'sort_direction' => 'desc']);
$names = rowNames($html);
check($names[0] === 'Site O', 'last updated descending puts the most recently updated site first, got ' . $names[0]);
check(str_contains($html, 'data-sort-key="last-updated"'), 'requested column is announced');

// Status tables use the same server-side sorting.
$_GET = [];
$html = $widget->renderStatusSiteTable($sites, ['table_id' => 'archived_sites', 'default_per_page' => 10, 'status_type' => 'archive', 'sort_key' => 'registered', 'sort_direction' => 'desc']);
$names = rowNames($html);
check($names[0] === 'Site A', 'status table sorts across all pages, got ' . $names[0]);
check(str_contains($html, 'rrze-msm-server-sorted'), 'status table is marked as server-sorted');

// Recent websites widget: newest by registration date, not by site ID.
$sorted = RRZE\MultisiteManager\Widgets\SiteLists::sortByRegistered(array_reverse($sites));
check($sorted[0]['name'] === 'Site A' && $sorted[14]['name'] === 'Site O', 'batch overview is sorted newest first');

// Problematic websites: date of the current operational status.
$problemWidget = (new ReflectionClass(ProblemSitesTestWidget::class))->newInstanceWithoutConstructor();
$problemSite = ['id' => 0, 'name' => 'Broken', 'name_sort' => 'broken', 'url' => '', 'operational_status' => 'unreachable', 'last_availability_check' => '2026-12-14 08:00:00', 'operational_status_changed_at' => '2026-12-01 10:30:00'];
$html = $problemWidget->renderOperationalStatusSiteTable([$problemSite], ['table_id' => 'problem_sites', 'default_per_page' => 10, 'show_status_since' => true]);
check(str_contains($html, '<th>Status since</th>') && str_contains($html, '01.12.2026 10:30'), 'problem table shows the date of the current status');
$html = $problemWidget->renderOperationalStatusSiteTable([$problemSite], ['table_id' => 'problem_sites', 'default_per_page' => 10]);
check(!str_contains($html, 'Status since'), 'status date column is optional');

// Column "Site" sorts by the address (domain and path), not by the title.
$urlSites = [
    ['id' => 0, 'name' => 'Alpha', 'name_sort' => 'alpha', 'url' => 'https://zeta.example.test/', 'registered_timestamp' => 1, 'last_updated_timestamp' => 1, 'admin_email' => ''],
    ['id' => 0, 'name' => 'Zulu', 'name_sort' => 'zulu', 'url' => 'https://alpha.example.test/', 'registered_timestamp' => 2, 'last_updated_timestamp' => 2, 'admin_email' => ''],
    ['id' => 0, 'name' => 'Mike', 'name_sort' => 'mike', 'url' => 'http://mid.example.test/', 'registered_timestamp' => 3, 'last_updated_timestamp' => 3, 'admin_email' => ''],
];
$_GET = ['rrze_msm_recent_sites_sort' => 'name', 'rrze_msm_recent_sites_order' => 'asc'];
$html = $widget->renderSiteTable($urlSites, ['table_id' => 'recent_sites', 'default_per_page' => 10, 'sort_key' => 'registered', 'sort_direction' => 'desc']);
check(rowNames($html) === ['Zulu', 'Mike', 'Alpha'], 'site column sorts by domain, got ' . implode(',', rowNames($html)));
check(str_contains($html, 'data-sort-name="alpha.example.test/"'), 'row sort attribute holds the address without scheme');
$_GET = [];

// The widget templates pass the tables through wp_kses(): the rows must
// keep their data-sort-* attributes, or the script sorts by cell text.
$allowed = (new ReflectionMethod($widget, 'getWidgetTableAllowedHtml'))->invoke($widget);
check(!empty($allowed['tr']['data-*']), 'wp_kses keeps data-sort-* on table rows');

// Server-sorted tables are not sorted again in the browser.
$script = (string)file_get_contents(dirname(__DIR__, 2) . '/src/js/rrze-multisite-manager.js');
check(preg_match("/if \\(!wrapper\\.classList\\.contains\\('rrze-msm-server-sorted'\\)\\) \\{\\s*sortSiteTableRows\\(wrapper, rows\\);/", $script) === 1, 'script leaves server-sorted rows in server order');

echo 'PASS: site tables sort across all pages by address, newest sites first, problem table shows status date' . PHP_EOL;
