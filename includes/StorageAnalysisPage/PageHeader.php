<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

use RRZE\MultisiteManager\Support\WidgetMarkup;

defined('ABSPATH') || exit;

/**
 * Head of the storage analysis page: title (super admins also see the
 * website name and address), website search and the way back to the website
 * details (network context), colour mode, one status line and at most one
 * notice per severity for all tabs.
 */
class PageHeader {
    protected PageContext $context;

    public function __construct(PageContext $context) {
        $this->context = $context;
    }

    public function render(): string {
        $summary = (array)$this->context->get('site_summary', []);
        $html = '<div class="rrze-msm-page-header"><div>'
            . '<h1>' . $this->renderTitle($summary) . '</h1>'
            . '</div><div class="rrze-msm-header-controls">';

        if (empty($this->context->get('site_storage_analysis_is_site_context')) && !empty($summary)) {
            $html .= $this->renderSiteSearch('rrze-msm-site-header-search');
        }

        // Back to the website details right before the colour mode; both stay on one line.
        $html .= '<div class="rrze-msm-storage-header-buttons">';

        if (!empty($summary) && (string)$this->context->get('site_details_url', '') !== '') {
            $html .= '<a class="button button-secondary rrze-msm-back-to-site" href="' . esc_url((string)$this->context->get('site_details_url')) . '">' . esc_html__('Back to website details', 'rrze-multisite-manager') . '</a>';
        }

        $html .= '<button type="button" class="button button-secondary rrze-msm-mode-toggle" data-next-mode="' . esc_attr((string)$this->context->get('mode_class') === 'rrze-msm-mode-dark' ? 'light' : 'dark') . '">'
            . esc_html((string)$this->context->get('mode_toggle_label', '')) . '</button>'
            . '</div></div></div>';

        if (empty($summary)) {
            return $html . '<section class="rrze-msm-detail-search-entry">' . $this->renderSiteSearch('rrze-msm-detail-search-entry-inner') . '</section>';
        }

        return $html . $this->renderStatusLine() . $this->renderNotices();
    }

    protected function renderSiteSearch(string $cssClass): string {
        return '<div class="' . esc_attr($cssClass) . '">'
            . '<label class="screen-reader-text" for="rrze-msm-site-search">' . esc_html__('Search website', 'rrze-multisite-manager') . '</label>'
            . '<input id="rrze-msm-site-search" class="regular-text" type="search" placeholder="' . esc_attr((string)$this->context->get('site_search_placeholder', '')) . '" autocomplete="off">'
            . '<div class="rrze-msm-site-search-results" id="rrze-msm-site-search-results"></div>'
            . '</div>';
    }

    /**
     * Page title. Super admins analyse any website, so the title names it:
     * "Storage Analysis (name, address)". Website admins are on their own
     * website and see the plain title.
     */
    protected function renderTitle(array $summary): string {
        $title = esc_html__('Storage Analysis', 'rrze-multisite-manager');
        $url = (string)($summary['url'] ?? '');

        if (empty($summary) || !$this->context->getPermissions()->isSuperAdmin()) {
            return $title;
        }

        return sprintf(
            /* translators: 1: page title, 2: website name, 3: website address. */
            esc_html__('%1$s (%2$s, %3$s)', 'rrze-multisite-manager'),
            $title,
            esc_html((string)($summary['name'] ?? '')),
            '<a href="' . esc_url($url) . '" target="_blank" rel="noopener noreferrer">' . esc_html($url) . '</a>'
        );
    }

    /** Status line of the analysis. */
    protected function renderStatusLine(): string {
        return '<p class="rrze-msm-storage-status">' . $this->renderStatusItems() . '</p>';
    }

    /**
     * Warnings that analyses before 1.4.15-21 stored and that the page no
     * longer shows: the potentially orphaned files are in the key figures.
     * Stored results keep the text in the language of the analysis run, so
     * the English and the German wording are matched.
     */
    protected function isRetiredWarning(string $message): bool {
        return str_contains($message, 'potentially orphaned files with a total of')
            || str_contains($message, 'potenziell verwaiste Dateien mit zusammen');
    }

    protected function renderStatusItems(): string {
        $scheduler = (array)$this->context->get('storage_analysis_scheduler_status', []);
        $analysis = $this->context->getAnalysis();
        $lastCompleted = (string)($scheduler['last_completed_at'] ?? '');
        $nextRun = (int)($scheduler['next_run_timestamp'] ?? 0);
        $format = get_option('date_format') . ' ' . get_option('time_format');
        $items = [];
        $lastCompletedTimestamp = 0;

        if ($lastCompleted === '') {
            $lastCompleted = (string)($analysis['generated_at'] ?? ($this->context->get('storage_analysis_status')['cached_generated_at'] ?? ''));
        }

        // Stored in UTC (current_time('mysql', true)); wp_date() converts to the site time zone.
        $lastCompletedTimestamp = $lastCompleted !== '' ? (int)strtotime($lastCompleted . ' UTC') : 0;

        $items[] = sprintf(
            /* translators: %s: date and time of the last completed storage analysis. */
            __('Last analysis: %s', 'rrze-multisite-manager'),
            $lastCompletedTimestamp > 0 ? wp_date($format, $lastCompletedTimestamp) : __('none yet', 'rrze-multisite-manager')
        );

        if ($this->context->isAnalysisReady()) {
            $items[] = $this->context->isReferenceCheckComplete()
                ? __('Reference check complete', 'rrze-multisite-manager')
                : __('Reference check pending', 'rrze-multisite-manager');
        }

        $items[] = sprintf(
            /* translators: %s: date and time of the next scheduled storage analysis. */
            __('Next run: %s', 'rrze-multisite-manager'),
            $nextRun > 0 ? wp_date($format, $nextRun) : __('not scheduled', 'rrze-multisite-manager')
        );

        return implode('<span class="rrze-msm-storage-status-separator" aria-hidden="true"> · </span>', array_map('esc_html', $items));
    }

    /** All page-level messages, combined to one notice per severity. */
    protected function renderNotices(): string {
        $messages = ['error' => [], 'warning' => [], 'info' => [], 'success' => []];
        $analysis = $this->context->getAnalysis();
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only notice flag set by the redirect after the nonce-checked request.
        $scheduled = isset($_GET['storage_analysis_scheduled']) ? sanitize_key((string)wp_unslash($_GET['storage_analysis_scheduled'])) : '';
        $warning = [];
        $html = '';
        $status = '';
        $texts = [];

        if ((string)$this->context->get('orphan_file_error', '') !== '') {
            $messages['error'][] = rawurldecode((string)$this->context->get('orphan_file_error'));
        }

        if (!empty($analysis['error'])) {
            $messages['error'][] = (string)$analysis['error'];
        }

        if (!empty($analysis['result_truncated'])) {
            $messages['warning'][] = !empty($analysis['requires_reanalysis'])
                ? __('The stored analysis exceeded its storage limit. Run the analysis again to restore its details.', 'rrze-multisite-manager')
                : __('Some analysis details were shortened or omitted. Summary totals are unchanged.', 'rrze-multisite-manager');
        }

        if ($scheduled === 'inactive' || empty($this->context->get('storage_analysis_tasks_allowed'))) {
            $messages['warning'][] = __('Storage analysis is inactive for this website because its current website or monitoring status does not permit scheduled tasks.', 'rrze-multisite-manager');
        }

        if ($this->context->isAnalysisReady() && !empty($analysis['image_sizes_unknown'])) {
            $messages['info'][] = __('Unused image sizes were not determined: the image sizes of this website were not known during the analysis. They are recorded the next time the admin area of this website is opened; the next analysis then lists unused image sizes.', 'rrze-multisite-manager');
        }

        if ($this->context->isAnalysisReady()) {
            foreach ((array)($analysis['warnings'] ?? []) as $warning) {
                if ($this->isRetiredWarning((string)($warning['message'] ?? ''))) {
                    continue;
                }

                $messages[(string)($warning['type'] ?? '') === 'info' ? 'info' : 'warning'][] = (string)($warning['message'] ?? '');
            }
        }

        if ($scheduled === 'requested') {
            $messages['success'][] = __('The storage analysis has been scheduled and will start shortly.', 'rrze-multisite-manager');
        } elseif ($scheduled === 'running') {
            $messages['info'][] = __('A storage analysis is already running for this website.', 'rrze-multisite-manager');
        }

        foreach ($messages as $status => $texts) {
            $texts = array_values(array_unique(array_filter($texts, 'strlen')));

            if (!empty($texts)) {
                $html .= WidgetMarkup::notice(implode(' ', $texts), (string)$status);
            }
        }

        $html .= $this->renderRequestNotice();

        return $html === '' ? '' : '<div class="rrze-msm-storage-notices">' . $html . '</div>';
    }

    /** Request notice: text with mailto link, starts nothing (also for editors). */
    protected function renderRequestNotice(): string {
        if (empty($this->context->get('site_storage_analysis_is_site_context')) || $this->context->getPermissions()->isSuperAdmin()
            || empty($this->context->get('show_analysis_request_notice')) || !empty($this->context->get('storage_analysis_is_configured'))) {
            return '';
        }

        return '<div class="rrze-msm-notice is-info"><div class="rrze-msm-notice-content"><p>'
            . sprintf(
                /* translators: %s: email address for analysis requests (linked). */
                esc_html__('No storage analysis is currently configured for this website. To request one, please email %s.', 'rrze-multisite-manager'),
                WidgetMarkup::mailLink((string)$this->context->get('network_administrator_email', ''))
            )
            . '</p></div></div>';
    }
}
