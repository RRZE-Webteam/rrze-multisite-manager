<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Plugin;
use RRZE\MultisiteManager\ShortcodeBlockAnalysisSchedulerService;

defined('ABSPATH') || exit;

class ShortcodeBlockMonitoringWidget extends Widgets {
    protected ShortcodeBlockAnalysisSchedulerService $scheduler;

    public function __construct(Plugin $plugin, Config $config, ShortcodeBlockAnalysisSchedulerService $scheduler) {
        parent::__construct($plugin, $config);
        $this->scheduler = $scheduler;
    }

    public function getId(): string {
        return 'shortcode_block_monitoring';
    }

    public function getContentType(): string {
        return 'chart';
    }

    public function getTitle(): string {
        return __('Monitoring shortcodes and blocks', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Distribution of active websites by their shortcode and block analysis schedule.', 'rrze-multisite-manager');
    }

    /** Chart widgets are 33 % wide by default in every view (user decision 11.12.2026). */
    public function getDefaultWidth(): string {
        return 'third';
    }

    public function getAvailableWidths(): array {
        return ['full', 'half', 'third'];
    }

    protected function getTemplateName(): string {
        return 'monitoring-analysis-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $counts = $this->scheduler->getActiveSiteAssignmentCounts();

        return [
            'items' => [
                [
                    'label' => __('Individual schedule', 'rrze-multisite-manager'),
                    'value' => $counts['site'],
                    'accent' => 'warning',
                ],
                [
                    'label' => __('Small shared batch', 'rrze-multisite-manager'),
                    'value' => $counts['small-batch'],
                    'accent' => 'info',
                ],
                [
                    'label' => __('Medium shared batch', 'rrze-multisite-manager'),
                    'value' => $counts['medium-batch'],
                    'accent' => 'info',
                ],
                [
                    'label' => __('Large shared batch', 'rrze-multisite-manager'),
                    'value' => $counts['large-batch'],
                    'accent' => 'info',
                ],
                [
                    'label' => __('No scheduled shortcode or block analysis', 'rrze-multisite-manager'),
                    'value' => $counts['unassigned'],
                    'accent' => 'danger',
                ],
            ],
            'empty_message' => __('No active websites available.', 'rrze-multisite-manager'),
            'center_title' => __('Active websites', 'rrze-multisite-manager'),
            'center_value' => (string)array_sum($counts),
        ];
    }
}
