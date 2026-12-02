<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

class SummaryWidget extends Widgets {
    public function getId(): string {
        return 'summary';
    }

    public function getTitle(): string {
        return __('Key figures', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('A quick overview for this multisite.', 'rrze-multisite-manager');
    }

    public function getWidth(): int {
        return 12;
    }

    protected function getTemplateName(): string {
        return 'summary-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $summary = $dashboardData['summary'] ?? [];

        return [
            'cards' => [
                [
                    'label' => __('Sites', 'rrze-multisite-manager'),
                    'value' => $summary['total_sites'] ?? 0,
                    'detail' => sprintf(
                        /* translators: %d: number of active sites. */
                        __('of which %d active', 'rrze-multisite-manager'),
                        (int)($summary['active_sites'] ?? 0)
                    ),
                    'accent' => 'neutral',
                ],
                [
                    'label' => __('Users', 'rrze-multisite-manager'),
                    'value' => $summary['total_users'] ?? 0,
                    'detail' => sprintf(
                        /* translators: %d: number of super administrators. */
                        __('of which %d super admins', 'rrze-multisite-manager'),
                        (int)($summary['super_admins'] ?? 0)
                    ),
                    'accent' => 'positive',
                ],
                [
                    'label' => __('Plugins', 'rrze-multisite-manager'),
                    'value' => $summary['total_plugins'] ?? 0,
                    'detail' => sprintf(
                        /* translators: %d: number of network-active plugins. */
                        __('of which %d are network-active', 'rrze-multisite-manager'),
                        (int)($summary['network_active_plugins'] ?? 0)
                    ),
                    'accent' => 'neutral',
                ],
                [
                    'label' => __('Themes', 'rrze-multisite-manager'),
                    'value' => $summary['total_themes'] ?? 0,
                    'detail' => sprintf(
                        /* translators: %d: number of network-enabled themes. */
                        __('of which %d are network-enabled', 'rrze-multisite-manager'),
                        (int)($summary['network_enabled_themes'] ?? 0)
                    ),
                    'accent' => 'warning',
                ],
                [
                    'label' => __('Storage usage', 'rrze-multisite-manager'),
                    'value' => $this->getStorageValue($this->getStorageUsage($dashboardData)),
                    'detail' => $this->getStorageDetail($this->getStorageUsage($dashboardData)),
                    'accent' => 'info',
                ],
            ],
        ];
    }

    /**
     * Storage values of the network (NetworkStorageUsageWidget uses the same
     * data). Cached payloads of older versions carried copies in the summary;
     * they are read only if network_storage_usage is missing.
     *
     * @param array<string, mixed> $dashboardData
     * @return array<string, mixed>
     */
    protected function getStorageUsage(array $dashboardData): array {
        $storage = is_array($dashboardData['network_storage_usage'] ?? null) ? $dashboardData['network_storage_usage'] : [];
        $summary = is_array($dashboardData['summary'] ?? null) ? $dashboardData['summary'] : [];

        if ($storage !== [] || !isset($summary['total_storage_used_bytes'])) {
            return $storage;
        }

        return [
            'total_used_bytes' => (int)$summary['total_storage_used_bytes'],
            'capacity_label' => (string)($summary['total_storage_max_label'] ?? ''),
            'site_quota_label' => (string)($summary['site_storage_quota_label'] ?? ''),
            'volume_total_label' => (string)($summary['storage_volume_total_label'] ?? ''),
            'has_unlimited_site' => !empty($summary['has_unlimited_storage_site']),
        ];
    }

    /** @param array<string, mixed> $storage */
    protected function getStorageValue(array $storage): string {
        return size_format(max(0, (int)($storage['total_used_bytes'] ?? 0)));
    }

    /**
     * Small line below the storage value: the size of the storage volume that
     * holds the upload directories, not the sum of the website quotas, which
     * can exceed it. Without a volume size (PHP cannot determine it, or data
     * of an older version) the capacity is shown.
     *
     * @param array<string, mixed> $storage
     */
    protected function getStorageDetail(array $storage): string {
        $volumeLabel = (string)($storage['volume_total_label'] ?? '');
        $quotaLabel = (string)($storage['site_quota_label'] ?? '');
        $maxLabel = $volumeLabel !== ''
            ? $volumeLabel
            : (string)($storage['capacity_label'] ?? $storage['total_max_label'] ?? '');

        if ($volumeLabel === '' && !empty($storage['has_unlimited_site'])) {
            return __('at least one site is unlimited', 'rrze-multisite-manager');
        }

        if ($quotaLabel !== '') {
            return sprintf(
                /* translators: 1: total maximum storage label, 2: storage quota per website. */
                __('of %1$s, quota per website %2$s', 'rrze-multisite-manager'),
                $maxLabel,
                $quotaLabel
            );
        }

        return sprintf(
            /* translators: %s: total maximum storage label. */
            __('of %s', 'rrze-multisite-manager'),
            $maxLabel
        );
    }
}
