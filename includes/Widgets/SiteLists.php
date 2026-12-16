<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * Website lists of the site table widgets, derived from the cached website
 * overview when the widget is shown. Shared by several widgets; a list that
 * only one widget needs is built in that widget.
 */
final class SiteLists {
    /** First Config::SITE_TABLE_MAX_ROWS rows. */
    public static function limit(array $sites): array {
        return array_slice(array_values($sites), 0, Config::SITE_TABLE_MAX_ROWS);
    }

    /** Websites whose flag (is_archived, is_spam, is_deleted) is set. */
    public static function filterByFlag(array $sites, string $flag): array {
        $results = [];
        $site = [];

        foreach ($sites as $site) {
            if (is_array($site) && !empty($site[$flag])) {
                $results[] = $site;
            }
        }

        return $results;
    }

    /** Newest websites first; equal dates by descending ID. */
    public static function sortByRegistered(array $sites): array {
        $results = array_values(array_filter($sites, 'is_array'));

        usort($results, [self::class, 'compareByRegistered']);

        return $results;
    }

    /**
     * Websites by their last content change, most recent first or, with
     * $oldestFirst, least recent first. Rows not changed since
     * $thresholdTimestamp get highlight_inactive.
     */
    public static function sortByActivity(array $sites, bool $oldestFirst, int $thresholdTimestamp): array {
        $results = array_values(array_filter($sites, 'is_array'));
        $site = [];
        $lastUpdated = 0;

        usort($results, [self::class, 'compareByActivity']);

        if ($oldestFirst) {
            $results = array_reverse($results);
        }

        foreach ($results as $index => $site) {
            $lastUpdated = (int)($site['last_updated_timestamp'] ?? 0);
            $results[$index]['highlight_inactive'] = $lastUpdated > 0 && $lastUpdated <= $thresholdTimestamp;
        }

        return $results;
    }

    public static function compareByRegistered(array $left, array $right): int {
        $comparison = (int)($right['registered_timestamp'] ?? 0) <=> (int)($left['registered_timestamp'] ?? 0);

        if ($comparison !== 0) {
            return $comparison;
        }

        return (int)($right['id'] ?? 0) <=> (int)($left['id'] ?? 0);
    }

    public static function compareByActivity(array $left, array $right): int {
        $leftUpdated = (int)($left['last_updated_timestamp'] ?? 0);
        $rightUpdated = (int)($right['last_updated_timestamp'] ?? 0);

        if ($leftUpdated === $rightUpdated) {
            return strcmp((string)($left['name'] ?? ''), (string)($right['name'] ?? ''));
        }

        return $rightUpdated <=> $leftUpdated;
    }
}
