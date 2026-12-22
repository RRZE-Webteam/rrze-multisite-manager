<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * Draws the ring chart of the MSM widgets (Widgets::renderPieChart()) for
 * the extension interface (Api::renderPieChart(), since 1.8.0), so
 * extension widgets get the same chart without a widget frame. Not a
 * widget: it is never registered and never rendered as one; the plugin
 * instance is not needed for the chart and therefore not set.
 */
final class PieChartRenderer extends Widgets {
    public function __construct(Config $config) {
        $this->config = $config;
    }

    /**
     * Ring chart with legend; slices without value are left out. $websiteCounts:
     * values are numbers of websites ("12 websites" in legend and centre).
     */
    public function renderChart(array $items, string $emptyMessage, bool $websiteCounts): string {
        return $this->renderPieChart($items, $emptyMessage, ['aggregate_small_items' => false, 'website_counts' => $websiteCounts]);
    }

    public function getId(): string {
        return 'extension_pie_chart';
    }

    public function getTitle(): string {
        return '';
    }

    public function getDescription(): string {
        return '';
    }

    protected function getTemplateName(): string {
        return '';
    }

    protected function getTemplateData(array $dashboardData): array {
        return [];
    }
}
