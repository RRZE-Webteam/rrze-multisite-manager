<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * Whether the stored analysis is too old for selecting all matches of a
 * cleanup category at once: older than Config::STORAGE_ANALYSIS_STALE_DAYS,
 * or content of the website changed after the analysis. Selecting single
 * rows stays possible, and every deletion is re-checked anyway.
 */
class AnalysisFreshness {
    /** @return ''|'age'|'content' Empty while the analysis is current. */
    public function getStaleReason(int $siteId, string $generatedAt, int $now = 0): string {
        $generated = $generatedAt !== '' ? (int)strtotime($generatedAt . ' UTC') : 0;
        $now = $now > 0 ? $now : time();
        $modified = 0;

        if ($siteId <= 0 || $generated <= 0) {
            return '';
        }

        if ($now - $generated > Config::STORAGE_ANALYSIS_STALE_DAYS * DAY_IN_SECONDS) {
            return 'age';
        }

        $modified = $this->getLastContentChange($siteId);

        return $modified > $generated ? 'content' : '';
    }

    /** Latest post_modified_gmt of the website's content (without revisions), as timestamp. */
    protected function getLastContentChange(int $siteId): int {
        global $wpdb;
        $table = $wpdb->get_blog_prefix($siteId) . 'posts';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One aggregate on the website's own posts table; the table name comes from $wpdb.
        $value = (string)$wpdb->get_var($wpdb->prepare("SELECT MAX(post_modified_gmt) FROM {$table} WHERE post_type NOT IN (%s, %s) AND post_status <> %s", 'revision', 'attachment', 'auto-draft'));

        return $value !== '' && $value !== '0000-00-00 00:00:00' ? (int)strtotime($value . ' UTC') : 0;
    }
}
