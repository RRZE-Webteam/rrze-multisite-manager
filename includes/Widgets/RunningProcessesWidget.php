<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\ProcessActivity\ProcessCapacity;

defined('ABSPATH') || exit;

class RunningProcessesWidget extends ProcessActivityWidget {
    public function getId(): string {
        return 'running_processes';
    }

    public function getTitle(): string {
        return __('Running processes', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Background processes of all kinds that are running right now, with their schedule and the website or network they work for. A run counts as running from its start until it is finished, also between its Cron requests. Below the list: the limits of concurrent processes with the current number. The shared limit counts only requests that execute a slice right now (availability checks are not counted); a run between two slices holds no slot.', 'rrze-multisite-manager');
    }

    protected function getState(): string {
        return 'running';
    }

    protected function getEmptyMessage(): string {
        return __('No background process is running right now.', 'rrze-multisite-manager');
    }

    protected function getCapacityRows(array $activity): array {
        return (new ProcessCapacity($this->config))->getRows(
            (array)($activity['running'] ?? []),
            (int)($activity['network_process_count'] ?? 0)
        );
    }

    protected function getSummary(int $count): string {
        /* translators: %s: number of running background processes. */
        $summary = _n('%s process is running.', '%s processes are running.', $count, 'rrze-multisite-manager');

        return sprintf($summary, number_format_i18n($count));
    }
}
