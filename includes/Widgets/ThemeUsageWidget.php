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
        $themes = is_array($dashboardData['themes'] ?? null) ? $dashboardData['themes'] : [];

        return [
            'items' => $this->formatWebsiteUsageItems($this->buildUsageItems($themes)),
            'empty_message' => __('No theme usage data available.', 'rrze-multisite-manager'),
        ];
    }

    /** One slice per theme in use, largest first; colours by position. */
    protected function buildUsageItems(array $themes): array {
        $items = [];
        $theme = [];
        $count = 0;

        foreach ($themes as $theme) {
            $count = is_array($theme) ? (int)($theme['site_count'] ?? 0) : 0;

            if ($count > 0) {
                $items[] = [
                    'label' => (string)($theme['name'] ?? ''),
                    'value' => $count,
                    'accent' => 'category',
                ];
            }
        }

        usort($items, [self::class, 'compareUsageItems']);

        return $items;
    }

    public static function compareUsageItems(array $left, array $right): int {
        if ((int)$left['value'] === (int)$right['value']) {
            return strcmp((string)$left['label'], (string)$right['label']);
        }

        return (int)$right['value'] <=> (int)$left['value'];
    }
}
