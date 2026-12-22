<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Presentation\StackedBarChart;

defined('ABSPATH') || exit;

/**
 * Stacked bars (design system StackedBarChart, Presentation\StackedBarChart;
 * before 22.12.2026 a SegmentedBar that showed only the total) of the
 * websites with the most content: pages, posts and media files
 * (attachments) per website, from the content counts of the site overview.
 * The ranking and the bar length follow the sum of the three types; each
 * bar is split into the three types in fixed order and colour
 * (Config::CONTENT_TYPE_CHART_COLORS). Values in segments where they fit,
 * tooltip per segment, table behind the toggle "Chart / Table".
 */
class TopContentSitesWidget extends RankedSitesWidget {
    public function getId(): string {
        return 'top_content_sites';
    }

    public function getTitle(): string {
        return __('Websites with the most content', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('The websites with the most pages, posts and media files together (all statuses except trash), as counted in the last metric run. Each bar shows the three types.', 'rrze-multisite-manager');
    }

    protected function getTemplateName(): string {
        return 'stacked-sites-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $sites = $this->getSites($dashboardData);

        return [
            'chart_html' => (new StackedBarChart())->render(
                $this->getSeries(),
                $this->stackedRows($this->buildRows($this->getSiteValues($dashboardData), $sites), $sites),
                $this->getTitle()
            ),
            'empty_message' => $this->getEmptyMessage(),
        ];
    }

    /** Names of the content types, in the fixed order of the segments. */
    protected function getTypeLabels(): array {
        return [
            'pages' => __('Pages', 'rrze-multisite-manager'),
            'posts' => __('Posts', 'rrze-multisite-manager'),
            'media' => __('Media', 'rrze-multisite-manager'),
        ];
    }

    /** @return array<int, array<string, string>> series of the stacked bars */
    protected function getSeries(): array {
        $series = [];
        $type = '';
        $label = '';

        foreach ($this->getTypeLabels() as $type => $label) {
            $series[] = [
                'key' => $type,
                'label' => $label,
                'color' => (string)Config::CONTENT_TYPE_CHART_COLORS[$type]['light'],
                'color_dark' => (string)Config::CONTENT_TYPE_CHART_COLORS[$type]['dark'],
            ];
        }

        return $series;
    }

    /** Sum of pages, posts and media per website. */
    protected function getSiteValues(array $dashboardData): array {
        $values = [];
        $site = [];
        $type = '';

        foreach ((array)($dashboardData['site_overview'] ?? []) as $site) {
            if (!is_array($site) || (int)($site['id'] ?? 0) <= 0 || !is_array($site['content_counts'] ?? null)) {
                continue;
            }

            $values[(int)$site['id']] = 0;

            foreach (array_keys($this->getTypeLabels()) as $type) {
                $values[(int)$site['id']] += max(0, (int)($site['content_counts'][$type] ?? 0));
            }
        }

        return $values;
    }

    /**
     * Rows of the stacked bars: name, link, total and the count of every
     * content type (also 0: the table shows it; the chart draws no segment).
     *
     * @param array<int, array<string, mixed>> $rows from buildRows()
     * @param array<int, array<string, mixed>> $sites
     * @return array<int, array<string, mixed>>
     */
    public function stackedRows(array $rows, array $sites): array {
        $result = [];
        $row = [];
        $type = '';
        $count = 0;
        $values = [];

        foreach ($rows as $row) {
            $values = [];

            foreach (array_keys($this->getTypeLabels()) as $type) {
                $count = max(0, (int)($sites[(int)$row['site_id']]['content_counts'][$type] ?? 0));
                $values[$type] = ['value' => $count, 'label' => (string)number_format_i18n($count)];
            }

            $result[] = [
                'label' => (string)$row['label'],
                'url' => (string)($row['url'] ?? ''),
                'total' => (int)$row['value'],
                'total_label' => (string)$row['value_label'],
                'values' => $values,
            ];
        }

        return $result;
    }

    protected function formatValue(int $value): string {
        return (string)number_format_i18n($value);
    }

    protected function getEmptyMessage(): string {
        return __('No website has content yet, or the metric run has not counted it yet.', 'rrze-multisite-manager');
    }
}
