<?php

namespace RRZE\MultisiteManager\ProcessActivity;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Extension\Registry;
use RRZE\MultisiteManager\Metrics\DashboardMetricsRefreshService;
use RRZE\MultisiteManager\Metrics\MetricsImplementationService;
use RRZE\MultisiteManager\Metrics\PluginThemeUsageMetricsService;
use RRZE\MultisiteManager\Metrics\SystemStorageScanService;
use RRZE\MultisiteManager\MonitoringService;
use RRZE\MultisiteManager\Plugin;
use RRZE\MultisiteManager\ShortcodeBlockAnalysisSchedulerService;
use RRZE\MultisiteManager\StorageAnalysisSchedulerService;

defined('ABSPATH') || exit;

/**
 * Collects the background processes of MSM that are running or waiting right
 * now, for the widgets "Running processes" and "Waiting processes". Each row
 * names only the kind of process (linked to its monitoring tab), its schedule
 * and what it is for; progress details stay on the monitoring pages.
 *
 * Everything is read from network options, the central analysis runs table
 * and the central network Cron, plus one option per candidate website. The
 * monitoring tables are not used, because building their rows also recovers
 * interrupted runs.
 */
class ProcessActivityService {
    /** @var array<int, array<string, mixed>> Result per network for this request. */
    protected static array $cache = [];

    protected Plugin $plugin;
    protected Config $config;
    protected StorageAnalysisSchedulerService $storageScheduler;
    protected ShortcodeBlockAnalysisSchedulerService $shortcodeScheduler;

    public function __construct(
        Plugin $plugin,
        Config $config,
        StorageAnalysisSchedulerService $storageScheduler,
        ShortcodeBlockAnalysisSchedulerService $shortcodeScheduler
    ) {
        $this->plugin = $plugin;
        $this->config = $config;
        $this->storageScheduler = $storageScheduler;
        $this->shortcodeScheduler = $shortcodeScheduler;
    }

    /**
     * Rows of running and waiting processes, plus the number of network
     * processes (for the capacity table).
     *
     * @return array{running: array<int, array<string, string>>, waiting: array<int, array<string, string>>, network_process_count: int}
     */
    public function getActivity(): array {
        $networkId = (int)get_current_network_id();
        $activity = ['running' => [], 'waiting' => [], 'network_process_count' => 0];
        $dueEvents = null;

        if (isset(self::$cache[$networkId])) {
            return self::$cache[$networkId];
        }

        $dueEvents = new DueCronEvents();
        $this->addNetworkProcesses($activity, $dueEvents);
        (new AnalysisActivity($this->config, $this->storageScheduler, $this->shortcodeScheduler, $dueEvents))->addTo($activity);
        // Processes of subplugins (Extension interface).
        Registry::addProcesses($activity);
        usort($activity['running'], [self::class, 'compareRows']);
        usort($activity['waiting'], [self::class, 'compareRows']);
        self::$cache[$networkId] = $activity;

        return $activity;
    }

    /** Sorts by process, then by what the process is for. */
    public static function compareRows(array $left, array $right): int {
        return [(string)($left['kind'] ?? ''), (string)($left['target'] ?? '')]
            <=> [(string)($right['kind'] ?? ''), (string)($right['target'] ?? '')];
    }

    /** Adds one row per network-wide process that is running or waiting for Cron. */
    protected function addNetworkProcesses(array &$activity, DueCronEvents $dueEvents): void {
        $process = [];
        $state = '';
        $processes = $this->getNetworkProcessStates($dueEvents);

        $activity['network_process_count'] = count($processes);
        foreach ($processes as $process) {
            $state = (string)$process['state'];

            if ($state !== 'running' && $state !== 'waiting') {
                continue;
            }

            $activity[$state][] = [
                'kind' => (string)$process['kind'],
                'kind_url' => self::getMonitoringTabUrl($this->config, (string)$process['tab']),
                'group' => 'network',
                'detail' => '',
                'target' => __('Network-wide', 'rrze-multisite-manager'),
                'target_url' => '',
            ];
        }
    }

    /**
     * State "running", "waiting" or "" per network process, with the
     * monitoring tab that shows it ("" for the system storage scan, which has
     * no tab).
     *
     * @return array<int, array{kind: string, tab: string, state: string}>
     */
    protected function getNetworkProcessStates(DueCronEvents $dueEvents): array {
        $usageState = get_site_option(PluginThemeUsageMetricsService::STATE_OPTION, []);
        $historyState = get_site_option(MetricsImplementationService::DASHBOARD_HISTORY_RUN_STATE_OPTION, []);
        $cleanupState = get_site_option(MetricsImplementationService::FULL_DATA_CLEANUP_STATE_OPTION, []);
        $cleanupStatus = is_array($cleanupState) ? (string)($cleanupState['status'] ?? '') : '';

        return [
            [
                'kind' => __('Website availability', 'rrze-multisite-manager'),
                'tab' => 'network',
                'state' => self::getState(
                    (new MonitoringService($this->plugin, $this->config))->isMonitoringRunInProgress(),
                    $dueEvents->has($this->config->getMonitoringHook())
                ),
            ],
            [
                'kind' => __('Dashboard metrics', 'rrze-multisite-manager'),
                'tab' => 'network',
                // Cache version and lock TTL are not used to read the progress.
                'state' => self::getState(
                    (new DashboardMetricsRefreshService(0, 0))->isInProgress(),
                    $dueEvents->has(MetricsImplementationService::DASHBOARD_REFRESH_HOOK)
                        || $dueEvents->has(MetricsImplementationService::DASHBOARD_COMPOSE_HOOK)
                ),
            ],
            [
                'kind' => __('Dashboard metric statistics', 'rrze-multisite-manager'),
                'tab' => 'network',
                'state' => self::getState(is_array($historyState) && (string)($historyState['status'] ?? '') === 'running', false),
            ],
            [
                'kind' => __('Plugin and theme usage', 'rrze-multisite-manager'),
                'tab' => 'network',
                'state' => self::getState(
                    is_array($usageState) && (string)($usageState['status'] ?? '') === 'running',
                    $dueEvents->has(PluginThemeUsageMetricsService::HOOK)
                ),
            ],
            [
                'kind' => __('System storage scan', 'rrze-multisite-manager'),
                'tab' => '',
                'state' => self::getState(
                    !empty(get_site_option(SystemStorageScanService::STATE_OPTION, [])),
                    $dueEvents->has(SystemStorageScanService::HOOK)
                ),
            ],
            [
                'kind' => __('Complete data cleanup', 'rrze-multisite-manager'),
                'tab' => 'tools',
                'state' => self::getState(
                    $cleanupStatus === 'running',
                    $cleanupStatus === 'waiting' || $dueEvents->has(MetricsImplementationService::FULL_DATA_CLEANUP_HOOK)
                ),
            ],
        ];
    }

    /** URL of a tab of the monitoring page; "" without a tab. */
    public static function getMonitoringTabUrl(Config $config, string $tab): string {
        if ($tab === '') {
            return '';
        }

        return add_query_arg(
            [
                'page' => (string)($config->getMenuSettings()['monitoring_slug'] ?? 'rrze-multisite-manager-monitoring'),
                'monitoring_tab' => $tab,
            ],
            admin_url('admin.php')
        );
    }

    /** A running process is never also listed as waiting. */
    public static function getState(bool $isRunning, bool $isWaiting): string {
        if ($isRunning) {
            return 'running';
        }

        return $isWaiting ? 'waiting' : '';
    }
}
