<?php

namespace RRZE\MultisiteManager\Widgets;

defined('ABSPATH') || exit;

/** Ranked bars of the websites with the most posts. */
class TopPostsSitesWidget extends ContentCountSitesWidget {
    public function getId(): string {
        return 'top_posts_sites';
    }

    public function getTitle(): string {
        return __('Websites with the most posts', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('The websites with the most posts (all statuses except trash), as counted in the last metric run.', 'rrze-multisite-manager');
    }

    protected function getContentKey(): string {
        return 'posts';
    }

    protected function getEmptyMessage(): string {
        return __('No website has posts yet, or the metric run has not counted them yet.', 'rrze-multisite-manager');
    }
}
