<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Support\WidgetMarkup;

defined('ABSPATH') || exit;

/**
 * File details (drilldown view, storage_tab=file&attachment_id=…): search
 * in the media library, then the data of one media file with its image
 * size variants and the references found by the storage analysis.
 * The search runs in the browser (rrze_msm_search_site_media); a chosen
 * result is opened with the same form.
 */
class FileDetailsView {
    protected PageContext $context;

    public function __construct(PageContext $context) {
        $this->context = $context;
    }

    public function render(): string {
        $details = $this->context->get('attachment_debug', []);
        $details = is_array($details) ? $details : [];
        $html = $this->renderSearch();

        if (!empty($details['error'])) {
            return $html . '<section class="rrze-msm-widget rrze-msm-widget-span-12">'
                . WidgetMarkup::notice((string)$details['error'], 'error')
                . '</section>';
        }

        if (empty($details)) {
            return $html;
        }

        return $html . $this->renderDetails($details);
    }

    protected function renderSearch(): string {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only navigation parameters (admin page, return tab) for the search form.
        $page = isset($_GET['page']) ? sanitize_key((string)wp_unslash($_GET['page'])) : '';
        $attachmentId = (int)$this->context->get('debug_attachment_id', 0);
        $returnTab = isset($_GET['return_tab']) ? sanitize_key((string)wp_unslash($_GET['return_tab'])) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $openButton = '<button type="submit" class="button button-secondary">' . esc_html__('Open media details', 'rrze-multisite-manager') . '</button>';
        $html = '<section class="rrze-msm-widget rrze-msm-widget-span-12">'
            . '<header class="rrze-msm-widget-header"><h2>' . esc_html__('Search media library', 'rrze-multisite-manager') . '</h2>'
            . '<p>' . esc_html__('Search for a media library file by title, file name, or attachment ID.', 'rrze-multisite-manager') . '</p></header>'
            . '<form method="get" class="rrze-msm-site-actions rrze-msm-attachment-debug-form">'
            . '<input type="hidden" name="page" value="' . esc_attr($page) . '">'
            . '<input type="hidden" name="site_id" value="' . esc_attr((string)$this->context->getSiteId()) . '">'
            . '<input type="hidden" name="storage_tab" value="' . esc_attr(PageContext::FILE_VIEW) . '">'
            . ($returnTab !== '' ? '<input type="hidden" name="return_tab" value="' . esc_attr($returnTab) . '">' : '')
            . ($returnTab === 'cleanup' && $this->context->getRequestedCleanupFilter() !== '' ? '<input type="hidden" name="cleanup_filter" value="' . esc_attr($this->context->getRequestedCleanupFilter()) . '">' : '')
            . '<div class="rrze-msm-attachment-search">'
            . '<label for="rrze-msm-attachment-search">' . esc_html__('Search media library', 'rrze-multisite-manager') . '</label>'
            . '<input id="rrze-msm-attachment-search" type="search" autocomplete="off" aria-describedby="rrze-msm-attachment-search-help rrze-msm-attachment-search-status">'
            . '<button type="button" class="button button-secondary" id="rrze-msm-attachment-search-submit">' . esc_html__('Search', 'rrze-multisite-manager') . '</button>'
            . '<p id="rrze-msm-attachment-search-help" class="description">' . esc_html__('Enter at least three characters to search by title or file name.', 'rrze-multisite-manager') . '</p>'
            . '<p id="rrze-msm-attachment-search-status" class="description" role="status" aria-live="polite"></p>'
            . '<label for="rrze-msm-attachment-search-results" class="screen-reader-text">' . esc_html__('Search results', 'rrze-multisite-manager') . '</label>'
            . '<select id="rrze-msm-attachment-search-results" size="5" hidden></select>';

        if (!$this->context->getPermissions()->canSeeDiagnosis()) {
            // Website admins have no ID field: the chosen search result is
            // written into this hidden field and opened with the button.
            return $html . '<input type="hidden" id="rrze-msm-debug-attachment-id" name="attachment_id" value="' . esc_attr($attachmentId > 0 ? (string)$attachmentId : '') . '">'
                . $openButton . '</div></form></section>';
        }

        return $html . '</div>'
            . '<div class="rrze-msm-attachment-id-lookup">'
            . '<label for="rrze-msm-debug-attachment-id">' . esc_html__('Attachment ID', 'rrze-multisite-manager') . '</label>'
            . '<input id="rrze-msm-debug-attachment-id" name="attachment_id" type="number" min="1" value="' . esc_attr($attachmentId > 0 ? (string)$attachmentId : '') . '">'
            . $openButton . '</div></form></section>';
    }

    protected function renderDetails(array $details): string {
        $attachmentId = absint($details['attachment_id'] ?? 0);
        $siteId = $this->context->getSiteId();
        $editUrl = $attachmentId > 0 && $siteId > 0 ? get_admin_url($siteId, 'post.php?post=' . $attachmentId . '&action=edit') : '';
        $imageUrl = !empty($details['is_image']) ? esc_url_raw((string)($details['file_url'] ?? '')) : '';
        $imageAlt = trim((string)($details['metadata_fields']['alternative_text'] ?? ''));
        $preview = '';

        if ($imageAlt === '') {
            $imageAlt = (string)($details['title'] ?? '');
        }

        if ($imageUrl !== '') {
            $preview = '<figure class="rrze-msm-attachment-debug-preview"><img src="' . esc_url($imageUrl) . '" alt="' . esc_attr($imageAlt) . '"></figure>';
        }

        return '<section class="rrze-msm-widget rrze-msm-widget-span-12">'
            . '<header class="rrze-msm-widget-header"><h2>' . esc_html__('Media file details', 'rrze-multisite-manager') . '</h2>'
            . '<p>' . esc_html__('Checks a specific media library file and shows how the storage analysis currently classifies it.', 'rrze-multisite-manager') . '</p></header>'
            . '<div class="rrze-msm-attachment-debug-details-container"><div class="rrze-msm-attachment-debug-details">'
            . (new FileDetailsTable($details, $this->context->getPermissions()->canSeeDiagnosis()))->render($editUrl)
            . $preview
            . '</div></div>'
            . $this->renderActions($editUrl, $this->getReverseImageSearchUrl($imageUrl, $attachmentId))
            . (!empty($details['is_image']) ? $this->renderVariants((array)($details['image_size_variants'] ?? [])) : '')
            . $this->renderReferences((array)($details['matches_without_code'] ?? []))
            . '</section>';
    }

    protected function getReverseImageSearchUrl(string $imageUrl, int $attachmentId): string {
        $url = $imageUrl !== '' ? add_query_arg('url', $imageUrl, Config::TINEYE_SEARCH_URL) : '';

        return (string)apply_filters('rrze_msm_reverse_image_search_url', $url, $imageUrl, $attachmentId, $this->context->getSiteId());
    }

    protected function renderActions(string $editUrl, string $reverseImageSearchUrl): string {
        if ($editUrl === '' && $reverseImageSearchUrl === '') {
            return '';
        }

        return '<p class="rrze-msm-site-actions">'
            . ($editUrl !== '' ? '<a class="button button-secondary" href="' . esc_url($editUrl) . '">' . esc_html__('Edit', 'rrze-multisite-manager') . '</a>' : '')
            . ($reverseImageSearchUrl !== '' ? ' <a class="button button-secondary" href="' . esc_url($reverseImageSearchUrl) . '">' . esc_html__('Reverse image search', 'rrze-multisite-manager') . '</a>' : '')
            . '</p>';
    }

    protected function renderVariants(array $variants): string {
        $rows = '';
        $variant = [];
        $url = '';

        foreach ($variants as $variant) {
            $url = (string)($variant['file_url'] ?? '');
            $rows .= '<tr><td><code>' . esc_html((string)($variant['slug'] ?? '')) . '</code></td>'
                . '<td>' . esc_html((string)(int)($variant['width'] ?? 0) . ' x ' . (string)(int)($variant['height'] ?? 0) . ' px') . '</td>'
                . '<td class="rrze-msm-col-numeric">' . esc_html((string)($variant['size_label'] ?? '')) . '</td>'
                . '<td>' . ($url !== '' ? '<a href="' . esc_url($url) . '">' . esc_html($url) . '</a>' : '') . '</td></tr>';
        }

        $html = '<h3>' . esc_html__('Available image size variants', 'rrze-multisite-manager') . '</h3>';

        if ($rows === '') {
            return $html . '<p>' . esc_html__('No existing image size variants were found.', 'rrze-multisite-manager') . '</p>';
        }

        return $html . '<table class="widefat striped rrze-msm-table"><caption class="screen-reader-text">' . esc_html__('Available image size variants', 'rrze-multisite-manager') . '</caption><thead><tr>'
            . '<th scope="col">' . esc_html__('Image size', 'rrze-multisite-manager') . '</th>'
            . '<th scope="col">' . esc_html__('Dimensions', 'rrze-multisite-manager') . '</th>'
            . '<th scope="col" class="rrze-msm-col-numeric">' . esc_html__('File size', 'rrze-multisite-manager') . '</th>'
            . '<th scope="col">' . esc_html__('Linked URL', 'rrze-multisite-manager') . '</th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>';
    }

    protected function renderReferences(array $matches): string {
        $rows = '';
        $match = [];
        $title = '';

        if (empty($matches)) {
            return '<p>' . esc_html__('No references were detected in content, blocks, templates, widgets, or inspected meta fields.', 'rrze-multisite-manager') . '</p>';
        }

        foreach ($matches as $match) {
            $title = (string)($match['title'] ?? '');
            $rows .= '<tr><td>' . esc_html((string)($match['post_type'] ?? '')) . '</td>'
                . '<td>' . (!empty($match['edit_url']) ? '<a href="' . esc_url((string)$match['edit_url']) . '">' . esc_html($title) . '</a>' : esc_html($title)) . '</td>'
                . '<td>' . esc_html((string)($match['matches_label'] ?? '')) . '</td></tr>';
        }

        return '<h3>' . esc_html__('Detected references without code', 'rrze-multisite-manager') . '</h3>'
            . '<table class="widefat striped rrze-msm-table"><caption class="screen-reader-text">' . esc_html__('Detected references without code', 'rrze-multisite-manager') . '</caption><thead><tr>'
            . '<th scope="col">' . esc_html__('Type', 'rrze-multisite-manager') . '</th>'
            . '<th scope="col">' . esc_html__('Title', 'rrze-multisite-manager') . '</th>'
            . '<th scope="col">' . esc_html__('Matches', 'rrze-multisite-manager') . '</th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>';
    }
}
