<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

/**
 * Ranked bars of the websites with the most storage used in their upload
 * directory: the same per-website value as the network storage chart
 * (storage analysis value, otherwise the value counted by WordPress).
 */
class TopStorageSitesWidget extends RankedSitesWidget {
    public function getId(): string {
        return 'top_storage_sites';
    }

    public function getTitle(): string {
        return __('Websites with the most storage', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('The websites whose upload directories use the most storage space: storage analysis value where available, otherwise the value counted by WordPress.', 'rrze-multisite-manager');
    }

    protected function getSiteValues(array $dashboardData): array {
        $storageUsage = is_array($dashboardData['network_storage_usage'] ?? null) ? $dashboardData['network_storage_usage'] : [];
        $values = [];
        $item = [];

        foreach ((array)($storageUsage['items'] ?? []) as $item) {
            if (is_array($item) && (int)($item['site_id'] ?? 0) > 0 && (int)($item['value'] ?? 0) > 0) {
                $values[(int)$item['site_id']] = (int)$item['value'];
            }
        }

        return $values;
    }

    protected function formatValue(int $value): string {
        return (string)size_format($value);
    }

    protected function getEmptyMessage(): string {
        return __('No storage usage data available.', 'rrze-multisite-manager');
    }
}
