<?php

namespace RRZE\MultisiteManager\Analysis;

use RRZE\MultisiteManager\LoggingService;

defined('ABSPATH') || exit;

/** Schema installation and bounded expiry cleanup of the central analysis tables. */
class AnalysisLifecycle {
    public const HOOK = 'rrze_msm_analysis_maintenance';

    public function register(): void {
        add_action(self::HOOK, [$this, 'runMaintenance']);
        add_action('wp_delete_site', [$this, 'deleteSite']);
        if ((int)get_site_option('rrze_msm_analysis_schema', 0) !== AnalysisStore::SCHEMA_VERSION) {
            global $wpdb;
            $lock = 'rrze_msm_schema_' . md5($wpdb->base_prefix);
            if ((int)\RRZE\MultisiteManager\Support\AtomicLock::query('SELECT GET_LOCK(%s, 0)', $lock) !== 1) {
                throw new \RuntimeException(esc_html__('Analysis storage is being updated. Retry shortly.', 'rrze-multisite-manager'));
            }
            try {
                (new AnalysisStore())->install();
            } finally {
                \RRZE\MultisiteManager\Support\AtomicLock::query('SELECT RELEASE_LOCK(%s)', $lock);
            }
        }
        // The maintenance event lives in the main site's Cron table. Checking it
        // from every other website would switch to the main site and load its
        // options on each request. Requests and Cron runs of the main site
        // itself are sufficient to restore a missing schedule.
        if (!is_main_site()) {
            return;
        }
        if (!wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(time() + MINUTE_IN_SECONDS, 'hourly', self::HOOK);
        }
    }

    public static function unschedule(): void {
        switch_to_blog((int)get_main_site_id(get_current_network_id()));
        try {
            wp_clear_scheduled_hook(self::HOOK);
            wp_clear_scheduled_hook(self::HOOK, [true]);
        } finally {
            restore_current_blog();
        }
    }

    /** Request prompt, bounded cleanup after an explicit site-analysis removal. */
    public static function scheduleMaintenanceSoon(): void {
        $main = (int)get_main_site_id(get_current_network_id());
        switch_to_blog($main);
        try {
            if (!wp_next_scheduled(self::HOOK, [true])) {
                wp_schedule_single_event(time() + MINUTE_IN_SECONDS, self::HOOK, [true]);
            }
        } finally {
            restore_current_blog();
        }
    }

    public function unavailableNotice(): void {
        if (current_user_can('manage_network_options')) {
            echo '<div class="notice notice-error"><p>' . esc_html__('Analysis storage could not be initialized. Check the database permissions and retry. Multisite Manager has been paused for this request.', 'rrze-multisite-manager') . '</p></div>';
        }
    }

    public function deleteSite(\WP_Site $site): void {
        global $wpdb;
        $table = (new AnalysisStore())->table('runs');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table or schema marker; table names come from the AnalysisStore::table() allowlist, values are prepared.
        (new AnalysisStore())->check($wpdb->query($wpdb->prepare("UPDATE $table SET status = 'obsolete', slot = run_id, expires_at = %d WHERE network_id = %d AND blog_id = %d", time(), (int)$site->site_id, (int)$site->blog_id)));
    }

    public function runMaintenance(): void {
        try {
            $this->maintain();
        } catch (\Throwable $error) {
            LoggingService::error('RRZE-MSM: Analysis maintenance will be retried', ['network_id' => get_current_network_id(), 'message' => $error->getMessage()]);
            if (get_current_blog_id() === (int)get_main_site_id(get_current_network_id()) && !wp_next_scheduled(self::HOOK, [true])) {
                wp_schedule_single_event(time() + MINUTE_IN_SECONDS, self::HOOK, [true]);
            }
        }
    }

    public function maintain(): void {
        if (get_current_blog_id() !== (int)get_main_site_id(get_current_network_id())) {
            return;
        }
        $hasExpired = $this->cleanupExpired();
        if ($hasExpired && !wp_next_scheduled(self::HOOK, [true])) {
            wp_schedule_single_event(time() + MINUTE_IN_SECONDS, self::HOOK, [true]);
        }
    }
    /** Each invocation removes at most 250 rows per kind from at most ten expired runs. */
    public function cleanupExpired(): bool {
        global $wpdb;
        $store = new AnalysisStore();
        $runs = $store->table('runs');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table or schema marker; table names come from the AnalysisStore::table() allowlist, values are prepared.
        $expired = $wpdb->get_results($wpdb->prepare("SELECT id, blog_id, run_id FROM $runs WHERE network_id = %d AND expires_at > 0 AND expires_at <= %d ORDER BY expires_at, id LIMIT 10", get_current_network_id(), time()));
        if ($wpdb->last_error) {
            throw new \RuntimeException(esc_html__('Analysis data could not be read or saved. Retry the analysis.', 'rrze-multisite-manager'));
        }
        foreach ($expired as $run) {
            // Claim expired runs before deleting children. Completed publications cannot be selected.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table or schema marker; table names come from the AnalysisStore::table() allowlist, values are prepared.
            $claimed = $wpdb->query($wpdb->prepare("UPDATE $runs SET status = 'obsolete', slot = run_id WHERE id = %d AND network_id = %d AND expires_at > 0 AND expires_at <= %d", $run->id, get_current_network_id(), time()));
            $store->check($claimed);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table or schema marker; table names come from the AnalysisStore::table() allowlist, values are prepared.
            $status = $wpdb->get_var($wpdb->prepare("SELECT status FROM $runs WHERE id = %d AND network_id = %d", $run->id, get_current_network_id()));
            if ($status !== 'obsolete') {
                continue;
            }
            $remaining = false;
            foreach (['shortcodes', 'blocks', 'mediaindex'] as $kind) {
                $table = $store->table($kind);
                $scope = $wpdb->prepare('network_id = %d AND blog_id = %d AND run_id = %s', get_current_network_id(), $run->blog_id, $run->run_id);
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table or schema marker; table names come from the AnalysisStore::table() allowlist, values are prepared.
                $store->check($wpdb->query("DELETE FROM $table WHERE $scope LIMIT 250"));
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table or schema marker; table names come from the AnalysisStore::table() allowlist, values are prepared.
                $exists = $wpdb->get_var("SELECT 1 FROM $table WHERE $scope LIMIT 1");
                if ($wpdb->last_error) {
                    throw new \RuntimeException(esc_html__('Analysis data could not be read or saved. Retry the analysis.', 'rrze-multisite-manager'));
                }
                $remaining = $remaining || (bool)$exists;
            }
            if (!$remaining) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Plugin-owned central analysis table or schema marker; table names come from the AnalysisStore::table() allowlist, values are prepared.
                $store->check($wpdb->delete($runs, ['id' => (int)$run->id, 'network_id' => get_current_network_id(), 'status' => 'obsolete']));
            }
        }
        return !empty($expired);
    }

    /** Called only by the existing full-data cleanup after it has stopped active work. */
    public function purgeNetworkBatch(): bool {
        global $wpdb;
        $store = new AnalysisStore();
        $remaining = false;
        foreach (['plugin_metrics_staging', 'theme_metrics_staging', 'plugin_metrics', 'theme_metrics', 'shortcodes', 'blocks', 'mediaindex', 'runs'] as $kind) {
            $table = $store->table($kind);
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table or schema marker; table names come from the AnalysisStore::table() allowlist, values are prepared.
            $store->check($wpdb->query($wpdb->prepare("DELETE FROM $table WHERE network_id = %d LIMIT 250", get_current_network_id())));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned central analysis table or schema marker; table names come from the AnalysisStore::table() allowlist, values are prepared.
            $exists = $wpdb->get_var($wpdb->prepare("SELECT 1 FROM $table WHERE network_id = %d LIMIT 1", get_current_network_id()));
            if ($wpdb->last_error) {
                throw new \RuntimeException(esc_html__('Analysis data could not be read or saved. Retry the analysis.', 'rrze-multisite-manager'));
            }
            $remaining = $remaining || (bool)$exists;
            if ($kind !== 'runs' && $remaining) {
                // Keep run identities until all child rows have been removed.
                break;
            }
        }
        return $remaining;
    }

}
