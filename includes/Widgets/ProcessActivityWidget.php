<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Plugin;
use RRZE\MultisiteManager\ProcessActivity\ProcessActivityService;

defined('ABSPATH') || exit;

/**
 * Shared base of the widgets "Running processes" and "Waiting processes":
 * a short table of the background processes of MSM in one state, with the
 * kind of process, its schedule and what it is for. No progress details.
 */
abstract class ProcessActivityWidget extends Widgets {
    protected ProcessActivityService $activity;

    public function __construct(Plugin $plugin, Config $config, ProcessActivityService $activity) {
        parent::__construct($plugin, $config);
        $this->activity = $activity;
    }

    /** Key of the list in ProcessActivityService::getActivity(): "running" or "waiting". */
    abstract protected function getState(): string;

    abstract protected function getEmptyMessage(): string;

    abstract protected function getSummary(int $count): string;

    /**
     * Rows of the capacity table below the list; only "Running processes"
     * has one.
     *
     * @param array<string, mixed> $activity Result of ProcessActivityService::getActivity().
     * @return array<int, array{label: string, running: int, limit: string}>
     */
    protected function getCapacityRows(array $activity): array {
        return [];
    }

    public function getContentType(): string {
        return 'table';
    }

    public function getAvailableWidths(): array {
        return ['full', 'half', 'third'];
    }

    public function getDefaultWidth(): string {
        return 'half';
    }

    protected function getTemplateName(): string {
        return 'process-activity-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $rows = [];
        $count = 0;
        $activity = [];

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            return [
                'rows' => [],
                'summary' => '',
                'hidden_count' => 0,
                'empty_message' => __('Only super admins can see this information.', 'rrze-multisite-manager'),
                'empty_status' => 'info',
                'capacity' => [],
            ];
        }

        $activity = $this->activity->getActivity();
        $rows = (array)($activity[$this->getState()] ?? []);
        $count = count($rows);

        return [
            'rows' => array_slice($rows, 0, Config::PROCESS_ACTIVITY_MAX_ROWS),
            'summary' => $count > 0 ? $this->getSummary($count) : '',
            'hidden_count' => max(0, $count - Config::PROCESS_ACTIVITY_MAX_ROWS),
            'empty_message' => $this->getEmptyMessage(),
            'empty_status' => 'success',
            'capacity' => $this->getCapacityRows($activity),
        ];
    }
}
