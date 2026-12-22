<?php

namespace RRZE\MultisiteManager\Metrics;

use RRZE\MultisiteManager\Analysis\AnalysisStore;
use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * Stores compact dashboard snapshots independently from the dashboard cache.
 *
 * A current row is updated for every completed dashboard run. Statistic rows
 * are immutable copies created by the scheduled compaction process.
 */
class DashboardMetricsHistoryStore {
    // Columns added by later schema versions (10: space_used_bytes,
    // 12: file system and storage volume of the network row). They are
    // written, copied and read only if the table already has them, so a run
    // started before the schema upgrade keeps working.
    protected const OPTIONAL_COLUMNS = ['space_used_bytes', 'filesystem_bytes', 'volume_total_bytes', 'volume_free_bytes'];

    protected AnalysisStore $store;

    public function __construct(?AnalysisStore $store = null) {
        $this->store = $store ?? new AnalysisStore();
    }

    /** @param array<int, array<string, int|string|null>> $snapshots */
    public function saveCurrentSnapshots(array $snapshots, int $recordedAt): void {
        global $wpdb;

        $table = $this->store->table('dashboard_metrics');
        $networkId = get_current_network_id();

        foreach ($snapshots as $snapshot) {
            $blogId = max(0, (int)($snapshot['blog_id'] ?? 0));
            $data = [
                'network_id' => $networkId,
                'blog_id' => $blogId,
                'entry_key' => 'current',
                'snapshot_status' => 'current',
                'recorded_at' => max(1, $recordedAt),
                'site_status' => substr(sanitize_key((string)($snapshot['site_status'] ?? '')), 0, 24),
                'websites_total' => max(0, (int)($snapshot['websites_total'] ?? 0)),
                'websites_active' => max(0, (int)($snapshot['websites_active'] ?? 0)),
                'websites_archived' => max(0, (int)($snapshot['websites_archived'] ?? 0)),
                'websites_blocked' => max(0, (int)($snapshot['websites_blocked'] ?? 0)),
                'websites_deleted' => max(0, (int)($snapshot['websites_deleted'] ?? 0)),
                'media_bytes' => $this->nullableInt($snapshot['media_bytes'] ?? null),
                'space_used_bytes' => $this->nullableInt($snapshot['space_used_bytes'] ?? null),
                'database_bytes' => $this->nullableInt($snapshot['database_bytes'] ?? null),
                'filesystem_bytes' => $this->nullableInt($snapshot['filesystem_bytes'] ?? null),
                'volume_total_bytes' => $this->nullableInt($snapshot['volume_total_bytes'] ?? null),
                'volume_free_bytes' => $this->nullableInt($snapshot['volume_free_bytes'] ?? null),
                'plugin_count' => max(0, (int)($snapshot['plugin_count'] ?? 0)),
                'theme_count' => max(0, (int)($snapshot['theme_count'] ?? 0)),
                'user_count' => max(0, (int)($snapshot['user_count'] ?? 0)),
                'page_count' => max(0, (int)($snapshot['page_count'] ?? 0)),
                'post_count' => max(0, (int)($snapshot['post_count'] ?? 0)),
                'media_count' => max(0, (int)($snapshot['media_count'] ?? 0)),
                'custom_post_type_count' => max(0, (int)($snapshot['custom_post_type_count'] ?? 0)),
            ];
            // Columns added by later schema versions are only written if the
            // table already has them. A run started before the schema upgrade
            // can therefore still save its snapshots instead of failing.
            foreach (self::OPTIONAL_COLUMNS as $optionalColumn) {
                if (!$this->hasColumn($optionalColumn)) {
                    unset($data[$optionalColumn]);
                }
            }

            $placeholders = [];
            $updates = [];
            $values = [];
            $column = '';
            $value = null;

            foreach ($data as $column => $value) {
                if ($value === null) {
                    $placeholders[] = 'NULL';
                } else {
                    $placeholders[] = is_int($value) ? '%d' : '%s';
                    $values[] = $value;
                }

                if (!in_array($column, ['network_id', 'blog_id', 'entry_key'], true)) {
                    $updates[] = $column . ' = VALUES(' . $column . ')';
                }
            }

            // The fixed table name comes from AnalysisStore and the column
            // names from the fixed list above; current rows are intentionally
            // overwritten only after a complete dashboard run.
            $sql = "INSERT INTO $table (" . implode(',', array_keys($data)) . ')
                VALUES (' . implode(',', $placeholders) . ')
                ON DUPLICATE KEY UPDATE ' . implode(', ', $updates);

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned central metrics table; table name from the AnalysisStore::table() allowlist, values are prepared.
            $result = $wpdb->query($wpdb->prepare($sql, ...$values));
            if ($result === false || $wpdb->last_error) {
                throw new \RuntimeException(esc_html($this->describeSaveError((string)$wpdb->last_error, $blogId)));
            }
        }
    }

    /** Copies current snapshots that are old enough into immutable statistic rows. */
    public function compact(int $intervalSeconds): int {
        global $wpdb;

        $intervalSeconds = max(DAY_IN_SECONDS, $intervalSeconds);
        // The current row carries the time of the last dashboard run, which
        // drifts against the cycle (e.g. yesterday 14:05, today 13:50). Without
        // a tolerance such a run would be skipped and the history would miss
        // a whole cycle.
        $minimumDistance = $intervalSeconds - (int)floor($intervalSeconds * max(0.0, min(0.5, (float)Config::METRICS_HISTORY_COMPACTION_TOLERANCE_RATIO)));
        $table = $this->store->table('dashboard_metrics');
        $networkId = get_current_network_id();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central metrics table; table name from the AnalysisStore::table() allowlist, values are prepared.
        $currentRows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE network_id = %d AND snapshot_status = 'current' ORDER BY blog_id ASC",
            $networkId
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        if ($wpdb->last_error) {
            throw new \RuntimeException(esc_html__('Dashboard metric snapshots could not be read.', 'rrze-multisite-manager'));
        }

        $created = 0;
        // Columns of later schema versions; copied only if they already exist.
        $optionalColumns = $this->getExistingOptionalColumnList();
        foreach ((array)$currentRows as $row) {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central metrics table; table name from the AnalysisStore::table() allowlist, values are prepared.
            $lastStatisticAt = (int)$wpdb->get_var($wpdb->prepare(
                "SELECT MAX(recorded_at) FROM $table WHERE network_id = %d AND blog_id = %d AND snapshot_status = 'statistic'",
                $networkId,
                (int)$row['blog_id']
            ));
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            if ($lastStatisticAt > 0 && (int)$row['recorded_at'] < ($lastStatisticAt + $minimumDistance)) {
                continue;
            }

            $entryKey = 'statistic-' . (int)$row['recorded_at'] . '-' . (int)$row['blog_id'];
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central metrics table; table name from the AnalysisStore::table() allowlist, values are prepared.
            $insert = $wpdb->query($wpdb->prepare(
                "INSERT IGNORE INTO $table (network_id,blog_id,entry_key,snapshot_status,recorded_at,site_status,websites_total,websites_active,websites_archived,websites_blocked,websites_deleted,media_bytes,$optionalColumns database_bytes,plugin_count,theme_count,user_count,page_count,post_count,media_count,custom_post_type_count)
                SELECT network_id,blog_id,%s,'statistic',recorded_at,site_status,websites_total,websites_active,websites_archived,websites_blocked,websites_deleted,media_bytes,$optionalColumns database_bytes,plugin_count,theme_count,user_count,page_count,post_count,media_count,custom_post_type_count
                FROM $table WHERE network_id = %d AND blog_id = %d AND entry_key = 'current'",
                $entryKey,
                $networkId,
                (int)$row['blog_id']
            ));
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            if ($insert === false || $wpdb->last_error) {
                throw new \RuntimeException(esc_html__('Dashboard metric statistics could not be compacted.', 'rrze-multisite-manager'));
            }
            $created += (int)$insert;
        }

        return $created;
    }

    public function getLastStatisticTimestamp(): int {
        global $wpdb;

        $table = $this->store->table('dashboard_metrics');
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central metrics table; table name from the AnalysisStore::table() allowlist, values are prepared.
        $timestamp = $wpdb->get_var($wpdb->prepare(
            "SELECT MAX(recorded_at) FROM $table WHERE network_id = %d AND blog_id = 0 AND snapshot_status = 'statistic'",
            get_current_network_id()
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return is_numeric($timestamp) ? max(0, (int)$timestamp) : 0;
    }

    /** Returns the network-summary row plus all current website snapshots. */
    public function getCurrentSnapshotCount(): int {
        global $wpdb;

        $table = $this->store->table('dashboard_metrics');
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central metrics table; table name from the AnalysisStore::table() allowlist, values are prepared.
        $count = $wpdb->get_var($wpdb->prepare(
            "SELECT COUNT(*) FROM $table WHERE network_id = %d AND entry_key = 'current' AND snapshot_status = 'current'",
            get_current_network_id()
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        if ($wpdb->last_error) {
            throw new \RuntimeException(esc_html__('Dashboard metric snapshots could not be read.', 'rrze-multisite-manager'));
        }

        return is_numeric($count) ? max(0, (int)$count) : 0;
    }

    /**
     * Returns the current snapshot rows, keyed by site ID.  The rows are the
     * durable source for dashboard counters; the dashboard cache only keeps
     * presentation and runtime details that are not part of this schema.
     *
     * @return array<int, array<string, int|string|null>>
     */
    public function getCurrentSnapshots(): array {
        global $wpdb;

        $table = $this->store->table('dashboard_metrics');
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central metrics table; table name from the AnalysisStore::table() allowlist, values are prepared.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT * FROM $table WHERE network_id = %d AND entry_key = 'current' AND snapshot_status = 'current' ORDER BY blog_id ASC",
            get_current_network_id()
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        if ($wpdb->last_error) {
            throw new \RuntimeException(esc_html__('Dashboard metric snapshots could not be read.', 'rrze-multisite-manager'));
        }

        $snapshots = [];
        foreach ((array)$rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $snapshots[max(0, (int)($row['blog_id'] ?? 0))] = $row;
        }

        return $snapshots;
    }

    /**
     * Returns the most recent historical snapshot for every website at or
     * before the supplied timestamp. This is used for report comparisons and
     * deliberately never falls back to transient dashboard data.
     *
     * @return array<int, array<string, int|string|null>>
     */
    public function getLatestStatisticSnapshotsAtOrBefore(int $timestamp): array {
        global $wpdb;

        $table = $this->store->table('dashboard_metrics');
        $networkId = get_current_network_id();
        $timestamp = max(1, $timestamp);
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central metrics table; table name from the AnalysisStore::table() allowlist, values are prepared.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT snapshot.* FROM $table snapshot
            INNER JOIN (
                SELECT blog_id, MAX(recorded_at) AS recorded_at
                FROM $table
                WHERE network_id = %d AND snapshot_status = 'statistic' AND recorded_at <= %d
                GROUP BY blog_id
            ) latest ON latest.blog_id = snapshot.blog_id AND latest.recorded_at = snapshot.recorded_at
            WHERE snapshot.network_id = %d AND snapshot.snapshot_status = 'statistic'
            ORDER BY snapshot.blog_id ASC",
            $networkId,
            $timestamp,
            $networkId
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        if ($wpdb->last_error) {
            throw new \RuntimeException(esc_html__('Dashboard metric statistics could not be read.', 'rrze-multisite-manager'));
        }

        $snapshots = [];
        foreach ((array)$rows as $row) {
            if (is_array($row)) {
                $snapshots[max(0, (int)($row['blog_id'] ?? 0))] = $row;
            }
        }

        return $snapshots;
    }

    /** Deletes only immutable historical rows; current dashboard snapshots remain intact. */
    public function purgeStatistics(): int {
        global $wpdb;

        $table = $this->store->table('dashboard_metrics');
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central metrics table; table name from the AnalysisStore::table() allowlist, values are prepared.
        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM $table WHERE network_id = %d AND snapshot_status = 'statistic'",
            get_current_network_id()
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ($deleted === false || $wpdb->last_error) {
            throw new \RuntimeException(esc_html__('Dashboard metric statistics could not be removed.', 'rrze-multisite-manager'));
        }

        return max(0, (int)$deleted);
    }

    /**
     * Deletes statistic rows recorded before $cutoffTimestamp in bounded steps.
     * Older rows that remain after $maxBatches steps are removed by later runs.
     */
    public function pruneStatisticsOlderThan(int $cutoffTimestamp, int $batchSize = 1000, int $maxBatches = 20): int {
        global $wpdb;

        $table = $this->store->table('dashboard_metrics');
        $networkId = get_current_network_id();
        $batchSize = max(1, $batchSize);
        $total = 0;
        $batch = 0;
        $deleted = 0;

        if ($cutoffTimestamp <= 0) {
            return 0;
        }

        $batchLimit = max(1, $maxBatches);

        for ($batch = 0; $batch < $batchLimit; $batch++) {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central metrics table; table name from the AnalysisStore::table() allowlist, values are prepared.
            $deleted = $wpdb->query($wpdb->prepare(
                "DELETE FROM $table WHERE network_id = %d AND snapshot_status = 'statistic' AND recorded_at < %d LIMIT %d",
                $networkId,
                $cutoffTimestamp,
                $batchSize
            ));
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            if ($deleted === false || $wpdb->last_error) {
                throw new \RuntimeException(esc_html__('Old dashboard metric statistics could not be removed.', 'rrze-multisite-manager'));
            }

            $total += max(0, (int)$deleted);

            if ((int)$deleted < $batchSize) {
                break;
            }
        }

        return $total;
    }

    /**
     * Removes the current snapshot rows of websites that no longer exist in
     * the network. Their statistic rows age out with the retention period.
     */
    public function removeCurrentSnapshotsOfDeletedSites(): int {
        global $wpdb;

        $table = $this->store->table('dashboard_metrics');
        $networkId = get_current_network_id();
        $storedIds = [];
        $existingIds = [];
        $orphanIds = [];
        $placeholders = '';
        $deleted = 0;

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central metrics table; table name from the AnalysisStore::table() allowlist, values are prepared.
        $storedIds = array_map('intval', (array)$wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT blog_id FROM $table WHERE network_id = %d AND snapshot_status = 'current' AND blog_id > 0",
            $networkId
        )));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if ($wpdb->last_error) {
            throw new \RuntimeException(esc_html__('Dashboard metric snapshots could not be read.', 'rrze-multisite-manager'));
        }

        if (empty($storedIds)) {
            return 0;
        }

        $existingIds = array_map('intval', (array)get_sites([
            'fields' => 'ids',
            'network_id' => $networkId,
            'number' => 0,
            'site__in' => $storedIds,
        ]));
        $orphanIds = array_values(array_diff($storedIds, $existingIds));

        if (empty($orphanIds)) {
            return 0;
        }

        $placeholders = implode(',', array_fill(0, count($orphanIds), '%d'));
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Plugin-owned central metrics table; table name from the AnalysisStore::table() allowlist, the IN list consists only of %d placeholders.
        $deleted = $wpdb->query($wpdb->prepare(
            "DELETE FROM $table WHERE network_id = %d AND snapshot_status = 'current' AND blog_id IN ($placeholders)",
            $networkId,
            ...$orphanIds
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        if ($deleted === false || $wpdb->last_error) {
            throw new \RuntimeException(esc_html__('Dashboard metric snapshots of deleted websites could not be removed.', 'rrze-multisite-manager'));
        }

        return max(0, (int)$deleted);
    }

    /** Deletes a bounded number of history rows for the explicit full-data cleanup. */
    public function purgeBatch(int $limit = 1000): bool {
        global $wpdb;

        $table = $this->store->table('dashboard_metrics');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central metrics table; table name from the AnalysisStore::table() allowlist, values are prepared.
        $deleted = $wpdb->query($wpdb->prepare("DELETE FROM $table WHERE network_id = %d LIMIT %d", get_current_network_id(), max(1, $limit)));
        if ($deleted === false || $wpdb->last_error) {
            throw new \RuntimeException(esc_html__('Dashboard metric snapshots could not be removed.', 'rrze-multisite-manager'));
        }

        return (int)$deleted >= max(1, $limit);
    }

    /**
     * Builds a message that names the website and the database error. If a
     * column is missing, the table structure is outdated (schema upgrade did
     * not run or failed); a repair is then requested for the next request.
     */
    protected function describeSaveError(string $databaseError, int $blogId): string {
        $databaseError = trim($databaseError) !== '' ? trim($databaseError) : __('The database returned no error text.', 'rrze-multisite-manager');
        $message = sprintf(
            /* translators: 1: website ID (0 = network row), 2: database error message. */
            __('Dashboard metric snapshots could not be saved (website ID %1$d): %2$s', 'rrze-multisite-manager'),
            $blogId,
            $databaseError
        );

        if (stripos($databaseError, 'Unknown column') !== false || stripos($databaseError, "doesn't exist") !== false) {
            $this->store->requestSchemaRepair();
            $message .= ' ' . __('The metrics table does not match the current plugin version. Its structure is repaired automatically on the next page request; then reset the process and start it again.', 'rrze-multisite-manager');
        }

        return $message;
    }

    /**
     * Statistic rows of the network (blog_id 0), oldest first, at most the
     * $limit most recent ones. Columns of later schema versions are read only
     * if they exist; missing ones are returned as null. Only immutable
     * statistic rows are used, never the current snapshot.
     *
     * @return array<int, array<string, int|null>>
     */
    public function getNetworkStatistics(int $limit): array {
        global $wpdb;

        $table = $this->store->table('dashboard_metrics');
        $columns = 'recorded_at,websites_total,websites_active,websites_archived,websites_blocked,websites_deleted,database_bytes,plugin_count,theme_count,' . $this->getExistingOptionalColumnList();
        $rows = [];
        $result = [];
        $row = [];
        $column = '';

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned central metrics table; table name from the AnalysisStore::table() allowlist, column names from the fixed list in this class, values are prepared.
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT ' . rtrim($columns, ',') . " FROM $table WHERE network_id = %d AND blog_id = 0 AND snapshot_status = 'statistic' ORDER BY recorded_at DESC LIMIT %d",
            get_current_network_id(),
            max(1, $limit)
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

        if ($wpdb->last_error) {
            throw new \RuntimeException(esc_html__('Dashboard metric statistics could not be read.', 'rrze-multisite-manager'));
        }

        foreach (array_reverse((array)$rows) as $row) {
            if (is_array($row)) {
                $result[] = $this->normalizeChartRow($row);
            }
        }

        return $result;
    }

    /**
     * Current snapshot of the network (blog_id 0) with the same columns as
     * getNetworkStatistics(); null if no dashboard run has written it yet.
     * The history charts add it as the most recent value, so they show the
     * actual state even before the first or between two statistic rows.
     *
     * @return array<string, int|null>|null
     */
    public function getCurrentNetworkSnapshot(): ?array {
        global $wpdb;

        $table = $this->store->table('dashboard_metrics');
        $columns = 'recorded_at,websites_total,websites_active,websites_archived,websites_blocked,websites_deleted,database_bytes,plugin_count,theme_count,' . $this->getExistingOptionalColumnList();

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Plugin-owned central metrics table; table name from the AnalysisStore::table() allowlist, column names from the fixed list in this class, values are prepared.
        $row = $wpdb->get_row($wpdb->prepare(
            'SELECT ' . rtrim($columns, ',') . " FROM $table WHERE network_id = %d AND blog_id = 0 AND entry_key = 'current' AND snapshot_status = 'current' LIMIT 1",
            get_current_network_id()
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared

        if ($wpdb->last_error) {
            throw new \RuntimeException(esc_html__('Dashboard metric snapshots could not be read.', 'rrze-multisite-manager'));
        }

        return is_array($row) ? $this->normalizeChartRow($row) : null;
    }

    /**
     * Integer values (or null) for every chart column; optional columns that
     * do not exist yet are added as null.
     *
     * @param array<string, mixed> $row
     * @return array<string, int|null>
     */
    protected function normalizeChartRow(array $row): array {
        $column = '';
        $value = null;

        foreach (self::OPTIONAL_COLUMNS as $column) {
            $row[$column] = $row[$column] ?? null;
        }

        foreach ($row as $column => $value) {
            $row[$column] = is_numeric($value) ? (int)$value : null;
        }

        return $row;
    }

    /** Comma-terminated list of the optional columns that exist, e.g. "space_used_bytes,filesystem_bytes,". */
    protected function getExistingOptionalColumnList(): string {
        $list = '';
        $column = '';

        foreach (self::OPTIONAL_COLUMNS as $column) {
            if ($this->hasColumn($column)) {
                $list .= $column . ',';
            }
        }

        return $list;
    }

    /** @var array<string, bool> Request-local cache of existing columns. */
    protected array $columnExists = [];

    /** True if the metrics table already has the column (checked once per request). */
    public function hasColumn(string $column): bool {
        global $wpdb;

        if (!array_key_exists($column, $this->columnExists)) {
            $table = $this->store->table('dashboard_metrics');
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central metrics table; table name from the AnalysisStore::table() allowlist, values are prepared.
            $this->columnExists[$column] = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM $table LIKE %s", $wpdb->esc_like($column))) !== null;
        }

        return $this->columnExists[$column];
    }

    protected function nullableInt(mixed $value): ?int {
        return is_numeric($value) ? max(0, (int)$value) : null;
    }
}
