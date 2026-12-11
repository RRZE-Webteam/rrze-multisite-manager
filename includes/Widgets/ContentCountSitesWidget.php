<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

/**
 * Ranked bars of the websites with the most items of one content type
 * (pages or posts), from the content counts of the site overview that the
 * dashboard metric run records per website.
 */
abstract class ContentCountSitesWidget extends RankedSitesWidget {
    /** Key in content_counts of the site overview, e.g. "pages". */
    abstract protected function getContentKey(): string;

    protected function getSiteValues(array $dashboardData): array {
        $values = [];
        $site = [];
        $key = $this->getContentKey();

        foreach ((array)($dashboardData['site_overview'] ?? []) as $site) {
            if (!is_array($site) || (int)($site['id'] ?? 0) <= 0 || !is_array($site['content_counts'] ?? null)) {
                continue;
            }

            $values[(int)$site['id']] = max(0, (int)($site['content_counts'][$key] ?? 0));
        }

        return $values;
    }

    protected function formatValue(int $value): string {
        return (string)number_format_i18n($value);
    }
}
