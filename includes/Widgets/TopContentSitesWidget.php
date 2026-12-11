<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * Segmented bars (design system SegmentedBar, narrow form) of the websites
 * with the most content: pages, posts and media files (attachments) per
 * website, from the content counts of the site overview. The ranking and the
 * bar length follow the sum of the three types; each bar is split into the
 * three types in fixed order and colour (Config::CONTENT_TYPE_CHART_COLORS).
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
        return 'segmented-sites-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $sites = $this->getSites($dashboardData);

        return [
            'rows' => $this->addParts($this->buildRows($this->getSiteValues($dashboardData), $sites), $sites),
            'legend' => $this->getLegend(),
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

    /** @return array<int, array<string, string>> */
    protected function getLegend(): array {
        $legend = [];
        $type = '';
        $label = '';

        foreach ($this->getTypeLabels() as $type => $label) {
            $legend[] = [
                'label' => $label,
                'color' => (string)Config::CONTENT_TYPE_CHART_COLORS[$type]['light'],
                'color_dark' => (string)Config::CONTENT_TYPE_CHART_COLORS[$type]['dark'],
            ];
        }

        return $legend;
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
     * Segments per bar: one per content type with items, in fixed order, with
     * its count and share of the website's total. The accessible name of the
     * bar lists all three types.
     *
     * @param array<int, array<string, mixed>> $rows
     * @param array<int, array<string, mixed>> $sites
     * @return array<int, array<string, mixed>>
     */
    public function addParts(array $rows, array $sites): array {
        $index = 0;
        $row = [];
        $type = '';
        $label = '';
        $count = 0;
        $parts = [];
        $names = [];

        foreach ($rows as $index => $row) {
            $parts = [];
            $names = [];

            foreach ($this->getTypeLabels() as $type => $label) {
                $count = max(0, (int)($sites[(int)$row['site_id']]['content_counts'][$type] ?? 0));
                $names[] = $label . ' ' . number_format_i18n($count);

                if ($count === 0) {
                    continue;
                }

                $parts[] = [
                    'value' => $count,
                    'color' => (string)Config::CONTENT_TYPE_CHART_COLORS[$type]['light'],
                    'color_dark' => (string)Config::CONTENT_TYPE_CHART_COLORS[$type]['dark'],
                    'title' => sprintf(
                        /* translators: 1: content type, e.g. "Pages", 2: number of items, 3: share of the website's content in percent. */
                        __('%1$s: %2$s (%3$s %%)', 'rrze-multisite-manager'),
                        $label,
                        number_format_i18n($count),
                        number_format_i18n((int)round($count / max(1, (int)$row['value']) * 100))
                    ),
                ];
            }

            $rows[$index]['parts'] = $parts;
            $rows[$index]['aria_label'] = sprintf(
                /* translators: 1: website name, 2: list of content types with their counts, e.g. "Pages 12, Posts 3, Media 40". */
                __('%1$s: %2$s', 'rrze-multisite-manager'),
                (string)$row['label'],
                implode(', ', $names)
            );
        }

        return $rows;
    }

    protected function formatValue(int $value): string {
        return (string)number_format_i18n($value);
    }

    protected function getEmptyMessage(): string {
        return __('No website has content yet, or the metric run has not counted it yet.', 'rrze-multisite-manager');
    }
}
