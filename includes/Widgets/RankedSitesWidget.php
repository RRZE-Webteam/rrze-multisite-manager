<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Support\SiteUrlLabel;

defined('ABSPATH') || exit;

/**
 * Base of the ranked bar widgets (design system RankedBars): the websites
 * with the largest value of one measure as horizontal bars, largest on top,
 * the value at the end of the bar. The colour steps by the bar's share of the
 * largest value along the sequential scale of the design system
 * (Config::RANKED_BARS_SCALE). Only the top
 * Config::RANKED_SITES_LIMIT websites are shown; the rest is not combined
 * into an "Other" bar, because with hundreds of websites it would dwarf the
 * bars and the chart would no longer compare the largest websites.
 *
 * Subclasses read the value per website from the dashboard data.
 */
abstract class RankedSitesWidget extends Widgets {
    /**
     * Value per website ID; websites without a value are left out.
     *
     * @param array<string, mixed> $dashboardData
     * @return array<int, int>
     */
    abstract protected function getSiteValues(array $dashboardData): array;

    /** Value as shown at the end of the bar, e.g. "10 GB" or "1,234". */
    abstract protected function formatValue(int $value): string;

    abstract protected function getEmptyMessage(): string;

    public function getContentType(): string {
        return 'chart';
    }

    /** Chart widgets are 33 % wide by default in every view (user decision 11.12.2026). */
    public function getDefaultWidth(): string {
        return 'third';
    }

    public function getAvailableWidths(): array {
        return ['full', 'half', 'third'];
    }

    protected function getTemplateName(): string {
        return 'ranked-sites-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        return [
            'rows' => $this->buildRows($this->getSiteValues($dashboardData), $this->getSites($dashboardData)),
            'empty_message' => $this->getEmptyMessage(),
        ];
    }

    /**
     * Bars of the largest websites, largest first; equal values by name.
     * share is the length of the bar relative to the largest value.
     *
     * @param array<int, int> $values value per website ID
     * @param array<int, array<string, mixed>> $sites site overview entry per website ID
     * @return array<int, array<string, mixed>>
     */
    public function buildRows(array $values, array $sites): array {
        $rows = [];
        $siteId = 0;
        $value = 0;
        $max = 0;
        $index = 0;

        foreach ($values as $siteId => $value) {
            if ((int)$siteId <= 0 || (int)$value <= 0) {
                continue;
            }

            $rows[] = [
                'site_id' => (int)$siteId,
                'label' => $this->formatSiteLabel((string)($sites[$siteId]['url'] ?? ''), (string)($sites[$siteId]['name'] ?? '')),
                'value' => (int)$value,
            ];
        }

        usort($rows, [self::class, 'compareRows']);
        $rows = array_slice($rows, 0, max(1, (int)Config::RANKED_SITES_LIMIT));
        $max = $rows !== [] ? (int)$rows[0]['value'] : 0;

        foreach ($rows as $index => $row) {
            $rows[$index]['label'] = $rows[$index]['label'] !== '' ? $rows[$index]['label'] : sprintf(
                /* translators: %d: website ID. */
                __('Website %d', 'rrze-multisite-manager'),
                (int)$row['site_id']
            );
            $rows[$index]['value_label'] = $this->formatValue((int)$row['value']);
            $rows[$index]['share'] = $max > 0 ? round((int)$row['value'] / $max, 4) : 0.0;
            $rows[$index]['url'] = $this->getSiteLink((int)$row['site_id']);
            $rows[$index] += $this->getBarColors((float)$rows[$index]['share']);
        }

        return $rows;
    }

    /**
     * Colour step of a bar: the first step of Config::RANKED_BARS_SCALE whose
     * minimum share the bar reaches.
     *
     * @return array{color: string, color_dark: string}
     */
    protected function getBarColors(float $share): array {
        $step = [];

        foreach (Config::RANKED_BARS_SCALE as $step) {
            if ($share >= (float)$step['min_share']) {
                break;
            }
        }

        return ['color' => (string)($step['color'] ?? ''), 'color_dark' => (string)($step['color_dark'] ?? '')];
    }

    /** @param array<string, mixed> $left @param array<string, mixed> $right */
    protected static function compareRows(array $left, array $right): int {
        if ((int)$left['value'] === (int)$right['value']) {
            return strcmp((string)$left['label'], (string)$right['label']);
        }

        return (int)$right['value'] <=> (int)$left['value'];
    }

    /**
     * Link of a bar name: the MSM details page of the website. Without the
     * plugin configuration (instance without constructor) there is no link.
     */
    protected function getSiteLink(int $siteId): string {
        return isset($this->config) ? $this->getSiteDetailsPageUrl($siteId) : '';
    }

    /**
     * Site overview entries (URL, name, content counts) per website ID.
     *
     * @param array<string, mixed> $dashboardData
     * @return array<int, array<string, mixed>>
     */
    protected function getSites(array $dashboardData): array {
        $sites = [];
        $site = [];

        foreach ((array)($dashboardData['site_overview'] ?? []) as $site) {
            if (is_array($site) && (int)($site['id'] ?? 0) > 0) {
                $sites[(int)$site['id']] = $site;
            }
        }

        return $sites;
    }

    /** Name of a website: its shortened URL, without URL its name. */
    protected function formatSiteLabel(string $url, string $name): string {
        return SiteUrlLabel::format($url, $name, Config::RANKED_SITES_URL_MAX_LENGTH);
    }
}
