<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

/** Ranked bars of the websites with the most pages. */
class TopPagesSitesWidget extends ContentCountSitesWidget {
    public function getId(): string {
        return 'top_pages_sites';
    }

    public function getTitle(): string {
        return __('Websites with the most pages', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('The websites with the most pages (all statuses except trash), as counted in the last metric run.', 'rrze-multisite-manager');
    }

    protected function getContentKey(): string {
        return 'pages';
    }

    protected function getEmptyMessage(): string {
        return __('No website has pages yet, or the metric run has not counted them yet.', 'rrze-multisite-manager');
    }
}
