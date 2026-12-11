<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

class ThemeUsageWidget extends Widgets {
    public function getId(): string {
        return 'theme_usage';
    }

    public function getContentType(): string {
        return 'chart';
    }

    public function getTitle(): string {
        return __('Theme usage', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Distribution of themes currently used on sites.', 'rrze-multisite-manager');
    }

    /** Chart widgets are 33 % wide by default in every view (user decision 11.12.2026). */
    public function getDefaultWidth(): string {
        return 'third';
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
