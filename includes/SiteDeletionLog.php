<?php

namespace RRZE\MultisiteManager;

defined('ABSPATH') || exit;

/**
 * Writes one info log entry for every permanently deleted website, whichever
 * way it was deleted (site overview, network admin, WP-CLI).
 */
class SiteDeletionLog {
    /** @var array<int, string> Home URLs read before the site tables are dropped. */
    protected array $homeUrls = [];

    public function onLoaded(): void {
        // WordPress drops the site tables at priority 10 of this hook.
        add_action('wp_uninitialize_site', [$this, 'rememberHomeUrl'], 1, 1);
        // Fires only after the website row has been deleted successfully.
        add_action('wp_delete_site', [$this, 'logDeletion'], 10, 1);
    }

    public function rememberHomeUrl(\WP_Site $site): void {
        $siteId = (int)$site->blog_id;

        if ($siteId <= 0) {
            return;
        }

        $this->homeUrls[$siteId] = (string)get_blog_option($siteId, 'home', '');
    }

    public function logDeletion(\WP_Site $site): void {
        $siteId = (int)$site->blog_id;
        $user = wp_get_current_user();
        $url = (string)($this->homeUrls[$siteId] ?? '');

        unset($this->homeUrls[$siteId]);

        if ($url === '') {
            // Without the home option the scheme is unknown.
            $url = '//' . $site->domain . $site->path;
        }

        do_action('rrze.log.info', 'RRZE-MSM: Website deleted', [
            'site_id' => $siteId,
            'url' => $url,
            'user_id' => (int)$user->ID,
            'user_login' => (string)$user->user_login,
        ]);
    }
}
