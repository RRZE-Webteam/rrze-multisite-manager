<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

class ThemeUsageWidget extends Widgets {
    public function getId(): string {
        return 'theme_usage';
    }

    public function getTitle(): string {
        return $this->getChartTitle(__('Theme usage', 'rrze-multisite-manager'));
    }

    public function getDescription(): string {
        return __('Distribution of themes currently used on sites.', 'rrze-multisite-manager');
    }

    public function getAvailableWidths(): array {
        return ['full', 'half', 'third'];
    }

    protected function getTemplateName(): string {
        return 'theme-usage-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        return [
            'items' => $this->formatWebsiteUsageItems((array)($dashboardData['theme_usage'] ?? [])),
            'empty_message' => __('No theme usage data available.', 'rrze-multisite-manager'),
        ];
    }
}
