<?php
/**
 * Regression for the retention of dashboard metric statistics.
 * - Old statistic rows are deleted in bounded steps, newer ones remain.
 * - Current rows of websites that no longer exist are removed.
 * - The retention setting yields the right cutoff; "Unlimited" deletes nothing.
 * - A failed snapshot write names the website and the database error and
 *   requests a schema repair if a column is missing.
 * - Snapshots are saved without the new column if the table lacks it.
 * Run: php tests/Standalone/dashboard-metrics-retention.php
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
define('DAY_IN_SECONDS', 86400);

spl_autoload_register('rrzeMsmDashboardRetentionAutoload');

function rrzeMsmDashboardRetentionAutoload(string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';

    if (str_starts_with($class, $prefix)) {
        $path = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($path)) {
            require_once $path;
        }
    }
}

$GLOBALS['test_existing_sites'] = [1, 2];

function get_current_network_id() {
    return 1;
}

function esc_html__($text, $domain = '') {
    return $text;
}

function __($text, $domain = '') {
    return $text;
}

function get_sites($args = []) {
    return array_values(array_intersect((array)($args['site__in'] ?? []), $GLOBALS['test_existing_sites']));
}

/**
 * In-memory table that understands exactly the statements of
 * DashboardMetricsHistoryStore used here.
 */
class TestRetentionWpdb {
    public string $base_prefix = 'wp_';
    public string $last_error = '';
    public array $rows = [];
    public array $deleteCalls = [];

    public function prepare($query, ...$args) {
        return ['query' => $query, 'args' => $args];
    }

    public function query($prepared) {
        $query = (string)$prepared['query'];
        $args = $prepared['args'];

        if (str_contains($query, "snapshot_status = 'statistic' AND recorded_at < %d LIMIT %d")) {
            $this->deleteCalls[] = $args;

            return $this->deleteWhere('statistic', (int)$args[1], (int)$args[2]);
        }

        if (str_contains($query, "snapshot_status = 'current' AND blog_id IN (")) {
            $ids = array_map('intval', array_slice($args, 1));
            $deleted = 0;

            foreach ($this->rows as $index => $row) {
                if ($row['snapshot_status'] === 'current' && in_array($row['blog_id'], $ids, true)) {
                    unset($this->rows[$index]);
                    $deleted++;
                }
            }

            return $deleted;
        }

        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output, not HTML.
        throw new RuntimeException('Unexpected query: ' . $query);
    }

    public function get_col($prepared) {
        $ids = [];

        foreach ($this->rows as $row) {
            if ($row['snapshot_status'] === 'current' && $row['blog_id'] > 0) {
                $ids[$row['blog_id']] = $row['blog_id'];
            }
        }

        return array_values($ids);
    }

    protected function deleteWhere(string $status, int $before, int $limit): int {
        $deleted = 0;

        foreach ($this->rows as $index => $row) {
            if ($deleted >= $limit) {
                break;
            }

            if ($row['snapshot_status'] === $status && $row['recorded_at'] < $before) {
                unset($this->rows[$index]);
                $deleted++;
            }
        }

        return $deleted;
    }
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . "\n");
        exit(1);
    }
}

$now = 1796083200; // 2026-12-01 00:00 UTC
$GLOBALS['wpdb'] = new TestRetentionWpdb();

// 25 old and 3 recent statistic rows, current rows for sites 1, 2 and the deleted site 3.
for ($i = 0; $i < 25; $i++) {
    $GLOBALS['wpdb']->rows[] = ['blog_id' => 1, 'snapshot_status' => 'statistic', 'recorded_at' => $now - (800 + $i) * DAY_IN_SECONDS];
}
for ($i = 0; $i < 3; $i++) {
    $GLOBALS['wpdb']->rows[] = ['blog_id' => 1, 'snapshot_status' => 'statistic', 'recorded_at' => $now - (10 + $i) * DAY_IN_SECONDS];
}
foreach ([0, 1, 2, 3] as $blogId) {
    $GLOBALS['wpdb']->rows[] = ['blog_id' => $blogId, 'snapshot_status' => 'current', 'recorded_at' => $now];
}

$store = new RRZE\MultisiteManager\Metrics\DashboardMetricsHistoryStore(
    (new ReflectionClass(RRZE\MultisiteManager\Analysis\AnalysisStore::class))->newInstanceWithoutConstructor()
);

// 1. Bounded pruning
$cutoff = $now - 730 * DAY_IN_SECONDS;
$pruned = $store->pruneStatisticsOlderThan($cutoff, 10, 2);
check($pruned === 20, 'Pruning must stop after maxBatches steps, got ' . $pruned);
$pruned = $store->pruneStatisticsOlderThan($cutoff, 10, 2);
check($pruned === 5, 'The next run must continue with the remaining old rows, got ' . $pruned);
check(count($GLOBALS['wpdb']->deleteCalls) === 3, 'A short batch must end the loop.');
$statistics = array_filter($GLOBALS['wpdb']->rows, 'rrzeMsmIsStatisticRow');
check(count($statistics) === 3, 'Recent statistic rows must remain.');
check($store->pruneStatisticsOlderThan(0) === 0, 'A cutoff of 0 must delete nothing.');

function rrzeMsmIsStatisticRow(array $row): bool {
    return $row['snapshot_status'] === 'statistic';
}

function rrzeMsmCurrentBlogId(array $row): int {
    return $row['snapshot_status'] === 'current' ? $row['blog_id'] : -1;
}

// 2. Current rows of deleted websites
check($store->removeCurrentSnapshotsOfDeletedSites() === 1, 'The current row of the deleted website must be removed.');
$currentIds = array_values(array_filter(array_map('rrzeMsmCurrentBlogId', $GLOBALS['wpdb']->rows), 'rrzeMsmIsNotMinusOne'));
sort($currentIds);
check($currentIds === [0, 1, 2], 'Network row and existing websites must remain, got ' . implode(',', $currentIds));
check($store->removeCurrentSnapshotsOfDeletedSites() === 0, 'A second run must not delete anything.');

function rrzeMsmIsNotMinusOne(int $value): bool {
    return $value !== -1;
}

// 3. Cutoff from the retention setting
class RetentionMetrics extends RRZE\MultisiteManager\Metrics\MetricsImplementationService {
    public int $months = 24;

    protected function getDashboardHistoryRetentionMonths(): int {
        return $this->months;
    }
}

$metrics = (new ReflectionClass(RetentionMetrics::class))->newInstanceWithoutConstructor();
$cutoffMethod = new ReflectionMethod($metrics, 'getDashboardHistoryRetentionCutoff');
check($cutoffMethod->invoke($metrics, $now) === 1733011200, '24 months before 2026-12-01 must be 2024-12-01.');
$metrics->months = 0;
check($cutoffMethod->invoke($metrics, $now) === 0, '"Unlimited" must not produce a cutoff.');

// 3b. Network row: uploads of all websites as WordPress counts them (1.4.27-1)
$sumMethod = new ReflectionMethod($metrics, 'sumDashboardSpaceUsedBytes');
check($sumMethod->invoke($metrics, [['blog_id' => 0, 'space_used_bytes' => null], ['blog_id' => 1, 'space_used_bytes' => 300], ['blog_id' => 2, 'space_used_bytes' => null], ['blog_id' => 3, 'space_used_bytes' => 700]]) === 1000, 'The network row must sum the uploads of the websites that have a value.');
check($sumMethod->invoke($metrics, [['blog_id' => 0, 'space_used_bytes' => 5], ['blog_id' => 1, 'space_used_bytes' => null]]) === null, 'Without any website value the network uploads stay unknown; the network row itself is not counted.');

// 4. Helpful error message for failed snapshot writes
class RepairTrackingStore extends RRZE\MultisiteManager\Analysis\AnalysisStore {
    public int $repairRequests = 0;

    public function requestSchemaRepair(): void {
        $this->repairRequests++;
    }
}

$trackingStore = (new ReflectionClass(RepairTrackingStore::class))->newInstanceWithoutConstructor();
$errorStore = new RRZE\MultisiteManager\Metrics\DashboardMetricsHistoryStore($trackingStore);
$describe = new ReflectionMethod($errorStore, 'describeSaveError');
$message = $describe->invoke($errorStore, "Unknown column 'space_used_bytes' in 'field list'", 42);
check(str_contains($message, 'website ID 42') && str_contains($message, "Unknown column 'space_used_bytes'"), 'The message must name the website and the database error: ' . $message);
check(str_contains($message, 'repaired automatically') && $trackingStore->repairRequests === 1, 'A missing column must request a schema repair.');
$message = $describe->invoke($errorStore, 'Deadlock found when trying to get lock', 7);
check(str_contains($message, 'Deadlock') && !str_contains($message, 'repaired automatically') && $trackingStore->repairRequests === 1, 'Other errors must not request a schema repair.');
$message = $describe->invoke($errorStore, '', 0);
check(str_contains($message, 'The database returned no error text.'), 'An empty database error must be stated as such.');

// 5. Saving without the optional column (schema not yet upgraded)
class TestInsertWpdb {
    public string $base_prefix = 'wp_';
    public string $last_error = '';
    public bool $hasSpaceColumn = false;
    public array $queries = [];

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
        return $this->hasSpaceColumn ? 'space_used_bytes' : null;
    }

    public function query($prepared) {
        $this->queries[] = $prepared;

        return 1;
    }
}

function sanitize_key($key) {
    return strtolower(preg_replace('/[^a-z0-9_\-]/i', '', (string)$key));
}

$snapshot = ['blog_id' => 5, 'site_status' => 'active', 'media_bytes' => 100, 'space_used_bytes' => 200, 'database_bytes' => null];
$GLOBALS['wpdb'] = new TestInsertWpdb();
$oldSchemaStore = new RRZE\MultisiteManager\Metrics\DashboardMetricsHistoryStore((new ReflectionClass(RRZE\MultisiteManager\Analysis\AnalysisStore::class))->newInstanceWithoutConstructor());
$oldSchemaStore->saveCurrentSnapshots([$snapshot], $now);
$sql = (string)$GLOBALS['wpdb']->queries[0]['query'];
check(!str_contains($sql, 'space_used_bytes'), 'Without the column, the INSERT must not mention space_used_bytes.');
check(str_contains($sql, 'database_bytes') && str_contains($sql, 'NULL'), 'NULL values must be written as NULL.');

$GLOBALS['wpdb'] = new TestInsertWpdb();
$GLOBALS['wpdb']->hasSpaceColumn = true;
$newSchemaStore = new RRZE\MultisiteManager\Metrics\DashboardMetricsHistoryStore((new ReflectionClass(RRZE\MultisiteManager\Analysis\AnalysisStore::class))->newInstanceWithoutConstructor());
$newSchemaStore->saveCurrentSnapshots([$snapshot], $now);
$query = $GLOBALS['wpdb']->queries[0];
check(str_contains((string)$query['query'], 'space_used_bytes = VALUES(space_used_bytes)') && in_array(200, $query['args'], true), 'With the column, space_used_bytes must be written.');
check(!str_contains((string)$query['query'], 'blog_id = VALUES(blog_id)'), 'Key columns must not be updated.');

echo "PASS: bounded deletion of old statistics, removal of current rows of deleted websites, retention cutoff, helpful snapshot write errors, saving without the optional column.\n";
