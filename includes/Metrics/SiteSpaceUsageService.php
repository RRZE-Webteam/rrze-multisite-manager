<?php

namespace RRZE\MultisiteManager\Metrics;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * Determines the storage space a website uses, in this order:
 *
 * 1. The last completed storage analysis of this plugin (actual bytes of the
 *    upload directory), but only while the website is still assigned to the
 *    scheduled storage analysis. It is a real measurement and costs nothing
 *    here. The result of a website removed from the analysis is ignored,
 *    because it is no longer kept up to date.
 * 2. The value WordPress itself counts (get_space_used(): size of the upload
 *    directory): filter pre_get_space_used, then the transient
 *    "dirsize_cache", which WordPress clears whenever a file is uploaded or
 *    deleted. If the cache is missing, the value is recalculated with
 *    WordPress' own get_dirsize(), which also refills the cache.
 *
 * The recalculation is bounded by a time limit per website and is only meant
 * for background runs such as the dashboard metric batch.
 */
class SiteSpaceUsageService {
    protected StorageAnalysisResultService $storageAnalysisResults;
    /** @var callable(int): bool|null */
    protected $isStorageAnalysisAssigned;

    /**
     * @param callable(int): bool|null $isStorageAnalysisAssigned Tells whether
     *        a website is currently assigned to the scheduled storage analysis.
     *        Without it, no analysis value is used.
     */
    public function __construct(?StorageAnalysisResultService $storageAnalysisResults = null, ?callable $isStorageAnalysisAssigned = null) {
        $this->storageAnalysisResults = $storageAnalysisResults ?? new StorageAnalysisResultService();
        $this->isStorageAnalysisAssigned = $isStorageAnalysisAssigned;
    }

    /**
     * Returns the used storage in bytes, or null if it cannot be determined
     * within the time limit.
     */
    public function getSiteSpaceUsedBytes(int $siteId, float $timeLimitSeconds = Config::SITE_SPACE_USAGE_TIME_LIMIT_SECONDS): ?int {
        $usedBytes = null;

        if ($siteId <= 0) {
            return null;
        }

        $usedBytes = $this->getStorageAnalysisBytes($siteId);

        if ($usedBytes !== null) {
            return $usedBytes;
        }

        switch_to_blog($siteId);

        try {
            $usedBytes = $this->getCurrentSiteSpaceUsedBytes($timeLimitSeconds);
        } finally {
            restore_current_blog();
        }

        return $usedBytes;
    }

    /**
     * Only a completed analysis (generated_at set) with a measured size counts,
     * as in StorageUsageService, and only while the website is assigned to
     * the analysis. The cheap result check runs first; the assignment check
     * reads the Cron schedule and is only needed if a result exists.
     */
    protected function getStorageAnalysisBytes(int $siteId): ?int {
        $meta = $this->storageAnalysisResults->getMeta($siteId);

        if (empty($meta['generated_at']) || !isset($meta['actual_bytes']) || !is_numeric($meta['actual_bytes'])) {
            return null;
        }

        if ($this->isStorageAnalysisAssigned === null || !call_user_func($this->isStorageAnalysisAssigned, $siteId)) {
            return null;
        }

        return max(0, (int)$meta['actual_bytes']);
    }

    protected function getCurrentSiteSpaceUsedBytes(float $timeLimitSeconds): ?int {
        $filteredMegabytes = apply_filters('pre_get_space_used', false); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- same WordPress core filter as get_space_used().
        $uploads = [];
        $baseDir = '';
        $cachedBytes = null;
        $bytes = null;

        // Same filter as get_space_used(): a network may supply its own value.
        if ($filteredMegabytes !== false && is_numeric($filteredMegabytes)) {
            return max(0, (int)round((float)$filteredMegabytes * MB_IN_BYTES));
        }

        $uploads = wp_upload_dir(null, false);
        $baseDir = untrailingslashit((string)($uploads['basedir'] ?? ''));

        if ($baseDir === '') {
            return null;
        }

        $cachedBytes = $this->getCachedDirectorySize($baseDir);

        if ($cachedBytes !== null) {
            return $cachedBytes;
        }

        if (!is_dir($baseDir)) {
            // WordPress counts a missing upload directory as 0 bytes.
            return 0;
        }

        if (!function_exists('get_dirsize')) {
            return null;
        }

        $bytes = get_dirsize($baseDir, $this->getMaxExecutionTime($timeLimitSeconds));

        if ($bytes === false || $bytes === null || !is_numeric($bytes)) {
            return null;
        }

        return max(0, (int)$bytes);
    }

    protected function getCachedDirectorySize(string $baseDir): ?int {
        $directoryCache = get_transient('dirsize_cache');

        if (!is_array($directoryCache) || !isset($directoryCache[$baseDir]) || !is_numeric($directoryCache[$baseDir])) {
            return null;
        }

        return max(0, (int)$directoryCache[$baseDir]);
    }

    /**
     * recurse_dirsize() compares its limit with the time elapsed since
     * WP_START_TIMESTAMP, not since the call. In a long-running Cron process
     * the limit therefore has to include the time already spent.
     */
    protected function getMaxExecutionTime(float $timeLimitSeconds): int {
        $elapsedSeconds = 0.0;

        if (defined('WP_START_TIMESTAMP')) {
            $elapsedSeconds = max(0.0, microtime(true) - (float)WP_START_TIMESTAMP);
        }

        return max(1, (int)ceil($elapsedSeconds + max(1.0, $timeLimitSeconds)));
    }
}
