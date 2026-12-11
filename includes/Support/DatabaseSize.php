<?php

namespace RRZE\MultisiteManager\Support;

defined('ABSPATH') || exit;

/**
 * Size of the active database (data and indexes of all tables of the current
 * schema), as information_schema reports it. For InnoDB these are estimates
 * that the server refreshes with a delay (information_schema_stats_expiry).
 * Used by the environment overview and the network row of the dashboard
 * metric history.
 */
class DatabaseSize {
    public static function totalBytes(): ?int {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Current total size of the active database including table indexes; must not be object-cached.
        $size = $wpdb->get_var(
            'SELECT SUM(data_length + index_length)
            FROM information_schema.tables
            WHERE table_schema = DATABASE()'
        );

        return is_numeric($size) ? max(0, (int)$size) : null;
    }
}
