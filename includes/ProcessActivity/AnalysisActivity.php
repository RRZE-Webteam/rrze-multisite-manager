<?php

namespace RRZE\MultisiteManager\ProcessActivity;

use RRZE\MultisiteManager\Analysis\AnalysisStore;
use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\ShortcodeBlockAnalysisSchedulerService;
use RRZE\MultisiteManager\StorageAnalysisSchedulerService;

defined('ABSPATH') || exit;

/**
 * Running and waiting storage and shortcode/block analyses of websites.
 *
 * Running: websites with an open run in the central analysis runs table or
 * at the head of a shared batch, confirmed by the stored run status of the
 * website (rows of aborted runs stay in the table until they expire).
 * Waiting: the remaining websites of a started shared batch (one row per
 * batch), shared batches and individual storage schedules that are due in
 * the network Cron but not started yet.
 */
class AnalysisActivity {
    protected const BATCH_MODES = ['small-batch', 'medium-batch', 'large-batch'];
    protected const STORAGE_SLOTS = ['storage_base', 'storage_orphan', 'storage_metadata'];
    protected const SHORTCODE_SLOT = 'content';

    protected Config $config;
    protected StorageAnalysisSchedulerService $storageScheduler;
    protected ShortcodeBlockAnalysisSchedulerService $shortcodeScheduler;
    protected DueCronEvents $dueEvents;
    /** @var array<string, string> Label of an analysis => its monitoring tab. */
    protected array $kindTabs = [];
    /** @var array<string, string> Label of an analysis => prefix of its capacity group. */
    protected array $kindGroups = [];

    public function __construct(
        Config $config,
        StorageAnalysisSchedulerService $storageScheduler,
        ShortcodeBlockAnalysisSchedulerService $shortcodeScheduler,
        DueCronEvents $dueEvents
    ) {
        $this->config = $config;
        $this->storageScheduler = $storageScheduler;
        $this->shortcodeScheduler = $shortcodeScheduler;
        $this->dueEvents = $dueEvents;
    }

    public function addTo(array &$activity): void {
        $openRuns = $this->getOpenRunSiteIds();

        $this->addStorageAnalyses($activity, $openRuns['storage']);
        $this->addShortcodeAnalyses($activity, $openRuns['shortcode']);
    }

    /** @param array<int, int> $openRunSiteIds */
    protected function addStorageAnalyses(array &$activity, array $openRunSiteIds): void {
        $kind = __('Storage analysis', 'rrze-multisite-manager');
        $this->kindTabs[$kind] = 'storage';
        $this->kindGroups[$kind] = 'storage';
        $handled = [];
        $mode = '';
        $pending = [];
        $siteId = 0;
        $args = [];
        $batchHooks = [
            'small-batch' => $this->config->getStorageAnalysisBatchHook(),
            'medium-batch' => $this->config->getStorageAnalysisMediumBatchHook(),
            'large-batch' => $this->config->getStorageAnalysisLargeBatchHook(),
        ];

        foreach (self::BATCH_MODES as $mode) {
            $pending = $this->storageScheduler->getPendingBatchSiteIds($mode);

            if (empty($pending)) {
                if ($this->dueEvents->has($batchHooks[$mode])) {
                    $activity['waiting'][] = $this->getBatchStartRow($kind, $mode);
                }
                continue;
            }

            $handled = array_merge($handled, $pending);
            if ($this->storageScheduler->isSiteRunMarkedRunning((int)$pending[0])) {
                $activity['running'][] = $this->getSiteRow($kind, $mode, (int)$pending[0]);
                array_shift($pending);
            }
            if (!empty($pending)) {
                $activity['waiting'][] = $this->getBatchQueueRow($kind, $mode, $pending);
            }
        }

        foreach ($openRunSiteIds as $siteId) {
            if (!in_array($siteId, $handled, true) && $this->storageScheduler->isSiteRunMarkedRunning($siteId)) {
                $activity['running'][] = $this->getSiteRow($kind, $this->storageScheduler->getSiteAssignmentMode($siteId), $siteId);
                $handled[] = $siteId;
            }
        }

        foreach ($this->dueEvents->getArgs($this->config->getStorageAnalysisHook()) as $args) {
            $siteId = (int)($args[0] ?? 0);

            if ($siteId <= 0 || (string)($args[1] ?? '') !== 'scheduled' || in_array($siteId, $handled, true)
                || $this->storageScheduler->isSiteRunMarkedRunning($siteId)) {
                continue;
            }

            $activity['waiting'][] = $this->getSiteRow($kind, 'site', $siteId);
            $handled[] = $siteId;
        }
    }

    /** @param array<int, int> $openRunSiteIds */
    protected function addShortcodeAnalyses(array &$activity, array $openRunSiteIds): void {
        $kind = __('Shortcode and block analysis', 'rrze-multisite-manager');
        $this->kindTabs[$kind] = 'shortcode-block';
        $this->kindGroups[$kind] = 'shortcode';
        $batchHook = $this->config->getShortcodeBlockAnalysisBatchHook();
        $handled = [];
        $mode = '';
        $pending = [];
        $siteId = 0;

        foreach (self::BATCH_MODES as $mode) {
            $pending = $this->shortcodeScheduler->getPendingBatchSiteIds($mode);

            if (empty($pending)) {
                if ($this->dueEvents->hasWithFirstArg($batchHook, $mode)) {
                    $activity['waiting'][] = $this->getBatchStartRow($kind, $mode);
                }
                continue;
            }

            $handled = array_merge($handled, $pending);
            if ($this->shortcodeScheduler->isSiteAnalysisRunning((int)$pending[0])) {
                $activity['running'][] = $this->getSiteRow($kind, $mode, (int)$pending[0]);
                array_shift($pending);
            }
            if (!empty($pending)) {
                $activity['waiting'][] = $this->getBatchQueueRow($kind, $mode, $pending);
            }
        }

        foreach ($openRunSiteIds as $siteId) {
            if (!in_array($siteId, $handled, true) && $this->shortcodeScheduler->isSiteAnalysisRunning($siteId)) {
                $activity['running'][] = $this->getSiteRow($kind, $this->shortcodeScheduler->getSiteAssignmentMode($siteId), $siteId);
            }
        }
    }

    /**
     * Websites with an open, unexpired run in the central runs table.
     *
     * @return array{storage: array<int, int>, shortcode: array<int, int>}
     */
    protected function getOpenRunSiteIds(): array {
        global $wpdb;

        $result = ['storage' => [], 'shortcode' => []];
        $rows = [];
        $row = [];
        $type = '';
        $table = (new AnalysisStore())->table('runs');
        $slots = array_merge(self::STORAGE_SLOTS, [self::SHORTCODE_SLOT]);
        $placeholders = implode(', ', array_fill(0, count($slots), '%s'));

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Plugin-owned central table from the AnalysisStore allowlist; values are prepared; the state must not be object-cached.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT DISTINCT blog_id, slot FROM $table WHERE network_id = %d AND status = 'running' AND expires_at > %d AND slot IN ($placeholders)",
            array_merge([(int)get_current_network_id(), time()], $slots)
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

        if ($wpdb->last_error || !is_array($rows)) {
            return $result;
        }

        foreach ($rows as $row) {
            $type = (string)($row['slot'] ?? '') === self::SHORTCODE_SLOT ? 'shortcode' : 'storage';
            $result[$type][] = (int)($row['blog_id'] ?? 0);
        }

        $result['storage'] = array_values(array_unique(array_filter($result['storage'])));
        $result['shortcode'] = array_values(array_unique(array_filter($result['shortcode'])));

        return $result;
    }

    /** @return array<string, string> */
    protected function getSiteRow(string $kind, string $mode, int $siteId): array {
        return [
            'kind' => $kind,
            'kind_url' => $this->getKindUrl($kind),
            'group' => $this->getGroup($kind, $mode),
            'detail' => $this->getModeLabel($mode),
            'target' => $this->getSiteName($siteId),
            'target_url' => (string)get_home_url($siteId, '/'),
        ];
    }

    /**
     * One row for the websites of a shared batch that are still waiting.
     *
     * @param array<int, int> $siteIds
     * @return array<string, string>
     */
    protected function getBatchQueueRow(string $kind, string $mode, array $siteIds): array {
        $count = count($siteIds);
        /* translators: 1: number of websites waiting in a shared batch, 2: name of the next website. */
        $target = _n('%1$s website, next: %2$s', '%1$s websites, next: %2$s', $count, 'rrze-multisite-manager');

        return [
            'kind' => $kind,
            'kind_url' => $this->getKindUrl($kind),
            'group' => $this->getGroup($kind, $mode),
            'detail' => $this->getModeLabel($mode),
            'target' => sprintf($target, number_format_i18n($count), $this->getSiteName((int)$siteIds[0])),
            'target_url' => '',
        ];
    }

    /** @return array<string, string> */
    protected function getBatchStartRow(string $kind, string $mode): array {
        return [
            'kind' => $kind,
            'kind_url' => $this->getKindUrl($kind),
            'group' => $this->getGroup($kind, $mode),
            'detail' => $this->getModeLabel($mode),
            'target' => __('Start of the shared batch', 'rrze-multisite-manager'),
            'target_url' => '',
        ];
    }

    /** Monitoring tab of the storage or the shortcode/block analyses. */
    protected function getKindUrl(string $kind): string {
        return ProcessActivityService::getMonitoringTabUrl($this->config, $this->kindTabs[$kind] ?? '');
    }

    /** Capacity group of a row: "storage-batch", "storage-site", "shortcode-batch" or "shortcode-site". */
    protected function getGroup(string $kind, string $mode): string {
        return ($this->kindGroups[$kind] ?? '') . (in_array($mode, self::BATCH_MODES, true) ? '-batch' : '-site');
    }

    protected function getModeLabel(string $mode): string {
        $labels = [
            'small-batch' => __('Small shared batch', 'rrze-multisite-manager'),
            'medium-batch' => __('Medium shared batch', 'rrze-multisite-manager'),
            'large-batch' => __('Large shared batch', 'rrze-multisite-manager'),
            'site' => __('Individual schedule', 'rrze-multisite-manager'),
        ];

        return $labels[$mode] ?? '';
    }

    protected function getSiteName(int $siteId): string {
        $site = get_blog_details($siteId);
        $name = '';

        if (!$site) {
            /* translators: %d: website ID. */
            return sprintf(__('Website %d', 'rrze-multisite-manager'), $siteId);
        }

        $name = trim((string)$site->blogname);

        return $name !== '' ? $name : untrailingslashit((string)$site->domain . (string)$site->path);
    }
}
