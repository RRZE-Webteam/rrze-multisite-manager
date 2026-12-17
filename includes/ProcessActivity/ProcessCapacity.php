<?php

namespace RRZE\MultisiteManager\ProcessActivity;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Support\WorkerBudget;

defined('ABSPATH') || exit;

/**
 * Limits of concurrent background processes, with the current number, for
 * the widget "Running processes".
 *
 * Two different limits apply:
 * - The shared limit (setting "Maximum number of concurrent background
 *   processes") counts Cron requests that are executing a slice right now.
 *   Availability checks are not counted. A run between two slices counts as
 *   running in the widget but holds no slot.
 * - Per kind: a shared batch handles one website at a time (batch lock);
 *   individual storage analyses hold one of
 *   Config::STORAGE_ANALYSIS_CONCURRENT_RUNS reservations from the start
 *   of the run; individual shortcode/block analyses have no limit of their
 *   own; each network process runs at most once (process lock).
 */
class ProcessCapacity {
    protected const BATCH_COUNT = 3;

    protected Config $config;

    public function __construct(Config $config) {
        $this->config = $config;
    }

    /**
     * @param array<int, array<string, string>> $runningRows Rows of ProcessActivityService::getActivity()['running'].
     * @param int|null $occupiedWorkers Executing requests; null reads the worker slots.
     * @return array<int, array{label: string, running: int, limit: string}>
     */
    public function getRows(array $runningRows, int $networkProcessCount, ?int $occupiedWorkers = null): array {
        $counts = ['network' => 0, 'storage-batch' => 0, 'storage-site' => 0, 'shortcode-batch' => 0, 'shortcode-site' => 0];
        $row = [];
        $group = '';
        $workerLimit = $this->config->getMaxConcurrentWorkers();
        /* translators: %s: number of shared batches, each of which handles one website at a time. */
        $batchLimit = sprintf(__('%s (one per shared batch)', 'rrze-multisite-manager'), number_format_i18n(self::BATCH_COUNT));

        foreach ($runningRows as $row) {
            $group = (string)($row['group'] ?? '');

            if (isset($counts[$group])) {
                $counts[$group]++;
            }
        }

        if ($occupiedWorkers === null) {
            $occupiedWorkers = WorkerBudget::countOccupiedSlots($workerLimit);
        }

        return [
            [
                'label' => __('Executing background requests (all kinds)', 'rrze-multisite-manager'),
                'running' => $occupiedWorkers,
                'limit' => number_format_i18n($workerLimit),
            ],
            [
                'label' => __('Storage analysis, shared batches', 'rrze-multisite-manager'),
                'running' => $counts['storage-batch'],
                'limit' => $batchLimit,
            ],
            [
                'label' => __('Storage analysis, individual schedules', 'rrze-multisite-manager'),
                'running' => $counts['storage-site'],
                'limit' => number_format_i18n($this->config->getStorageAnalysisMaxConcurrentRuns()),
            ],
            [
                'label' => __('Shortcode and block analysis, shared batches', 'rrze-multisite-manager'),
                'running' => $counts['shortcode-batch'],
                'limit' => $batchLimit,
            ],
            [
                'label' => __('Shortcode and block analysis, individual schedules', 'rrze-multisite-manager'),
                'running' => $counts['shortcode-site'],
                'limit' => __('No limit of its own', 'rrze-multisite-manager'),
            ],
            [
                'label' => __('Network processes', 'rrze-multisite-manager'),
                'running' => $counts['network'],
                /* translators: %s: number of network processes, each of which runs at most once. */
                'limit' => sprintf(__('%s (each at most once)', 'rrze-multisite-manager'), number_format_i18n($networkProcessCount)),
            ],
        ];
    }
}
