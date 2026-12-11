<?php
/**
 * Regression for the history widgets of the dashboard.
 * - DashboardMetricsHistoryStore writes the new network columns (schema 12)
 *   only if they exist and reads the network statistic rows oldest first,
 *   with missing optional columns as null.
 * - Presentation\LineChart: round axis steps for counts and bytes, gaps for
 *   missing values, markers only up to the limit, escaping, legend with the
 *   latest value, table newest first.
 * - WebsiteStatusHistoryWidget / StorageHistoryWidget: lines per status and
 *   for database and file system, empty states, storage volume summary.
 * Run: php tests/Standalone/history-charts.php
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
define('ARRAY_A', 'ARRAY_A');
define('DAY_IN_SECONDS', 86400);

spl_autoload_register('rrzeMsmHistoryChartsAutoload');

function rrzeMsmHistoryChartsAutoload(string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';

    if (str_starts_with($class, $prefix)) {
        $path = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($path)) {
            require_once $path;
        }
    }
}

function __($text, $domain = '') {
    return $text;
}

function _x($text, $context, $domain = '') {
    return $text;
}

function _n($single, $plural, $number, $domain = '') {
    return (int)$number === 1 ? $single : $plural;
}

function esc_html($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

function esc_attr($text) {
    return htmlspecialchars((string)$text, ENT_QUOTES, 'UTF-8');
}

function esc_attr__($text, $domain = '') {
    return esc_attr($text);
}

function wp_json_encode($data) {
    return json_encode($data);
}

function esc_html__($text, $domain = '') {
    return esc_html($text);
}

function number_format_i18n($number, $decimals = 0) {
    return number_format((float)$number, $decimals);
}

function size_format($bytes, $decimals = 0) {
    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $power = 0;
    $bytes = (float)$bytes;

    while ($bytes >= 1024 && $power < 4) {
        $bytes /= 1024;
        $power++;
    }

    return number_format($bytes, (int)$decimals) . ' ' . $units[$power];
}

function get_option($name, $default = false) {
    return $name === 'date_format' ? 'Y-m-d' : $default;
}

function wp_date($format, $timestamp = null) {
    return gmdate((string)$format, $timestamp === null ? 1796860800 : (int)$timestamp);
}

function get_current_network_id() {
    return 1;
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . PHP_EOL);
        exit(1);
    }
}

$day = 86400;
$start = 1767225600; // 2026-01-01

// 1. Store: write and read the network columns.
class HistoryChartsWpdb {
    public string $base_prefix = 'wp_';
    public string $last_error = '';
    public array $columns = [];
    public ?array $row = null;
    public ?int $maxRecordedAt = null;
    public array $queries = [];
    public array $rows = [];

    public function prepare($query, ...$args) {
        if (substr_count((string)$query, '%d') + substr_count((string)$query, '%s') !== count($args)) {
            throw new RuntimeException('Placeholder count does not match the arguments.');
        }

        return ['query' => $query, 'args' => $args];
    }

    public function esc_like($text) {
        return $text;
    }

    public function get_var($prepared) {
        if (str_contains((string)$prepared['query'], 'MAX(recorded_at)')) {
            return $this->maxRecordedAt;
        }

        return in_array($prepared['args'][0] ?? '', $this->columns, true) ? $prepared['args'][0] : null;
    }

    public function query($prepared) {
        $this->queries[] = $prepared;

        return 1;
    }

    public function get_row($prepared, $output = null) {
        $this->queries[] = $prepared;

        return $this->row;
    }

    public function get_results($prepared, $output = null) {
        $this->queries[] = $prepared;

        return $this->rows;
    }
}

function rrzeMsmHistoryStore(): RRZE\MultisiteManager\Metrics\DashboardMetricsHistoryStore {
    return new RRZE\MultisiteManager\Metrics\DashboardMetricsHistoryStore((new ReflectionClass(RRZE\MultisiteManager\Analysis\AnalysisStore::class))->newInstanceWithoutConstructor());
}

function sanitize_key($key) {
    return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string)$key));
}

$networkSnapshot = ['blog_id' => 0, 'database_bytes' => 5000, 'filesystem_bytes' => 9000, 'volume_total_bytes' => 100000, 'volume_free_bytes' => 40000, 'plugin_count' => 30, 'theme_count' => 7];
$GLOBALS['wpdb'] = new HistoryChartsWpdb();
rrzeMsmHistoryStore()->saveCurrentSnapshots([$networkSnapshot], $start);
$sql = (string)$GLOBALS['wpdb']->queries[0]['query'];
check(!str_contains($sql, 'filesystem_bytes') && !str_contains($sql, 'volume_total_bytes'), 'Before schema 12 the new columns must not be written.');

$GLOBALS['wpdb'] = new HistoryChartsWpdb();
$GLOBALS['wpdb']->columns = ['space_used_bytes', 'filesystem_bytes', 'volume_total_bytes', 'volume_free_bytes'];
rrzeMsmHistoryStore()->saveCurrentSnapshots([$networkSnapshot], $start);
$query = $GLOBALS['wpdb']->queries[0];
check(str_contains((string)$query['query'], 'filesystem_bytes = VALUES(filesystem_bytes)') && in_array(9000, $query['args'], true) && in_array(40000, $query['args'], true), 'With schema 12 the network values must be written.');
check(in_array(30, $query['args'], true) && in_array(7, $query['args'], true), 'Plugin and theme counts of the network row must be written.');

$GLOBALS['wpdb'] = new HistoryChartsWpdb();
$GLOBALS['wpdb']->rows = [
    ['recorded_at' => (string)($start + $day), 'websites_active' => '11', 'database_bytes' => null],
    ['recorded_at' => (string)$start, 'websites_active' => '10', 'database_bytes' => '500'],
];
$rows = rrzeMsmHistoryStore()->getNetworkStatistics(104);
$select = (string)$GLOBALS['wpdb']->queries[0]['query'];
check(str_contains($select, "blog_id = 0 AND snapshot_status = 'statistic'") && str_contains($select, 'ORDER BY recorded_at DESC LIMIT %d') && $GLOBALS['wpdb']->queries[0]['args'] === [1, 104], 'Only network statistic rows, limited, newest first in SQL.');
check(!str_contains($select, 'filesystem_bytes') && !str_contains($select, ',FROM'), 'Missing optional columns must not be selected: ' . $select);
check(array_column($rows, 'recorded_at') === [$start, $start + $day] && $rows[0]['database_bytes'] === 500 && $rows[1]['database_bytes'] === null && array_key_exists('filesystem_bytes', $rows[0]) && $rows[0]['filesystem_bytes'] === null, 'Rows oldest first, integers, missing columns as null.');

$GLOBALS['wpdb'] = new HistoryChartsWpdb();
$GLOBALS['wpdb']->row = ['recorded_at' => (string)($start + 2 * $day), 'websites_active' => '12', 'database_bytes' => '600'];
$current = rrzeMsmHistoryStore()->getCurrentNetworkSnapshot();
$select = (string)$GLOBALS['wpdb']->queries[0]['query'];
check(str_contains($select, "blog_id = 0 AND entry_key = 'current' AND snapshot_status = 'current'") && $current['recorded_at'] === $start + 2 * $day && $current['database_bytes'] === 600 && array_key_exists('filesystem_bytes', $current) && $current['filesystem_bytes'] === null, 'Current network snapshot with the chart columns, integers, missing columns as null.');
$GLOBALS['wpdb']->row = null;
check(rrzeMsmHistoryStore()->getCurrentNetworkSnapshot() === null, 'Without a current snapshot null is returned.');

// Compaction: the dashboard run may drift a few hours against the cycle.
foreach ([[$day - 2 * 3600, 1, 'two hours early'], [$day - 7 * 3600, 0, 'seven hours early'], [$day + 60, 1, 'on time']] as [$offset, $expected, $label]) {
    $GLOBALS['wpdb'] = new HistoryChartsWpdb();
    $GLOBALS['wpdb']->maxRecordedAt = $start;
    $GLOBALS['wpdb']->rows = [['blog_id' => 0, 'recorded_at' => $start + $offset]];
    check(rrzeMsmHistoryStore()->compact($day) === $expected, 'Daily cycle, dashboard run ' . $label . ': ' . $expected . ' new statistic row(s).');
}

// 2. Line chart
$chart = new RRZE\MultisiteManager\Presentation\LineChart();
$scale = $chart->getScale([['key' => 'a']], [['timestamp' => 1, 'values' => ['a' => 37]]], 'count', 4);
check($scale['step'] === 10.0 && $scale['max'] === 40.0, 'Count axis 0..40 in steps of 10: ' . json_encode($scale));
$scale = $chart->getScale([['key' => 'a']], [['timestamp' => 1, 'values' => ['a' => 3]]], 'count', 4);
check($scale['step'] === 1.0 && $scale['max'] === 4.0, 'Small counts use whole steps: ' . json_encode($scale));
$scale = $chart->getScale([['key' => 'a']], [['timestamp' => 1, 'values' => ['a' => 7 * 1073741824]]], 'bytes', 4);
check($scale['step'] === 2.0 * 1073741824 && $scale['max'] === 8.0 * 1073741824, 'Byte axis in binary units (0..8 GB): ' . json_encode($scale));
$scale = $chart->getScale([['key' => 'a']], [['timestamp' => 1, 'values' => ['a' => null]]], 'count', 4);
check($scale['max'] === 4.0, 'Without values the axis still has a range.');

$series = [
    ['key' => 'a', 'label' => 'Line <A>', 'color' => ['light' => '#4394e5', 'dark' => '#4394e5']],
    ['key' => 'b', 'label' => 'Line B', 'color' => ['light' => 'red;evil', 'dark' => '#c9bdf2']],
];
$points = [
    ['timestamp' => $start, 'values' => ['a' => 10, 'b' => 1]],
    ['timestamp' => $start + $day, 'values' => ['a' => 12, 'b' => null]],
    ['timestamp' => $start + 2 * $day, 'values' => ['a' => null, 'b' => 3]],
    ['timestamp' => $start + 9 * $day, 'values' => ['a' => 15, 'b' => 4]],
];
$html = $chart->render($series, $points, ['title' => 'Test chart', 'value_format' => 'count']);
check(str_contains($html, 'Line &lt;A&gt;') && !str_contains($html, 'Line <A>'), 'Labels must be escaped.');
check(!str_contains($html, 'evil') && str_contains($html, '--rrze-msm-series:currentColor;--rrze-msm-series-dark:#c9bdf2'), 'Invalid colours must not reach the markup; dark colour is passed on.');
check(preg_match('/<div class="rrze-msm-trend-chart-actions" hidden><div class="rrze-msm-toggle-group"/', $html) === 1 && str_contains($html, 'data-rrze-msm-trend-view="table"') && str_contains($html, 'data-rrze-msm-trend-export') && str_contains($html, 'aria-live="polite"'), 'Toggle and CSV button exist and stay hidden until the script runs.');
check(preg_match('/<div class="rrze-msm-trend-chart-plot" data-rrze-msm-trend-chart="[^"]*" hidden><\/div>/', $html) === 1, 'The plot container is hidden without JavaScript.');
check(str_contains($html, '<div class="rrze-msm-trend-chart-table">') && !preg_match('/rrze-msm-trend-chart-table"[^>]*hidden/', $html), 'Without JavaScript the table is visible.');
check(strpos($html, '<th scope="row">2026-01-10</th>') < strpos($html, '<th scope="row">2026-01-01</th>') && str_contains($html, '<td class="rrze-msm-col-numeric">–</td>'), 'The table lists the newest value first and marks missing values.');

preg_match('/data-rrze-msm-trend-chart="([^"]*)"/', $html, $match);
$json = json_decode(html_entity_decode($match[1], ENT_QUOTES, 'UTF-8'), true);
check(is_array($json) && (float)$json['max'] === 15.0 && count($json['ticks']) === 4 && $json['ticks'][3]['label'] === '15', 'Scale with three grid lines (0, 5, 10, 15): ' . json_encode($json['ticks'] ?? null));
check($json['series'][0]['label'] === 'Line <A>' && $json['series'][1]['color'] === 'currentColor' && $json['series'][1]['dark'] === '#c9bdf2', 'Series data for the script (raw text, inserted via textContent).');
check($json['points'][1]['values']['b'] === null && $json['points'][1]['labels']['b'] === '–' && $json['points'][3]['labels']['a'] === '15' && $json['points'][3]['date'] === '2026-01-10' && $json['points'][0]['time'] === $start, 'Points carry raw values, formatted labels and dates; gaps stay null.');
check($json['end_labels'] === true && $json['layout']['plot_height'] === 200 && str_contains($json['i18n']['chart'], 'Test chart'), 'End labels up to four lines, layout from Config, texts.');
check($chart->render([], $points) === '' && $chart->render($series, []) === '', 'Nothing to draw gives an empty string.');
check($json['csv']['filename'] === 'trend-chart-2026-12-10.csv' && $json['csv']['headers'] === ['Date', 'Line <A>', 'Line B'] && $json['points'][3]['iso'] === '2026-01-10' && $json['points'][3]['axis'] === '01/10/2026', 'CSV: default file name with date, column heads, ISO dates.');
$csv = $chart->getCsvSettings([['key' => 'db', 'label' => 'Database']], 'bytes', 'storage_history');
check($csv['filename'] === 'storage-history-2026-12-10.csv' && $csv['headers'] === ['Date', 'Database (bytes)'], 'CSV: file name from the widget id, unit in the column head: ' . json_encode($csv));

$five = [];
for ($i = 0; $i < 5; $i++) {
    $five[] = ['key' => 'k' . $i, 'label' => 'L' . $i, 'color' => ['light' => '#4394e5', 'dark' => '#4394e5']];
}
check($chart->getChartData($five, $points, 'count', 'T')['end_labels'] === false, 'More than four lines: no end labels.');

// 3. Widgets
$statusWidget = (new ReflectionClass(RRZE\MultisiteManager\Widgets\WebsiteStatusHistoryWidget::class))->newInstanceWithoutConstructor();
$storageWidget = (new ReflectionClass(RRZE\MultisiteManager\Widgets\StorageHistoryWidget::class))->newInstanceWithoutConstructor();
$templateData = new ReflectionMethod(RRZE\MultisiteManager\Widgets\HistoryChartWidget::class, 'getTemplateData');
$rows = [
    ['recorded_at' => $start, 'websites_active' => 10, 'websites_archived' => 1, 'websites_blocked' => 0, 'websites_deleted' => 2, 'database_bytes' => null, 'filesystem_bytes' => null, 'volume_total_bytes' => null, 'volume_free_bytes' => null],
    ['recorded_at' => $start + 7 * $day, 'websites_active' => 11, 'websites_archived' => 1, 'websites_blocked' => 1, 'websites_deleted' => 2, 'database_bytes' => 400 * 1048576, 'filesystem_bytes' => 3 * 1073741824, 'volume_total_bytes' => 40 * 1073741824, 'volume_free_bytes' => 25 * 1073741824],
    ['recorded_at' => $start + 14 * $day, 'websites_active' => 12, 'websites_archived' => 2, 'websites_blocked' => 1, 'websites_deleted' => 1, 'database_bytes' => 410 * 1048576, 'filesystem_bytes' => 3 * 1073741824 + 5 * 1048576, 'volume_total_bytes' => 40 * 1073741824, 'volume_free_bytes' => 24 * 1073741824],
];

$data = $templateData->invoke($statusWidget, ['metrics_history' => ['points' => $rows, 'frequency' => 'weekly', 'available' => true]]);
check(substr_count($data['chart_html'], 'rrze-msm-trend-chart-key') === 4 && str_contains($data['chart_html'], 'Marked for deletion') && str_contains($data['chart_html'], '--rrze-msm-series:#9e4a06'), 'Four status lines with their colours.');
check($data['summary_label'] === '3 values from 2026-01-01 to 2026-01-15' && $data['empty_message'] === '', 'Status summary names the period.');

$data = $templateData->invoke($storageWidget, ['metrics_history' => ['points' => $rows, 'frequency' => 'weekly', 'available' => true]]);
check(substr_count($data['chart_html'], 'rrze-msm-trend-chart-key') === 2 && str_contains($data['chart_html'], 'File system') && str_contains($data['chart_html'], '<td class="rrze-msm-col-numeric">410 MB</td>'), 'Two storage lines; values in the table.');
check(str_starts_with($data['summary_label'], '2 values from 2026-01-08 to 2026-01-15') && str_contains($data['summary_label'], 'Storage volume: 40.0 GB, of which 24.0 GB free'), 'Rows before the storage values are left out; the volume is named: ' . $data['summary_label']);

$data = $templateData->invoke($storageWidget, ['metrics_history' => ['points' => [$rows[0], $rows[1]], 'frequency' => 'daily', 'available' => true]]);
check($data['chart_html'] !== '' && $data['empty_message'] === '' && str_starts_with($data['summary_label'], '1 value from 2026-01-08 to 2026-01-08'), 'One storage value is already drawn: ' . $data['summary_label']);

// Current snapshot: added as the newest value, marked in the summary.
$current = $rows[2];
$current['recorded_at'] = $start + 15 * $day;
$data = $templateData->invoke($storageWidget, ['metrics_history' => ['points' => [$rows[0], $rows[1]], 'current' => $current, 'frequency' => 'daily', 'available' => true]]);
check(str_starts_with($data['summary_label'], 'The last value is the current state. 2 values from 2026-01-08 to 2026-01-16') && str_contains($data['summary_label'], '24.0 GB free'), 'Current snapshot is appended as the newest value: ' . $data['summary_label']);
$data = $templateData->invoke($statusWidget, ['metrics_history' => ['points' => [], 'current' => $current, 'frequency' => 'daily', 'available' => true]]);
check($data['chart_html'] !== '' && $data['summary_label'] === 'Current state from 2026-01-16. A history builds up with each statistics cycle (currently: Daily).', 'Without statistic rows the current state alone is drawn: ' . $data['summary_label']);
$data = $templateData->invoke($storageWidget, ['metrics_history' => ['points' => [], 'current' => $current, 'frequency' => 'daily', 'available' => true]]);
check(str_contains($data['summary_label'], '(currently: Daily). Storage volume'), 'No double full stop before the volume: ' . $data['summary_label']);
$same = $rows[1];
$data = $templateData->invoke($statusWidget, ['metrics_history' => ['points' => [$rows[0], $rows[1]], 'current' => $same, 'frequency' => 'weekly', 'available' => true]]);
check($data['summary_label'] === '2 values from 2026-01-01 to 2026-01-08', 'A current snapshot with the time of the last statistic row is not added twice: ' . $data['summary_label']);
$data = $templateData->invoke($statusWidget, ['metrics_history' => ['points' => [], 'frequency' => 'disabled', 'available' => true]]);
check(str_contains($data['empty_message'], 'disabled in the settings'), 'A disabled history is named.');
$data = $templateData->invoke($statusWidget, ['metrics_history' => ['points' => [], 'frequency' => 'weekly', 'available' => false]]);
check(str_contains($data['empty_message'], 'cannot be read'), 'An unreadable table is named.');
$data = $templateData->invoke($statusWidget, ['metrics_history' => []]);
check($data['chart_html'] === '' && str_contains($data['empty_message'], 'No values yet') && str_contains($data['empty_message'], 'currently: Weekly'), 'Missing history data (empty dashboard payload) gives the empty state: ' . $data['empty_message']);

echo "PASS: history charts: network columns written and read, axis scale, gaps, markers, escaping, legend, table, status and storage widgets, empty states.\n";

// 4. Plain titles; the view management shows the content type separately.
check($statusWidget->getTitle() === 'Website development' && $storageWidget->getTitle() === 'Storage development' && $statusWidget->getContentType() === 'chart', 'Chart titles: ' . $statusWidget->getTitle() . ' / ' . $storageWidget->getTitle());
echo "PASS: trend chart titles.\n";

// 5. Axis labels without needless decimals.
$chart = new RRZE\MultisiteManager\Presentation\LineChart();
check($chart->formatTick(10 * 1073741824, 'bytes') === '10 GB' && $chart->formatTick(512 * 1048576, 'bytes') === '512 MB' && $chart->formatTick(0, 'bytes') === '0 B' && $chart->formatTick(1536 * 1048576, 'bytes') === '1.5 GB' && $chart->formatTick(1500, 'count') === '1,500', 'Axis labels: whole units without decimals.');
echo "PASS: axis labels.\n";
