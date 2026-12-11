<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

class EditorUsageWidget extends Widgets {
    public function getId(): string {
        return 'editor_usage';
    }

    public function getContentType(): string {
        return 'chart';
    }

    public function getTitle(): string {
        return __('Editor usage', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Based on the default editor configured for each website in RRZE Settings.', 'rrze-multisite-manager');
    }

    /** Chart widgets are 33 % wide by default in every view (user decision 11.12.2026). */
    public function getDefaultWidth(): string {
        return 'third';
    }

    public function getAvailableWidths(): array {
        return ['full', 'half', 'third'];
    }

    protected function getTemplateName(): string {
        return 'editor-usage-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $networkSettings = get_site_option('rrze_settings', []);
        $networkSettings = is_array($networkSettings) || is_object($networkSettings)
            ? (array)$networkSettings
            : [];
        $writingSettings = $networkSettings['writing'] ?? [];
        $writingSettings = is_array($writingSettings) || is_object($writingSettings)
            ? (array)$writingSettings
            : [];

        return [
            'items' => $this->formatWebsiteUsageItems((array)($dashboardData['editor_usage'] ?? [])),
            'empty_message' => __('No editor data available.', 'rrze-multisite-manager'),
            'network_block_editor_enabled' => !empty($writingSettings['enable_block_editor']),
            'rrze_settings_writing_url' => network_admin_url('admin.php?page=rrze-settings-writing'),
        ];
    }
}
