<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

class InactiveThemesWidget extends Widgets {
    public function getId(): string {
        return 'inactive_themes';
    }

    public function getContentType(): string {
        return 'table';
    }

    public function getTitle(): string {
        return __('Inactive themes', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Installed themes that are not used on any website in the network.', 'rrze-multisite-manager');
    }

    public function getAvailableWidths(): array {
        return ['full', 'half', 'third'];
    }

    protected function getTemplateName(): string {
        return 'inactive-themes-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $themes = is_array($dashboardData['themes'] ?? null) ? $dashboardData['themes'] : [];
        $items = array_values(array_filter($themes, [self::class, 'isUnused']));
        $index = 0;
        $item = [];

        // The theme name links to the theme details page.
        foreach ($items as $index => $item) {
            $items[$index]['details_url'] = is_array($item) && trim((string)($item['stylesheet'] ?? '')) !== ''
                ? $this->getThemeDetailsPageUrl((string)$item['stylesheet'])
                : '';
        }

        return [
            'items' => $items,
        ];
    }

    /** Installed theme used by no website. */
    public static function isUnused(mixed $theme): bool {
        return is_array($theme) && (int)($theme['site_count'] ?? 0) === 0;
    }
}
