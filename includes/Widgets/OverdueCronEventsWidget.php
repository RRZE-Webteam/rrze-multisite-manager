<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\LoggingService;
use RRZE\MultisiteManager\Support\SafeSerializedValue;

defined('ABSPATH') || exit;

/**
 * Lists the scheduled events of all websites of the network that are overdue
 * by more than Config::CRON_OVERDUE_SECONDS, oldest first, at most
 * Config::OVERDUE_CRON_EVENTS_MAX_ROWS rows. Archived, blocked and deleted
 * websites are left out, because their Cron is usually not run.
 *
 * The widget reads the Cron option ("cron") of each website itself, with one
 * UNION query per Config::OVERDUE_CRON_EVENTS_SITE_BATCH websites instead of
 * switching to every website, and keeps the result for
 * Config::OVERDUE_CRON_EVENTS_CACHE_SECONDS in a network transient, so a
 * dashboard reload does not read all options tables again.
 */
class OverdueCronEventsWidget extends Widgets {
    public const CACHE_KEY = 'rrze_msm_overdue_cron_events';

    public function getId(): string {
        return 'overdue_cron_events';
    }

    public function getContentType(): string {
        return 'table';
    }

    public function getTitle(): string {
        return __('Overdue Cron events', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Scheduled events of all websites that are more than five minutes overdue, oldest first. Archived, blocked and deleted websites are left out.', 'rrze-multisite-manager');
    }

    public function getAvailableWidths(): array {
        return ['full', 'half'];
    }

    public function getDefaultWidth(): string {
        return 'half';
    }

    protected function getTemplateName(): string {
        return 'overdue-cron-events-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $result = [];
        $rows = [];
        $row = [];
        $now = time();

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            return [
                'rows' => [],
                'summary' => '',
                'hidden_count' => 0,
                'empty_message' => __('Only super admins can see this information.', 'rrze-multisite-manager'),
                'empty_status' => 'info',
            ];
        }

        $result = $this->getOverdueEvents();

        foreach ((array)($result['rows'] ?? []) as $row) {
            $rows[] = [
                'site' => (string)($row['site'] ?? ''),
                'site_url' => (string)($row['site_url'] ?? ''),
                'hook' => (string)($row['hook'] ?? ''),
                'due' => wp_date((string)get_option('date_format') . ' ' . (string)get_option('time_format'), (int)($row['timestamp'] ?? 0)),
                'overdue' => human_time_diff((int)($row['timestamp'] ?? 0), $now),
                'recurrence' => (string)($row['recurrence'] ?? ''),
            ];
        }

        return [
            'rows' => $rows,
            'summary' => (int)($result['total'] ?? 0) > 0
                ? sprintf(
                    /* translators: 1: number of overdue events, 2: number of websites, 3: time of the reading. */
                    __('Overdue events: %1$s, websites concerned: %2$s, read at %3$s.', 'rrze-multisite-manager'),
                    number_format_i18n((int)$result['total']),
                    number_format_i18n((int)($result['site_count'] ?? 0)),
                    wp_date((string)get_option('time_format'), (int)($result['generated_at'] ?? $now))
                )
                : '',
            'hidden_count' => max(0, (int)($result['total'] ?? 0) - count($rows)),
            'empty_message' => __('No scheduled event of any website is overdue.', 'rrze-multisite-manager'),
            'empty_status' => 'success',
        ];
    }

    /**
     * Cached result, otherwise a new reading of all websites.
     *
     * @return array{rows: array<int, array<string, mixed>>, total: int, site_count: int, generated_at: int}
     */
    protected function getOverdueEvents(): array {
        $cached = get_site_transient(self::CACHE_KEY);
        $result = [];

        if (is_array($cached) && isset($cached['rows'], $cached['total'], $cached['generated_at'])) {
            return $cached;
        }

        $result = $this->collectOverdueEvents();
        set_site_transient(self::CACHE_KEY, $result, Config::OVERDUE_CRON_EVENTS_CACHE_SECONDS);

        return $result;
    }

    /**
     * @return array{rows: array<int, array<string, mixed>>, total: int, site_count: int, generated_at: int}
     */
    protected function collectOverdueEvents(): array {
        $now = time();
        $siteIds = get_sites([
            'fields' => 'ids',
            'number' => 0,
            'network_id' => get_current_network_id(),
            'archived' => 0,
            'spam' => 0,
            'deleted' => 0,
        ]);
        $rows = [];
        $sitesWithOverdue = [];
        $batch = [];
        $values = [];
        $siteId = 0;
        $value = '';
        $siteRows = [];
        $row = [];
        $index = 0;
        $site = null;
        $decoder = new SafeSerializedValue();
        $decoded = [];
        $skippedSites = [];

        foreach (array_chunk(array_map('intval', (array)$siteIds), max(1, Config::OVERDUE_CRON_EVENTS_SITE_BATCH)) as $batch) {
            $values = $this->readCronOptions($batch);

            foreach ($values as $siteId => $value) {
                // Raw option values of all websites: decode without objects
                // and with a size limit instead of maybe_unserialize().
                $decoded = $decoder->decode($value, Config::OVERDUE_CRON_OPTION_MAX_BYTES);

                if (!$decoded['valid'] || !is_array($decoded['value'])) {
                    $skippedSites[] = (int)$siteId;
                    continue;
                }

                $siteRows = self::buildOverdueRows($decoded['value'], $now, Config::CRON_OVERDUE_SECONDS);

                if ($siteRows === []) {
                    continue;
                }

                $sitesWithOverdue[$siteId] = true;

                foreach ($siteRows as $row) {
                    $row['site_id'] = (int)$siteId;
                    $rows[] = $row;
                }
            }
        }

        if ($skippedSites !== []) {
            LoggingService::warning('RRZE-MSM: Overdue Cron events: Cron option skipped (invalid, contains objects or too large)', [
                'site_ids' => $skippedSites,
                'max_bytes' => Config::OVERDUE_CRON_OPTION_MAX_BYTES,
            ]);
        }

        usort($rows, [self::class, 'compareRows']);
        $total = count($rows);
        $rows = array_slice($rows, 0, Config::OVERDUE_CRON_EVENTS_MAX_ROWS);

        // Website names only for the listed rows.
        foreach ($rows as $index => $row) {
            $site = get_site((int)$row['site_id']);
            $rows[$index] = [
                'site' => $site instanceof \WP_Site ? untrailingslashit($site->domain . $site->path) : (string)$row['site_id'],
                'site_url' => $site instanceof \WP_Site ? get_admin_url((int)$row['site_id']) : '',
                'hook' => (string)$row['hook'],
                'timestamp' => (int)$row['timestamp'],
                'recurrence' => (string)$row['recurrence'],
            ];
        }

        return [
            'rows' => $rows,
            'total' => $total,
            'site_count' => count($sitesWithOverdue),
            'generated_at' => $now,
        ];
    }

    /**
     * Serialized Cron option of each given website, read with one UNION
     * query. Table names come from wpdb::get_blog_prefix() of integer IDs.
     *
     * @param array<int, int> $siteIds
     * @return array<int, string> site ID => serialized option value
     */
    protected function readCronOptions(array $siteIds): array {
        global $wpdb;

        $parts = [];
        $siteId = 0;
        $results = [];
        $result = [];
        $values = [];
        $part = '';

        foreach ($siteIds as $siteId) {
            if ($siteId > 0) {
                $parts[] = 'SELECT ' . (int)$siteId . ' AS site_id, option_value FROM `' . esc_sql((string)$wpdb->get_blog_prefix($siteId) . 'options') . "` WHERE option_name = 'cron'";
            }
        }

        if ($parts === []) {
            return [];
        }

        $suppressed = $wpdb->suppress_errors(true);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table names from wpdb::get_blog_prefix() of integer IDs, no user input; result is cached in a network transient.
        $results = (array)$wpdb->get_results(implode(' UNION ALL ', $parts), ARRAY_A);

        // A missing options table (orphaned website) fails the whole batch:
        // then read the websites of this batch one by one.
        if ($results === [] && (string)$wpdb->last_error !== '' && count($parts) > 1) {
            foreach ($parts as $part) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Single part of the UNION above, same table names from wpdb::get_blog_prefix() of integer IDs.
                $results = array_merge($results, (array)$wpdb->get_results($part, ARRAY_A));
            }
        }

        $wpdb->suppress_errors($suppressed);

        foreach ($results as $result) {
            $values[(int)($result['site_id'] ?? 0)] = (string)($result['option_value'] ?? '');
        }

        return $values;
    }

    /**
     * Overdue events as rows, oldest first.
     *
     * @param array<int|string, mixed> $events Cron array (timestamp => hook => key => event)
     * @return array<int, array{hook: string, timestamp: int, due: string, overdue: string, recurrence: string}>
     */
    public static function buildOverdueRows(array $events, int $now, int $threshold): array {
        $rows = [];
        $timestamp = 0;
        $hooks = [];
        $hook = '';
        $instances = [];
        $event = [];

        foreach ($events as $timestamp => $hooks) {
            if (!is_numeric($timestamp) || (int)$timestamp >= $now - $threshold || !is_array($hooks)) {
                continue;
            }

            foreach ($hooks as $hook => $instances) {
                foreach ((array)$instances as $event) {
                    $rows[] = [
                        'hook' => (string)$hook,
                        'timestamp' => (int)$timestamp,
                        'due' => wp_date((string)get_option('date_format') . ' ' . (string)get_option('time_format'), (int)$timestamp),
                        'overdue' => human_time_diff((int)$timestamp, $now),
                        'recurrence' => self::getRecurrenceLabel(is_array($event) ? $event : []),
                    ];
                }
            }
        }

        usort($rows, [self::class, 'compareRows']);

        return $rows;
    }

    protected static function compareRows(array $left, array $right): int {
        return ((int)$left['timestamp'] <=> (int)$right['timestamp'])
            ?: (((int)($left['site_id'] ?? 0) <=> (int)($right['site_id'] ?? 0)) ?: strcmp((string)$left['hook'], (string)$right['hook']));
    }

    /**
     * @param array<string, mixed> $event
     */
    protected static function getRecurrenceLabel(array $event): string {
        $schedule = (string)($event['schedule'] ?? '');
        $schedules = [];

        if ($schedule === '') {
            return __('Once', 'rrze-multisite-manager');
        }

        $schedules = function_exists('wp_get_schedules') ? wp_get_schedules() : [];

        return (string)($schedules[$schedule]['display'] ?? $schedule);
    }
}
