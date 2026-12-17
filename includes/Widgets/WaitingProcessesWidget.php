<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

class WaitingProcessesWidget extends ProcessActivityWidget {
    public function getId(): string {
        return 'waiting_processes';
    }

    public function getTitle(): string {
        return __('Waiting processes', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Background processes that are due but not started yet: websites waiting in a running shared batch (one row per batch), and network processes, shared batches and individual storage analyses whose Cron event is due. Shortcode and block analyses with an individual schedule are planned in the Cron of their website and appear only once they run.', 'rrze-multisite-manager');
    }

    protected function getState(): string {
        return 'waiting';
    }

    protected function getEmptyMessage(): string {
        return __('No background process is waiting right now.', 'rrze-multisite-manager');
    }

    protected function getSummary(int $count): string {
        /* translators: %s: number of waiting background processes. */
        $summary = _n('%s process is waiting.', '%s processes are waiting.', $count, 'rrze-multisite-manager');

        return sprintf($summary, number_format_i18n($count));
    }
}
