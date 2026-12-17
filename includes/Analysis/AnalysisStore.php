<?php

namespace RRZE\MultisiteManager\Analysis;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Support\BoundedArray;
use RRZE\MultisiteManager\Support\SafeSerializedValue;

defined('ABSPATH') || exit;

/** Installation-wide derived data. Every query is network-scoped; no object-cache payloads. */
class AnalysisStore {
    public const SCHEMA_VERSION = 12;
    private const TABLE_KINDS = [
        'runs',
        'shortcodes',
        'blocks',
        'mediaindex',
        'dashboard_metrics',
        'plugin_metrics',
        'theme_metrics',
        'plugin_metrics_staging',
        'theme_metrics_staging',
    ];

    public function table(string $kind): string {
        global $wpdb;
        if (!in_array($kind, self::TABLE_KINDS, true)) {
            throw new \InvalidArgumentException('Invalid analysis table.');
        }
        return $wpdb->base_prefix . 'rrze_msm_analysis_' . $kind;
    }

    /** @return array<int, string> Central tables that never belong to one website. */
    public function tables(): array {
        $tables = [];

        foreach (self::TABLE_KINDS as $kind) {
            $tables[] = $this->table($kind);
        }

        return $tables;
    }

    /** Removes all central analysis tables; called only during plugin uninstall. */
    public function dropTables(): void {
        global $wpdb;
        foreach (['theme_metrics_staging', 'plugin_metrics_staging', 'theme_metrics', 'plugin_metrics', 'dashboard_metrics', 'shortcodes', 'blocks', 'mediaindex', 'runs'] as $kind) {
            $table = $this->table($kind);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached.
            $this->check($wpdb->query("DROP TABLE IF EXISTS $table"), 'drop-' . $kind);
        }
        delete_site_option('rrze_msm_analysis_schema');
    }

    public function install(): void {
        global $wpdb;
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $charset = $wpdb->get_charset_collate();
        $runs = $this->table('runs');
        dbDelta("CREATE TABLE $runs (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            network_id bigint(20) unsigned NOT NULL,
            blog_id bigint(20) unsigned NOT NULL,
            run_id varchar(36) NOT NULL,
            slot varchar(191) NOT NULL,
            kind varchar(24) NOT NULL,
            status varchar(24) NOT NULL DEFAULT 'running',
            payload longtext NOT NULL,
            summary text NOT NULL,
            updated_at bigint(20) unsigned NOT NULL,
            expires_at bigint(20) unsigned NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY slot (network_id,blog_id,slot),
            UNIQUE KEY run (network_id,blog_id,run_id),
            KEY completed (network_id,blog_id,kind,status,id),
            KEY expiry (network_id,expires_at,id)
        ) ENGINE=InnoDB $charset;");
        foreach (['shortcodes', 'blocks', 'mediaindex'] as $kind) {
            $table = $this->table($kind);
            $contentColumns = $kind === 'mediaindex' ? '' : "registered tinyint(1) NOT NULL DEFAULT 1,
                provider varchar(191) NOT NULL DEFAULT '',
                category varchar(191) NOT NULL DEFAULT '',
                origin varchar(191) NOT NULL DEFAULT '',
                description varchar(1024) NOT NULL DEFAULT '',";
            dbDelta("CREATE TABLE $table (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                network_id bigint(20) unsigned NOT NULL,
                blog_id bigint(20) unsigned NOT NULL,
                run_id varchar(36) NOT NULL,
                entry_key varchar(64) NOT NULL,
                name varchar(191) NOT NULL DEFAULT '',
                post_id bigint(20) unsigned NOT NULL DEFAULT 0,
                payload longtext NOT NULL,
                payload_bytes int(10) unsigned NOT NULL,
                $contentColumns
                PRIMARY KEY  (id),
                UNIQUE KEY entry (network_id,blog_id,run_id,entry_key),
                KEY names (network_id,blog_id,run_id,name,id)
            ) ENGINE=InnoDB $charset;");
        }
        $dashboardMetrics = $this->table('dashboard_metrics');
        dbDelta("CREATE TABLE $dashboardMetrics (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            network_id bigint(20) unsigned NOT NULL,
            blog_id bigint(20) unsigned NOT NULL,
            entry_key varchar(64) NOT NULL,
            snapshot_status varchar(16) NOT NULL,
            recorded_at bigint(20) unsigned NOT NULL,
            site_status varchar(24) NOT NULL DEFAULT '',
            websites_total int(10) unsigned NOT NULL DEFAULT 0,
            websites_active int(10) unsigned NOT NULL DEFAULT 0,
            websites_archived int(10) unsigned NOT NULL DEFAULT 0,
            websites_blocked int(10) unsigned NOT NULL DEFAULT 0,
            websites_deleted int(10) unsigned NOT NULL DEFAULT 0,
            media_bytes bigint(20) unsigned NULL,
            space_used_bytes bigint(20) unsigned NULL,
            database_bytes bigint(20) unsigned NULL,
            filesystem_bytes bigint(20) unsigned NULL,
            volume_total_bytes bigint(20) unsigned NULL,
            volume_free_bytes bigint(20) unsigned NULL,
            plugin_count int(10) unsigned NOT NULL DEFAULT 0,
            theme_count int(10) unsigned NOT NULL DEFAULT 0,
            user_count int(10) unsigned NOT NULL DEFAULT 0,
            page_count int(10) unsigned NOT NULL DEFAULT 0,
            post_count int(10) unsigned NOT NULL DEFAULT 0,
            media_count int(10) unsigned NOT NULL DEFAULT 0,
            custom_post_type_count int(10) unsigned NOT NULL DEFAULT 0,
            PRIMARY KEY  (id),
            UNIQUE KEY entry (network_id,blog_id,entry_key),
            KEY snapshots (network_id,snapshot_status,recorded_at,id),
            KEY site_snapshots (network_id,blog_id,snapshot_status,recorded_at,id)
        ) ENGINE=InnoDB $charset;");
        foreach (['plugin_metrics' => 'plugin_file', 'theme_metrics' => 'stylesheet', 'plugin_metrics_staging' => 'plugin_file', 'theme_metrics_staging' => 'stylesheet'] as $kind => $assetColumn) {
            $table = $this->table($kind);
            dbDelta("CREATE TABLE $table (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                network_id bigint(20) unsigned NOT NULL,
                blog_id bigint(20) unsigned NOT NULL,
                $assetColumn varchar(191) NOT NULL,
                recorded_at bigint(20) unsigned NOT NULL,
                PRIMARY KEY  (id),
                UNIQUE KEY site_asset (network_id,blog_id,$assetColumn),
                KEY asset_sites (network_id,$assetColumn,blog_id),
                KEY site_assets (network_id,blog_id,id)
            ) ENGINE=InnoDB $charset;");
        }
        $this->verifySchema();
        $this->dropObsoleteDashboardMetricColumns();
        // Obsolete derived data: source snapshots (schema 7 and earlier) and the
        // potential-shortcode catalog (schema 8), replaced by Config::KNOWN_SHORTCODES.
        foreach (['plugin_source_metrics', 'theme_source_metrics', 'plugin_source_metrics_staging', 'theme_source_metrics_staging', 'potential_shortcodes'] as $suffix) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Drops obsolete plugin-owned tables of earlier schema versions; suffixes come from the fixed list above. Only fixed identifiers and generated placeholder lists are interpolated.
            $this->check($wpdb->query("DROP TABLE IF EXISTS {$wpdb->base_prefix}rrze_msm_analysis_$suffix"), 'drop-' . $suffix);
        }
        update_site_option('rrze_msm_analysis_schema', self::SCHEMA_VERSION);
        if ((int)get_site_option('rrze_msm_analysis_schema', 0) !== self::SCHEMA_VERSION) {
            $this->fail('schema-install');
        }
    }

    /**
     * A development build installed schema 10 with the column
     * wp_space_used_bytes, later renamed to space_used_bytes. dbDelta() adds
     * the new column but never drops the old one.
     */
    protected function dropObsoleteDashboardMetricColumns(): void {
        global $wpdb;
        $table = $this->table('dashboard_metrics');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central metrics table; table name from the AnalysisStore::table() allowlist, values are prepared.
        $column = $wpdb->get_var($wpdb->prepare("SHOW COLUMNS FROM $table LIKE %s", 'wp_space_used_bytes'));
        if ($column !== null) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Removes an obsolete column of a plugin-owned table; table name from the AnalysisStore::table() allowlist.
            $this->check($wpdb->query("ALTER TABLE $table DROP COLUMN wp_space_used_bytes"), 'drop-column-wp_space_used_bytes');
        }
    }

    /**
     * Forces AnalysisStore::install() on the next request, e.g. after a write
     * failed because a column is missing. The installation is serialized by
     * AnalysisLifecycle::register() and only adds missing structures.
     */
    public function requestSchemaRepair(): void {
        delete_site_option('rrze_msm_analysis_schema');
    }

    /** Never mark a partial dbDelta installation as current merely because its tables exist. */
    protected function verifySchema(): void {
        global $wpdb;
        foreach (['runs', 'shortcodes', 'blocks', 'mediaindex', 'dashboard_metrics', 'plugin_metrics', 'theme_metrics', 'plugin_metrics_staging', 'theme_metrics_staging'] as $kind) {
            $table = $this->table($kind);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached.
            $definition = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS LIKE %s', $wpdb->esc_like($table)));
            if (!$definition || strtolower((string)$definition->Engine) !== 'innodb') {
                $this->fail('schema-engine-' . $kind);
            }
            if ($kind === 'dashboard_metrics') {
                $common = ['id', 'network_id', 'blog_id'];
                $required = [
                    'entry_key', 'snapshot_status', 'recorded_at', 'site_status',
                    'websites_total', 'websites_active', 'websites_archived', 'websites_blocked', 'websites_deleted',
                    'media_bytes', 'space_used_bytes', 'database_bytes', 'filesystem_bytes', 'volume_total_bytes', 'volume_free_bytes',
                    'plugin_count', 'theme_count', 'user_count',
                    'page_count', 'post_count', 'media_count', 'custom_post_type_count',
                ];
            } elseif (in_array($kind, ['plugin_metrics', 'theme_metrics', 'plugin_metrics_staging', 'theme_metrics_staging'], true)) {
                $common = ['id', 'network_id', 'blog_id'];
                $required = [str_starts_with($kind, 'plugin_') ? 'plugin_file' : 'stylesheet', 'recorded_at'];
            } else {
                $common = ['id', 'network_id', 'blog_id', 'run_id'];
                $required = $kind === 'runs'
                ? ['slot', 'kind', 'status', 'payload', 'summary', 'updated_at', 'expires_at']
                : ['entry_key', 'name', 'post_id', 'payload', 'payload_bytes'];
                if ($kind === 'shortcodes' || $kind === 'blocks') {
                    $required = array_merge($required, ['registered', 'provider', 'category', 'origin', 'description']);
                }
            }
            // Table identifiers come only from table()'s fixed allowlist and the WP base prefix.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached.
            $columns = $wpdb->get_col("SHOW COLUMNS FROM $table");
            if ($wpdb->last_error || array_diff(array_merge($common, $required), (array)$columns)) {
                $this->fail('schema-columns-' . $kind);
            }
        }
    }

    public function active(int $siteId, string $slot): ?object {
        global $wpdb;
        $table = $this->table('runs');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached.
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE network_id = %d AND blog_id = %d AND slot = %s AND status = 'running' AND expires_at > %d", get_current_network_id(), $siteId, $slot, time()));
        if ($wpdb->last_error) {
            $this->fail('run-read');
        }
        return $row;
    }

    public function ensureRun(int $siteId, string $slot, string $kind, int $ttl = DAY_IN_SECONDS): object {
        global $wpdb;
        $row = $this->active($siteId, $slot);
        if ($row) {
            return $row;
        }
        $this->retire($siteId, $slot);
        $table = $this->table('runs');
        $runId = wp_generate_uuid4();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached; serialized data is stored in plugin-owned tables/options and read back only through SafeSerializedValue (no objects, size-limited).
        $this->check($wpdb->insert($table, ['network_id' => get_current_network_id(), 'blog_id' => $siteId, 'run_id' => $runId, 'slot' => $slot, 'kind' => $kind, 'status' => 'running', 'payload' => serialize([]), 'summary' => serialize([]), 'updated_at' => time(), 'expires_at' => time() + $ttl]));
        $row = $this->active($siteId, $slot);
        if (!$row || $row->run_id !== $runId) {
            $this->fail('run-create');
        }
        return $row;
    }

    public function decode(string $payload, int $limit = Config::ANALYSIS_CHECKPOINT_MAX_BYTES): array {
        $value = (new SafeSerializedValue())->decode($payload, $limit);
        if (empty($value['valid']) || !is_array($value['value'])) {
            $this->fail('payload-decode');
        }
        return $value['value'];
    }

    public function checkpoint(int $siteId, string $slot): array {
        $row = $this->active($siteId, $slot);
        return $row ? $this->decode($row->payload) : [];
    }

    public function saveCheckpoint(int $siteId, string $slot, string $kind, array $state, int $ttl = DAY_IN_SECONDS): void {
        global $wpdb;
        $this->assertSize($state, Config::ANALYSIS_CHECKPOINT_MAX_BYTES);
        $run = $this->ensureRun($siteId, $slot, $kind, $ttl);
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- serialized data is stored in plugin-owned tables/options and read back only through SafeSerializedValue (no objects, size-limited).
        $payload = serialize($state);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached.
        $changed = $wpdb->update($this->table('runs'), ['payload' => $payload, 'updated_at' => time(), 'expires_at' => time() + $ttl], ['network_id' => get_current_network_id(), 'blog_id' => $siteId, 'run_id' => $run->run_id, 'status' => 'running']);
        $this->check($changed, 'checkpoint-write');
        if ($changed === 0) {
            $current = $this->active($siteId, $slot);
            if (!$current || $current->run_id !== $run->run_id || $current->payload !== $payload) {
                $this->fail('checkpoint-save');
            }
        }
    }

    public function retire(int $siteId, string $slot): void {
        global $wpdb;
        $table = $this->table('runs');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached.
        $this->check($wpdb->query($wpdb->prepare("UPDATE $table SET slot = run_id, status = 'obsolete', expires_at = %d WHERE network_id = %d AND blog_id = %d AND slot = %s AND status = 'running'", time(), get_current_network_id(), $siteId, $slot)));
    }

    /** Hide all generations; lifecycle cleanup deletes their large child rows in bounded batches. */
    public function removeSiteAnalysis(int $siteId, string $analysis): void {
        global $wpdb;
        if (!in_array($analysis, ['content', 'storage'], true)) {
            throw new \InvalidArgumentException('Invalid analysis kind.');
        }
        $table = $this->table('runs');
        $where = $analysis === 'content'
            ? "kind = 'content'"
            : "kind IN ('storage_base','storage_orphan','storage_metadata','mediaindex')";
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached.
        $this->check($wpdb->query($wpdb->prepare("UPDATE $table SET slot = run_id, status = 'obsolete', expires_at = %d WHERE network_id = %d AND blog_id = %d AND $where", time(), get_current_network_id(), $siteId)), $analysis . '-remove-runs');
        AnalysisLifecycle::scheduleMaintenanceSoon();
    }

    public function writeEntry(string $kind, int $siteId, string $runId, string $key, array $value, string $name = '', int $postId = 0): void {
        global $wpdb;
        $limit = $kind === 'mediaindex' ? 131072 : Config::ANALYSIS_FINDING_MAX_BYTES;
        $this->assertSize($value, $limit);
        // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- serialized data is stored in plugin-owned tables/options and read back only through SafeSerializedValue (no objects, size-limited).
        $payload = serialize($value);
        $table = $this->table($kind);
        $runs = $this->table('runs');
        $columns = '';
        $values = '';
        $updates = '';
        $arguments = [$key, wp_check_invalid_utf8(substr($name, 0, 191), true), $postId, $payload, strlen($payload)];
        if ($kind !== 'mediaindex') {
            foreach (['registered', 'provider', 'category', 'origin', 'description'] as $column) {
                $columns .= ',' . $column;
                $field = $column === 'registered' ? (int)!empty($value[$column]) : wp_check_invalid_utf8(substr((string)($value[$column] ?? ''), 0, $column === 'description' ? 1024 : 191), true);
                $values .= ',%s';
                $arguments[] = $field;
                $updates .= ", $column = VALUES($column)";
            }
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached.
        $this->check($wpdb->query($wpdb->prepare("INSERT INTO $table (network_id,blog_id,run_id,entry_key,name,post_id,payload,payload_bytes$columns) SELECT network_id,blog_id,run_id,%s,%s,%d,%s,%d$values FROM $runs WHERE network_id = %d AND blog_id = %d AND run_id = %s AND status = 'running' AND expires_at > %d ON DUPLICATE KEY UPDATE payload = VALUES(payload), payload_bytes = VALUES(payload_bytes), name = VALUES(name)$updates", ...array_merge($arguments, [get_current_network_id(), $siteId, $runId, time()]))), $kind . '-entry-write');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached.
        if (!$wpdb->get_var($wpdb->prepare("SELECT 1 FROM $runs WHERE network_id = %d AND blog_id = %d AND run_id = %s AND status = 'running' AND expires_at > %d", get_current_network_id(), $siteId, $runId, time()))) {
            $this->fail('entry-run-validation');
        }
    }

    public function readEntry(string $kind, int $siteId, string $runId, string $key): ?array {
        global $wpdb;
        $table = $this->table($kind);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached.
        $value = $wpdb->get_var($wpdb->prepare("SELECT payload FROM $table WHERE network_id = %d AND blog_id = %d AND run_id = %s AND entry_key = %s", get_current_network_id(), $siteId, $runId, $key));
        if ($wpdb->last_error) {
            $this->fail('entry-read');
        }
        return $value === null ? null : $this->decode($value, $kind === 'mediaindex' ? 131072 : Config::ANALYSIS_FINDING_MAX_BYTES);
    }

    /** Only completed generations are visible. Monitoring never loads findings. */
    public function summary(int $siteId): array {
        global $wpdb;
        $table = $this->table('runs');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached.
        $row = $wpdb->get_row($wpdb->prepare("SELECT run_id, summary FROM $table WHERE network_id = %d AND blog_id = %d AND kind = 'content' AND status = 'complete' ORDER BY id DESC LIMIT 1", get_current_network_id(), $siteId));
        if ($wpdb->last_error) {
            $this->fail('summary-read');
        }
        return $row ? $this->decode($row->summary, 16384) + ['run_id' => $row->run_id] : [];
    }

    public function publish(int $siteId, string $runId, array $summary): void {
        global $wpdb;
        $this->assertSize($summary, 16384);
        $table = $this->table('runs');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached.
        $this->check($wpdb->query('START TRANSACTION'));
        try {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached.
            $this->check($wpdb->query($wpdb->prepare("UPDATE $table SET status = 'obsolete', expires_at = %d WHERE network_id = %d AND blog_id = %d AND kind = 'content' AND status = 'complete' AND run_id <> %s", time(), get_current_network_id(), $siteId, $runId)));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.PHP.DiscouragedPHPFunctions.serialize_serialize -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached; serialized data is stored in plugin-owned tables/options and read back only through SafeSerializedValue (no objects, size-limited).
            $changed = $wpdb->query($wpdb->prepare("UPDATE $table SET status = 'complete', slot = run_id, payload = %s, summary = %s, expires_at = 0, updated_at = %d WHERE network_id = %d AND blog_id = %d AND run_id = %s AND status = 'running' AND expires_at > %d", serialize([]), serialize($summary), time(), get_current_network_id(), $siteId, $runId, time()));
            if ($changed !== 1) {
                $this->fail('run-publish');
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached.
            $this->check($wpdb->query('COMMIT'));
        } catch (\Throwable $error) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached.
            $wpdb->query('ROLLBACK');
            throw $error;
        }
    }

    /** Filtering and paging happen in SQL, before any payload is decoded. */
    public function findings(int $siteId, string $runId, string $kind, int $page = 1, string $filter = '', string $sort = 'name', string $order = 'asc'): array {
        global $wpdb;
        if (!in_array($kind, ['shortcodes', 'blocks'], true)) {
            throw new \InvalidArgumentException('Invalid finding kind.');
        }
        $page = max(1, min(100000, $page));
        $table = $this->table($kind);
        $sort = in_array($sort, ['category', 'origin', 'description'], true) ? $sort : 'name';
        $from = "$table f";
        $sort = "f.$sort";
        $order = $order === 'desc' ? 'DESC' : 'ASC';
        $where = $wpdb->prepare('f.network_id = %d AND f.blog_id = %d AND f.run_id = %s AND f.post_id > 0', get_current_network_id(), $siteId, $runId);
        $terms = array_slice(array_filter(array_map('trim', explode(',', substr($filter, 0, 1024)))), 0, 20);
        if ($terms) {
            $clauses = [];
            foreach ($terms as $term) {
                $clauses[] = $wpdb->prepare('f.name LIKE %s', '%' . $wpdb->esc_like($term) . '%');
            }
            $where .= ' AND (' . implode(' OR ', $clauses) . ')';
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached.
        $rows = $wpdb->get_results($wpdb->prepare("SELECT f.payload FROM $from WHERE $where ORDER BY $sort $order, f.name ASC, f.id ASC LIMIT %d OFFSET %d", Config::ANALYSIS_STORE_PAGE_SIZE + 1, (max(1, $page) - 1) * Config::ANALYSIS_STORE_PAGE_SIZE));
        if ($wpdb->last_error) {
            $this->fail('findings-read');
        }
        $hasMore = count($rows) > Config::ANALYSIS_STORE_PAGE_SIZE;
        $entries = [];
        foreach (array_slice($rows, 0, Config::ANALYSIS_STORE_PAGE_SIZE) as $row) {
            $entries[] = $this->decode($row->payload, Config::ANALYSIS_FINDING_MAX_BYTES);
        }
        return ['entries' => $entries, 'has_more' => $hasMore, 'page' => max(1, $page)];
    }

    /**
     * Retrieves complete finding groups for one result-table page. Paging by
     * the displayed name, rather than individual occurrences, prevents a
     * "next page" link when all visible rows already fit on the first page.
     */
    public function groupedFindings(int $siteId, string $runId, string $kind, int $page = 1, string $filter = '', string $sort = 'name', string $order = 'asc'): array {
        global $wpdb;
        if (!in_array($kind, ['shortcodes', 'blocks'], true)) {
            throw new \InvalidArgumentException('Invalid finding kind.');
        }

        $page = max(1, min(100000, $page));
        $table = $this->table($kind);
        $sort = in_array($sort, ['category', 'origin', 'description'], true) ? $sort : 'name';
        $from = "$table f";
        $sort = "f.$sort";
        $order = $order === 'desc' ? 'DESC' : 'ASC';
        $where = $wpdb->prepare('f.network_id = %d AND f.blog_id = %d AND f.run_id = %s AND f.post_id > 0', get_current_network_id(), $siteId, $runId);
        $terms = array_slice(array_filter(array_map('trim', explode(',', substr($filter, 0, 1024)))), 0, 20);

        if ($terms) {
            $clauses = [];
            foreach ($terms as $term) {
                $clauses[] = $wpdb->prepare('f.name LIKE %s', '%' . $wpdb->esc_like($term) . '%');
            }
            $where .= ' AND (' . implode(' OR ', $clauses) . ')';
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached.
        $total = (int)$wpdb->get_var("SELECT COUNT(DISTINCT f.name) FROM $from WHERE $where");
        if ($wpdb->last_error) {
            $this->fail('finding-groups-count');
        }

        $limit = Config::ANALYSIS_STORE_PAGE_SIZE;
        $offset = ($page - 1) * Config::ANALYSIS_STORE_PAGE_SIZE;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached.
        $names = $wpdb->get_col("SELECT f.name FROM $from WHERE $where GROUP BY f.name ORDER BY MIN($sort) $order, f.name ASC LIMIT $limit OFFSET $offset");
        if ($wpdb->last_error) {
            $this->fail('finding-groups-read');
        }
        if (!$names) {
            return ['entries' => [], 'total' => $total, 'page' => $page, 'per_page' => Config::ANALYSIS_STORE_PAGE_SIZE];
        }

        $quotedNames = implode(',', array_map(static fn(string $name): string => $wpdb->prepare('%s', $name), array_map('strval', $names)));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table; table names come from the AnalysisStore::table() allowlist, values are prepared, results must not be object-cached.
        $rows = $wpdb->get_results("SELECT f.payload FROM $from WHERE $where AND f.name IN ($quotedNames) ORDER BY f.name ASC, f.id ASC");
        if ($wpdb->last_error) {
            $this->fail('finding-group-entries-read');
        }

        $entries = [];
        foreach ($rows as $row) {
            $entries[] = $this->decode($row->payload, Config::ANALYSIS_FINDING_MAX_BYTES);
        }

        return ['entries' => $entries, 'total' => $total, 'page' => $page, 'per_page' => Config::ANALYSIS_STORE_PAGE_SIZE];
    }

    public function assertSize(array $value, int $limit): void {
        if (!BoundedArray::fits($value, $limit)) {
            throw new \RuntimeException(esc_html__('The analysis data exceeded its storage budget.', 'rrze-multisite-manager'));
        }
    }

    public function check(int|bool $result, string $operation = 'database-write'): void {
        if ($result === false) {
            $this->fail($operation);
        }
    }

    private function fail(string $operation): never {
        AnalysisStorageException::raise($operation);
    }
}
