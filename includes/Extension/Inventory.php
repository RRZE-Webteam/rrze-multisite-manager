<?php

namespace RRZE\MultisiteManager\Extension;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\LoggingService;
use RRZE\MultisiteManager\Metrics\DashboardMetricsHistoryStore;
use RRZE\MultisiteManager\Metrics\PluginThemeUsageMetricsService;

defined('ABSPATH') || exit;

/**
 * Read-only view of the inventory the MSM collects: website snapshots,
 * network history and the plugin/theme usage index. The data is as current
 * as the last dashboard and usage runs; nothing is computed on request.
 * If the data cannot be read, the methods return empty values and log an
 * error.
 */
final class Inventory {
    private Config $config;

    public function __construct(Config $config) {
        $this->config = $config;
    }

    /**
     * Current snapshot of every website, keyed by site ID, with the fields of
     * Config::EXTENSION_SITE_FIELDS (sizes in bytes; null if not measured).
     *
     * @return array<int, array<string, int|string|null>>
     */
    public function getSites(): array {
        $sites = [];
        $siteId = 0;
        $row = [];

        try {
            foreach ((new DashboardMetricsHistoryStore())->getCurrentSnapshots() as $siteId => $row) {
                if ((int)$siteId > 0) {
                    $sites[(int)$siteId] = $this->normalizeSite((int)$siteId, (array)$row);
                }
            }
        } catch (\Throwable $error) {
            LoggingService::error('RRZE-MSM: Extension inventory could not read the website snapshots', ['message' => $error->getMessage()]);
            return [];
        }

        return $sites;
    }

    /**
     * Current network totals (websites per status, bytes, plugin and theme
     * count); null before the first dashboard run.
     *
     * @return array<string, int|null>|null
     */
    public function getNetworkSnapshot(): ?array {
        try {
            return (new DashboardMetricsHistoryStore())->getCurrentNetworkSnapshot();
        } catch (\Throwable $error) {
            LoggingService::error('RRZE-MSM: Extension inventory could not read the network snapshot', ['message' => $error->getMessage()]);
            return null;
        }
    }

    /**
     * Statistic rows of the network, oldest first, at most $limit
     * (capped at Config::EXTENSION_HISTORY_MAX_ROWS).
     *
     * @return array<int, array<string, int|null>>
     */
    public function getNetworkHistory(int $limit): array {
        try {
            return (new DashboardMetricsHistoryStore())->getNetworkStatistics(min(max(1, $limit), Config::EXTENSION_HISTORY_MAX_ROWS));
        } catch (\Throwable $error) {
            LoggingService::error('RRZE-MSM: Extension inventory could not read the network history', ['message' => $error->getMessage()]);
            return [];
        }
    }

    /**
     * Number of websites per plugin file that use the plugin; empty until
     * the first complete usage run.
     *
     * @return array<string, int>
     */
    public function getPluginUsage(): array {
        return $this->getUsageService()->getPluginCounts();
    }

    /** @return array<string, int> websites per theme stylesheet */
    public function getThemeUsage(): array {
        return $this->getUsageService()->getThemeCounts();
    }

    /** @return array<int, int> IDs of the websites that use the plugin */
    public function getPluginSiteIds(string $pluginFile): array {
        return $this->getUsageService()->getPluginSiteIds($pluginFile);
    }

    /** @return array<int, int> IDs of the websites that use the theme */
    public function getThemeSiteIds(string $stylesheet): array {
        return $this->getUsageService()->getThemeSiteIds($stylesheet);
    }

    private function getUsageService(): PluginThemeUsageMetricsService {
        return new PluginThemeUsageMetricsService(null, $this->config);
    }

    /** @return array<string, int|string|null> */
    private function normalizeSite(int $siteId, array $row): array {
        $site = ['site_id' => $siteId];
        $field = '';
        $value = null;

        foreach (Config::EXTENSION_SITE_FIELDS as $field) {
            $value = $row[$field] ?? null;

            if ($field === 'site_status') {
                $site[$field] = (string)$value;
            } else {
                $site[$field] = $value === null ? null : (int)$value;
            }
        }

        return $site;
    }
}
