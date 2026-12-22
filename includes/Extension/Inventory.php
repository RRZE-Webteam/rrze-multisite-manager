<?php

namespace RRZE\MultisiteManager\Extension;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\LoggingService;
use RRZE\MultisiteManager\Metrics\DashboardMetricsHistoryStore;
use RRZE\MultisiteManager\MetricsService;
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
    // Dashboard figures of this request (getDashboardFigures()).
    private static bool $figuresRead = false;
    private static ?array $figures = null;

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

    /**
     * Key figures and website states as the widgets "Key figures" and
     * "Status der Websites" show them (since 1.4.0): the data of the last
     * dashboard run, updated from the current snapshots and website flags
     * like on the dashboard (MetricsService::getDashboardData(); read once
     * per request). null before the first complete run. Keys: sites_total, sites_active, users_total, super_admins, plugins_total,
     * plugins_network_active, themes_total, themes_network_enabled,
     * storage_used_bytes, storage_volume_bytes, storage_capacity_bytes
     * (int or null), site_status and operational_status (state key =>
     * number of websites, keys of Config::EXTENSION_STATUS_KEY_CLASSES).
     *
     * @return array<string, mixed>|null
     */
    public function getDashboardFigures(): ?array {
        $data = [];

        if (self::$figuresRead) {
            return self::$figures;
        }

        try {
            $data = (array)(new MetricsService(null, $this->config))->getDashboardData();
        } catch (\Throwable $error) {
            LoggingService::error('RRZE-MSM: Extension inventory could not read the dashboard figures', ['message' => $error->getMessage()]);
            return null;
        }

        self::$figuresRead = true;
        self::$figures = is_array($data['summary'] ?? null) && $data['summary'] !== [] ? $this->normalizeFigures($data) : null;

        return self::$figures;
    }

    private function getUsageService(): PluginThemeUsageMetricsService {
        return new PluginThemeUsageMetricsService(null, $this->config);
    }

    /** @return array<string, mixed> */
    private function normalizeFigures(array $data): array {
        $summary = (array)$data['summary'];
        $storage = is_array($data['network_storage_usage'] ?? null) ? $data['network_storage_usage'] : [];

        return [
            'sites_total' => self::count($summary, 'total_sites'),
            'sites_active' => self::count($summary, 'active_sites'),
            'users_total' => self::count($summary, 'total_users'),
            'super_admins' => self::count($summary, 'super_admins'),
            'plugins_total' => self::count($summary, 'total_plugins'),
            'plugins_network_active' => self::count($summary, 'network_active_plugins'),
            'themes_total' => self::count($summary, 'total_themes'),
            'themes_network_enabled' => self::count($summary, 'network_enabled_themes'),
            'storage_used_bytes' => self::count($storage, 'total_used_bytes'),
            'storage_volume_bytes' => self::count($storage, 'volume_total_bytes'),
            'storage_capacity_bytes' => self::count($storage, 'capacity_bytes'),
            'site_status' => self::distribution((array)($data['status_distribution'] ?? []), ['active_public', 'active_private', 'archived', 'blocked', 'deleted']),
            'operational_status' => self::distribution((array)($data['operational_status_distribution'] ?? []), ['automatic', 'technically_reachable', 'provisioning', 'dns_missing', 'technically_unreachable', 'out_of_service']),
        ];
    }

    private static function count(array $values, string $key): ?int {
        return is_numeric($values[$key] ?? null) ? max(0, (int)$values[$key]) : null;
    }

    /**
     * Number of websites per state key; every key of $keys is present
     * (0 if missing).
     *
     * @return array<string, int>
     */
    private static function distribution(array $rows, array $keys): array {
        $counts = array_fill_keys($keys, 0);
        $row = null;
        $key = '';

        foreach ($rows as $row) {
            $key = is_array($row) ? (string)($row['status_key'] ?? '') : '';

            if (isset($counts[$key])) {
                $counts[$key] = max(0, (int)($row['value'] ?? 0));
            }
        }

        return $counts;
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
