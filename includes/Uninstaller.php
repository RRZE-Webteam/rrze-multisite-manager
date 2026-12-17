<?php

namespace RRZE\MultisiteManager;

defined('ABSPATH') || exit;

/**
 * Removes the central data of the plugin when WordPress deletes it
 * (uninstall.php). Every step is one bounded query, independent of the
 * number of websites:
 *
 * - the central tables (rrze_msm_analysis_*),
 * - network options and site transients of all networks (sitemeta),
 * - site meta (blogmeta) except Config::UNINSTALL_RETAINED_SITE_META,
 * - user meta.
 *
 * The options tables of the websites are deliberately not touched: that
 * would take one query per website. They are removed beforehand with the
 * full data cleanup in the settings (bounded batches via Cron).
 */
class Uninstaller {
    /** Central tables, without the base prefix and "rrze_msm_analysis_". */
    protected const TABLE_KINDS = [
        'potential_shortcodes', 'runs', 'shortcodes', 'blocks', 'mediaindex',
        'dashboard_metrics', 'plugin_metrics', 'theme_metrics',
        'plugin_source_metrics', 'theme_source_metrics',
        'plugin_metrics_staging', 'theme_metrics_staging',
        'plugin_source_metrics_staging', 'theme_source_metrics_staging',
    ];
    /** Main settings (Config option_name); not covered by the prefixes. */
    protected const MAIN_OPTION = 'rrze-multisite-manager';
    protected const KEY_PREFIXES = ['rrze_msm_', 'rrze_multisite_manager_'];
    protected const SITE_TRANSIENT_PREFIXES = ['_site_transient_', '_site_transient_timeout_'];

    /** @var \wpdb */
    protected $wpdb;

    public function __construct($wpdb) {
        $this->wpdb = $wpdb;
    }

    /** @return array<string, int> Deleted rows per area. */
    public function run(): array {
        $result = [
            'tables' => $this->dropTables(),
            'network_options' => $this->deleteNetworkOptions(),
            'site_meta' => $this->deleteSiteMeta(),
            'user_meta' => $this->deleteUserMeta(),
        ];

        LoggingService::audit('RRZE-MSM: Plugin deleted, central data removed; website options and manual status records kept', $result);

        return $result;
    }

    protected function dropTables(): int {
        $kind = '';
        $table = '';
        $count = 0;

        foreach (self::TABLE_KINDS as $kind) {
            // Prepared statements cannot bind table names; the base prefix comes from WordPress.
            $table = str_replace('`', '``', $this->wpdb->base_prefix . 'rrze_msm_analysis_' . $kind);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin uninstall must remove its own central tables. Only fixed identifiers and generated placeholder lists are interpolated.
            if ($this->wpdb->query("DROP TABLE IF EXISTS `{$table}`") !== false) {
                $count++;
            }
        }

        return $count;
    }

    /** Network options and site transients of all networks. */
    protected function deleteNetworkOptions(): int {
        $patterns = [];
        $prefix = '';
        $transientPrefix = '';

        foreach (self::KEY_PREFIXES as $prefix) {
            $patterns[] = $this->wpdb->esc_like($prefix) . '%';

            foreach (self::SITE_TRANSIENT_PREFIXES as $transientPrefix) {
                $patterns[] = $this->wpdb->esc_like($transientPrefix . $prefix) . '%';
            }
        }

        // Through the API first, so that a persistent object cache of the current
        // network forgets the settings (a reinstall starts with defaults).
        delete_site_option(self::MAIN_OPTION);

        return $this->deleteByKey((string)$this->wpdb->sitemeta, [self::MAIN_OPTION], $patterns, []);
    }

    /** Site meta of all websites, except the manual status records. */
    protected function deleteSiteMeta(): int {
        if (empty($this->wpdb->blogmeta)) {
            return 0;
        }

        return $this->deleteByKey((string)$this->wpdb->blogmeta, [], $this->getPrefixPatterns(), Config::UNINSTALL_RETAINED_SITE_META);
    }

    protected function deleteUserMeta(): int {
        return $this->deleteByKey((string)$this->wpdb->usermeta, [], $this->getPrefixPatterns(), []);
    }

    /** @return string[] */
    protected function getPrefixPatterns(): array {
        $patterns = [];
        $prefix = '';

        foreach (self::KEY_PREFIXES as $prefix) {
            $patterns[] = $this->wpdb->esc_like($prefix) . '%';
        }

        return $patterns;
    }

    /**
     * One DELETE on a meta table: keys equal to $exact or matching one of
     * $patterns, except the keys in $keep.
     */
    protected function deleteByKey(string $table, array $exact, array $patterns, array $keep): int {
        $conditions = [];
        $args = [];
        $sql = '';
        $deleted = 0;

        if (preg_match('/^[A-Za-z0-9_]+$/', $table) !== 1) {
            return 0;
        }

        foreach ($exact as $key) {
            $conditions[] = 'meta_key = %s';
            $args[] = (string)$key;
        }

        foreach ($patterns as $pattern) {
            $conditions[] = 'meta_key LIKE %s';
            $args[] = (string)$pattern;
        }

        $sql = "DELETE FROM {$table} WHERE (" . implode(' OR ', $conditions) . ')';

        if ($keep) {
            $sql .= ' AND meta_key NOT IN (' . implode(', ', array_fill(0, count($keep), '%s')) . ')';
            $args = array_merge($args, array_values($keep));
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin uninstall removes only its own keys from a validated core table name. Only fixed identifiers and generated placeholder lists are interpolated.
        $deleted = $this->wpdb->query($this->wpdb->prepare($sql, ...$args));

        if ($deleted === false) {
            LoggingService::error('RRZE-MSM: Plugin data could not be removed completely on deletion', ['table' => $table, 'error' => (string)$this->wpdb->last_error]);
            return 0;
        }

        return (int)$deleted;
    }
}
