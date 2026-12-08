<?php
/**
 * Regression for the website search of SiteOverviewWidget.
 * - Search term: query parameter, trimmed, ignored below
 *   Config::SITE_TABLE_SEARCH_MIN_LENGTH characters.
 * - Filter: domain/URL or title, case-insensitive.
 * - renderSiteOverviewTable() with search = true filters before pagination,
 *   uses its own parameter per table, keeps the other query arguments
 *   (theme, sort order) but drops the page number of the table.
 * - Without the option, the table ignores the parameter.
 * Run: php tests/Standalone/site-overview-search.php
 */
declare(strict_types=1);

if (!defined('ABSPATH')) {
    if (PHP_SAPI !== 'cli') {
        exit;
    }
}

if (defined('ABSPATH')) {
    throw new RuntimeException('Run this test in a separate PHP process, outside WordPress.');
}
define('ABSPATH', __DIR__ . '/');

spl_autoload_register('rrzeMsmSiteOverviewSearchAutoload');

function rrzeMsmSiteOverviewSearchAutoload(string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';

    if (str_starts_with($class, $prefix)) {
        $path = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($path)) {
            require_once $path;
        }
    }
}

function __($message, $domain = '') {
    return $message;
}

function esc_html__($message, $domain = '') {
    return esc_html($message);
}

function esc_attr__($message, $domain = '') {
    return esc_attr($message);
}

function esc_html($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

function esc_attr($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

function esc_url($url) {
    return htmlspecialchars((string)$url, ENT_QUOTES, 'UTF-8');
}

function sanitize_key($key) {
    return preg_replace('/[^a-z0-9_\-]/', '', strtolower((string)$key));
}

function sanitize_text_field($text) {
    return trim(strip_tags((string)$text));
}

function wp_unslash($value) {
    return $value;
}

function admin_url($path = '') {
    return 'https://example.org/wp-admin/' . $path;
}

function add_query_arg($args, $url) {
    return $url . (empty($args) ? '' : '?' . http_build_query($args));
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }
}

/** Captures the rows handed to pagination instead of rendering them. */
class RrzeMsmSearchTestWidget extends RRZE\MultisiteManager\Widgets\SiteOverviewWidget {
    public array $paginatedSites = [];

    protected function getServerPaginatedSiteRows(array $sites, string $tableId, int $perPage, string $sortKey = '', string $sortDirection = 'asc'): array {
        $this->paginatedSites = $sites;

        return ['sites' => [], 'html' => '', 'per_page' => $perPage, 'sort_key' => $sortKey, 'sort_direction' => $sortDirection];
    }
}

$widget = (new ReflectionClass(RrzeMsmSearchTestWidget::class))->newInstanceWithoutConstructor();
$sites = [
    ['id' => 1, 'name' => 'Institut für Physik', 'url' => 'https://www.physik.example.org/'],
    ['id' => 2, 'name' => 'Lehrstuhl Chemie', 'url' => 'https://chemie.example.org/'],
    ['id' => 3, 'name' => 'Physikalisches Kolloquium', 'url' => 'https://kolloquium.example.net/'],
    'not a site',
];

// 1. Search term.
$_GET = ['q' => '  phy  '];
check($widget->getSiteSearchTerm('q') === 'phy', 'The term must be trimmed.');
$_GET = ['q' => 'ph'];
check($widget->getSiteSearchTerm('q') === '', 'Terms below the minimum length are ignored.');
$_GET = ['q' => 'ÄÖü'];
check($widget->getSiteSearchTerm('q') === 'ÄÖü', 'The minimum length counts characters, not bytes.');
$_GET = [];
check($widget->getSiteSearchTerm('q') === '', 'Without parameter there is no term.');

// 2. Filter by domain or title.
check(array_column($widget->filterSitesBySearch($sites, 'example.org'), 'id') === [1, 2], 'The domain must match.');
check(array_column($widget->filterSitesBySearch($sites, 'PHYSIK'), 'id') === [1, 3], 'Title and URL match case-insensitively.');
check(array_column($widget->filterSitesBySearch($sites, 'kolloquium.example'), 'id') === [3], 'A partial host must match.');
check($widget->filterSitesBySearch($sites, 'nichts') === [], 'No match gives an empty list.');
check(count($widget->filterSitesBySearch($sites, '')) === 3, 'An empty term keeps all websites and drops invalid rows.');

// 3. Table with search: own parameter, other arguments kept, page dropped.
$_GET = [
    'page' => 'rrze-multisite-manager-theme-details',
    'theme' => 'fau-elemental',
    'rrze_msm_theme-details-sites_sort' => 'name',
    'rrze_msm_theme-details-sites_page' => '3',
    'rrze_msm_theme-details-sites_search' => 'chemie',
];
$html = $widget->renderSiteOverviewTable($sites, ['table_id' => 'theme-details-sites', 'search' => true]);
check(array_column($widget->paginatedSites, 'id') === [2], 'The table must filter before pagination.');
check(str_contains($html, 'name="rrze_msm_theme-details-sites_search" value="chemie"'), 'The field must show the current term.');
check(str_contains($html, 'name="theme" value="fau-elemental"'), 'The theme must be sent along.');
check(str_contains($html, 'name="rrze_msm_theme-details-sites_sort" value="name"'), 'The sort order must be kept.');
check(!str_contains($html, 'name="rrze_msm_theme-details-sites_page"'), 'A new search must start on page 1.');
check(str_contains($html, '<label for="rrze-msm-site-search-theme-details-sites">'), 'The field needs a visible label.');
check(str_contains($html, 'action="https://example.org/wp-admin/admin.php#rrze-msm-site-table-theme-details-sites"'), 'The form must return to the table.');
check(str_contains($html, 'Reset search'), 'An active search offers a reset link.');
check(str_contains($html, '?page=rrze-multisite-manager-theme-details&amp;theme=fau-elemental&amp;rrze_msm_theme-details-sites_sort=name#'), 'The reset link drops term and page number.');

$_GET['rrze_msm_theme-details-sites_search'] = '<b>xyz</b>';
$html = $widget->renderSiteOverviewTable($sites, ['table_id' => 'theme-details-sites', 'search' => true]);
check($widget->paginatedSites === [], 'A term without match must leave no rows.');
check(str_contains($html, 'No websites match “xyz”.'), 'No match must be stated with the sanitized term.');
check(str_contains($html, 'id="rrze-msm-site-table-theme-details-sites"'), 'The empty result keeps the anchor of the table.');
check(!str_contains($html, '<b>'), 'The term must not be output as HTML.');

// 4. Without the option, the parameter is ignored.
$_GET = ['rrze_msm_plugin-details-sites_search' => 'chemie'];
$html = $widget->renderSiteOverviewTable($sites, ['table_id' => 'plugin-details-sites']);
check($widget->paginatedSites === $sites, 'Without search option the rows stay unchanged.');
check(!str_contains($html, 'type="search"'), 'Without search option there is no search field.');

// 5. Explicit form of the website overview page.
$html = $widget->renderSiteSearchControl('rrze-msm-site-overview-search', 'site_overview_search', 'abc', ['page' => 'x', 'tab' => 'all']);
check(str_contains($html, 'name="tab" value="all"') && str_contains($html, 'minlength="3"'), 'The overview form keeps its hidden arguments and minimum length.');
check(!str_contains($html, 'Reset search'), 'Without reset URL there is no reset link.');

echo 'PASS site-overview-search' . PHP_EOL;
