<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * URLs of the storage analysis page: the network page (MSM menu, any
 * website) and the local page (Tools menu of the current website).
 * Redirects after a form action return to the page the form was sent from.
 */
class PageUrls {
    protected Config $config;

    public function __construct(Config $config) {
        $this->config = $config;
    }

    /** Network page in the MSM menu of the main site. */
    public function getNetworkUrl(int $siteId = 0): string {
        $args = ['page' => $this->getNetworkSlug()];

        if ($siteId > 0) {
            $args['site_id'] = $siteId;
        }

        return add_query_arg($args, get_admin_url(get_main_site_id(), 'admin.php'));
    }

    /**
     * Network page opened from the website details. The marker keeps the
     * "Back to website details" button; without it the page was reached some
     * other way (menu, website search) and the button would be wrong.
     */
    public function getNetworkUrlFromSiteDetails(int $siteId): string {
        return add_query_arg(['from' => 'site-details'], $this->getNetworkUrl($siteId));
    }

    public function isFromSiteDetails(): bool {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation parameter (origin of the visit).
        return isset($_GET['from']) && sanitize_key((string)wp_unslash($_GET['from'])) === 'site-details';
    }

    /** Base URL of the page links, keeping the marker of the website details. */
    public function getNetworkBaseUrl(): string {
        return $this->isFromSiteDetails()
            ? add_query_arg(['from' => 'site-details'], $this->getNetworkUrl())
            : $this->getNetworkUrl();
    }

    /**
     * Local page of the current website. It is registered with
     * add_management_page() and therefore stays under Tools.
     */
    public function getLocalUrl(): string {
        return add_query_arg(['page' => $this->getLocalSlug()], admin_url('tools.php'));
    }

    public function isLocalPageRequest(): bool {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation parameter (admin page).
        $page = isset($_GET['page']) ? sanitize_key((string)wp_unslash($_GET['page'])) : '';

        return $page === $this->getLocalSlug();
    }

    /** Target after a form action: the local page if the form came from there. */
    public function getRedirectUrl(int $siteId): string {
        if ($siteId === get_current_blog_id() && $this->isLocalPageReferer()) {
            return $this->getLocalUrl();
        }

        return $this->getNetworkUrl($siteId);
    }

    protected function isLocalPageReferer(): bool {
        $referer = wp_get_referer();
        $args = [];

        if (!is_string($referer) || $referer === '') {
            return false;
        }

        parse_str((string)wp_parse_url($referer, PHP_URL_QUERY), $args);

        return ($args['page'] ?? '') === $this->getLocalSlug();
    }

    protected function getNetworkSlug(): string {
        return (string)($this->config->getMenuSettings()['site_storage_analysis_slug'] ?? 'rrze-multisite-manager-site-storage-analysis');
    }

    protected function getLocalSlug(): string {
        return (string)($this->config->getMenuSettings()['site_storage_analysis_media_slug'] ?? 'rrze-multisite-manager-media-storage-analysis');
    }
}
