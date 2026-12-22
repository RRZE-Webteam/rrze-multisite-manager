<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Metrics\PluginUploadFolderService;
use RRZE\MultisiteManager\MetricsService;
use RRZE\MultisiteManager\StorageAnalysisSchedulerService;

defined('ABSPATH') || exit;

/**
 * AJAX and form actions of the storage analysis page: media search of the
 * file details, analysis request, deleting files, media
 * library entries and plugin folders. Every handler checks the permission
 * first, then the nonce. Hook names are unchanged since 1.4.14.
 */
class RequestHandlers {
    protected Config $config;
    protected MetricsService $metrics;
    protected StorageAnalysisSchedulerService $scheduler;
    protected Permissions $permissions;
    protected PageUrls $urls;

    public function __construct(Config $config, MetricsService $metrics, StorageAnalysisSchedulerService $scheduler, Permissions $permissions, PageUrls $urls) {
        $this->config = $config;
        $this->metrics = $metrics;
        $this->scheduler = $scheduler;
        $this->permissions = $permissions;
        $this->urls = $urls;
    }

    public function register(): void {
        add_action('wp_ajax_rrze_msm_search_site_media', [$this, 'ajaxSearchSiteMedia']);
        add_action('admin_post_rrze_multisite_manager_request_site_storage_analysis', [$this, 'requestAnalysis']);
        add_action('admin_post_rrze_multisite_manager_delete_orphan_file', [$this, 'deleteFiles']);
        add_action('admin_post_rrze_multisite_manager_delete_plugin_folder', [$this, 'deletePluginFolder']);
    }

    /** Media library search of the file details (title, then file name). */
    public function ajaxSearchSiteMedia(): void {
        $siteId = isset($_GET['site_id']) ? absint(wp_unslash($_GET['site_id'])) : 0;
        $searchTerm = isset($_GET['q']) ? sanitize_text_field((string)wp_unslash($_GET['q'])) : '';
        $attachmentIds = [];
        $attachmentId = 0;
        $attachment = null;
        $results = [];

        if (!$this->permissions->canViewStorageAnalysis($siteId)) {
            wp_send_json_error(['message' => 'forbidden'], 403);
        }

        check_ajax_referer('rrze-msm-search-site-media', 'nonce');

        if (mb_strlen($searchTerm) < 3) {
            wp_send_json_success(['results' => []]);
        }

        switch_to_blog($siteId);

        try {
            $attachmentIds = array_merge(
                $this->findAttachmentIds(['s' => $searchTerm]),
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key, WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- File name search for super admins only, at least 3 characters, results limited to 20.
                $this->findAttachmentIds(['meta_key' => '_wp_attached_file', 'meta_value' => $searchTerm, 'meta_compare' => 'LIKE'])
            );
            $attachmentIds = array_slice(array_values(array_unique(array_filter($attachmentIds))), 0, 20);

            foreach ($attachmentIds as $attachmentId) {
                $attachment = get_post($attachmentId);

                if (!$attachment instanceof \WP_Post || $attachment->post_type !== 'attachment') {
                    continue;
                }

                $results[] = [
                    'id' => (int)$attachment->ID,
                    'title' => trim((string)$attachment->post_title) !== ''
                        ? wp_strip_all_tags((string)$attachment->post_title)
                        : basename((string)get_attached_file($attachment->ID)),
                    'mime_type' => (string)$attachment->post_mime_type,
                ];
            }
        } finally {
            restore_current_blog();
        }

        wp_send_json_success(['results' => $results]);
    }

    /** @return list<int> */
    protected function findAttachmentIds(array $query): array {
        return array_map('intval', get_posts(array_merge([
            'post_type' => 'attachment',
            'post_status' => 'inherit',
            'posts_per_page' => 20,
            'orderby' => 'date',
            'order' => 'DESC',
            'fields' => 'ids',
        ], $query)));
    }

    public function requestAnalysis(): void {
        $siteId = isset($_POST['site_id']) ? absint(wp_unslash($_POST['site_id'])) : 0;
        $redirectTo = isset($_POST['redirect_to']) ? esc_url_raw((string)wp_unslash($_POST['redirect_to'])) : '';
        $isEligible = false;
        $started = false;

        if (!$this->permissions->canViewStorageAnalysis($siteId) || !$this->permissions->canRequestAnalysis()) {
            wp_die(esc_html__('You are not allowed to perform this action.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_msm_request_site_storage_analysis_' . $siteId);
        $isEligible = $this->scheduler->isSiteEligible($siteId);
        $started = $isEligible && $this->scheduler->startAnalysisNow($siteId);

        wp_safe_redirect(add_query_arg(
            ['storage_analysis_scheduled' => $started ? 'requested' : ($isEligible ? 'running' : 'inactive')],
            $redirectTo !== '' ? $redirectTo : $this->urls->getRedirectUrl($siteId)
        ));
        exit;
    }

    /**
     * Deletes one file, several files (relative_paths[]) or media library
     * entries (attachment_ids[]) and returns to the cleanup category.
     */
    public function deleteFiles(): void {
        $siteId = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
        $relativePath = isset($_POST['relative_path']) ? sanitize_text_field((string)wp_unslash($_POST['relative_path'])) : '';
        $relativePaths = isset($_POST['relative_paths']) && is_array($_POST['relative_paths'])
            ? array_values(array_filter(array_map('sanitize_text_field', wp_unslash((array)$_POST['relative_paths']))))
            : [];
        $attachmentIds = isset($_POST['attachment_ids']) && is_array($_POST['attachment_ids'])
            ? array_values(array_filter(array_map('absint', wp_unslash((array)$_POST['attachment_ids']))))
            : [];
        $outcome = [];
        $args = [];

        // Media library entries may also be deleted by editors (each entry is
        // checked with delete_post); files without an entry only by administrators.
        if (!(!empty($attachmentIds) ? $this->permissions->canDeleteAttachments($siteId) : $this->permissions->canDeleteFiles($siteId))) {
            wp_die(esc_html__('You are not allowed to delete upload files.', 'rrze-multisite-manager'));
        }

        if (!empty($relativePaths) || !empty($attachmentIds)) {
            check_admin_referer('rrze_multisite_manager_delete_orphan_files_' . $siteId);
        } else {
            check_admin_referer('rrze_multisite_manager_delete_orphan_file_' . $siteId . '_' . $relativePath);
        }

        if ($siteId <= 0 || ($relativePath === '' && empty($relativePaths) && empty($attachmentIds))) {
            wp_die(esc_html__('Invalid file.', 'rrze-multisite-manager'));
        }

        $outcome = !empty($attachmentIds)
            ? $this->deleteAttachments($siteId, $attachmentIds)
            : $this->deleteOrphanFiles($siteId, !empty($relativePaths) ? $relativePaths : [$relativePath], empty($relativePaths));

        if ($outcome['count'] > 0) {
            set_site_transient(
                'rrze_msm_orphan_file_delete_notice_' . get_current_user_id() . '_' . $siteId,
                ['count' => $outcome['count'], 'files' => array_values(array_slice($outcome['paths'], 0, 10))],
                Config::ORPHAN_FILE_NOTICE_SECONDS
            );
        }

        // Error texts go through a transient bound to user and website; the
        // URL only carries a flag, so a link cannot show arbitrary text.
        if (!empty($outcome['errors'])) {
            set_site_transient(
                'rrze_msm_orphan_file_error_' . get_current_user_id() . '_' . $siteId,
                implode(' | ', array_slice($outcome['errors'], 0, 5)),
                Config::ORPHAN_FILE_NOTICE_SECONDS
            );
        }

        $args = [
            'site_id' => $siteId,
            'storage_tab' => 'cleanup',
            'cleanup_filter' => !empty($attachmentIds) ? 'media-unused' : 'deletable',
        ];

        if ($outcome['count'] > 0 && empty($outcome['errors'])) {
            $args['orphan_file_delete_notice'] = '1';
        } else {
            $args['orphan_file_deleted_count'] = $outcome['count'];
            $args['orphan_file_error'] = '1';
        }

        wp_safe_redirect(add_query_arg($args, $this->urls->getRedirectUrl($siteId)));
        exit;
    }

    /**
     * @param list<string> $paths
     * @return array{count: int, paths: list<string>, errors: list<string>}
     */
    protected function deleteOrphanFiles(int $siteId, array $paths, bool $single): array {
        $outcome = ['count' => 0, 'paths' => [], 'errors' => []];
        $path = '';
        $result = [];
        $message = '';

        foreach ($paths as $path) {
            if (!is_string($path) || trim($path) === '') {
                continue;
            }

            $result = $this->metrics->deleteSiteOrphanFile($siteId, $path);

            if (!empty($result['deleted'])) {
                $outcome['count']++;
                $outcome['paths'][] = $path;
                continue;
            }

            $message = (string)($result['message'] ?? __('The file could not be deleted.', 'rrze-multisite-manager'));
            $outcome['errors'][] = $single ? $message : sprintf('%1$s: %2$s', $path, $message);
        }

        return $outcome;
    }

    /**
     * @param list<int> $attachmentIds
     * @return array{count: int, paths: list<string>, errors: list<string>}
     */
    protected function deleteAttachments(int $siteId, array $attachmentIds): array {
        $outcome = ['count' => 0, 'paths' => [], 'errors' => []];
        $attachmentId = 0;
        $result = [];

        foreach ($attachmentIds as $attachmentId) {
            if ($attachmentId <= 0) {
                continue;
            }

            $result = $this->metrics->deleteSiteUnusedAttachment($siteId, $attachmentId);

            if (!empty($result['deleted'])) {
                $outcome['count']++;
                $outcome['paths'][] = (string)($result['path'] ?? $attachmentId);
                $this->addKeptLeftovers($outcome, (array)($result['leftovers_kept'] ?? []));
                continue;
            }

            $outcome['errors'][] = sprintf(
                '%1$s: %2$s',
                (string)$attachmentId,
                (string)($result['message'] ?? __('The media library entry could not be deleted.', 'rrze-multisite-manager'))
            );
        }

        return $outcome;
    }

    /**
     * Image files kept next to a deleted media library entry (another entry
     * owns them, a link or a reference) appear in the list of not deleted files.
     *
     * @param array<string, mixed> $outcome
     * @param array<int, mixed> $kept
     */
    protected function addKeptLeftovers(array &$outcome, array $kept): void {
        $leftover = [];

        foreach ($kept as $leftover) {
            $outcome['errors'][] = sprintf('%1$s: %2$s', (string)($leftover['path'] ?? ''), (string)($leftover['message'] ?? ''));
        }
    }

    /**
     * Deletes a plugin folder in the uploads directory with all its files.
     * Allowed for the same users as deleting single files, only with the
     * confirmation checkbox, and refused by PluginUploadFolderService while a
     * plugin of the folder is active on the website.
     */
    public function deletePluginFolder(): void {
        $siteId = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
        $folder = isset($_POST['folder']) ? sanitize_text_field((string)wp_unslash($_POST['folder'])) : '';
        $confirmed = !empty($_POST['confirm_delete']);
        $result = [];

        if (!$this->permissions->canDeleteFiles($siteId)) {
            wp_die(esc_html__('You are not allowed to delete upload files.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_delete_plugin_folder_' . $siteId . '_' . $folder);

        if ($siteId <= 0 || $folder === '') {
            wp_die(esc_html__('Invalid folder.', 'rrze-multisite-manager'));
        }

        $result = $confirmed
            ? (new PluginUploadFolderService($this->config))->deleteFolder($siteId, $folder)
            : ['deleted' => false, 'complete' => false, 'files' => 0, 'bytes' => 0, 'message' => __('Please confirm that the folder and all its files are to be deleted.', 'rrze-multisite-manager')];
        $result['folder'] = $folder;

        set_site_transient('rrze_msm_plugin_folder_notice_' . get_current_user_id() . '_' . $siteId, $result, 5 * MINUTE_IN_SECONDS);
        wp_safe_redirect(add_query_arg(
            [
                'site_id' => $siteId,
                'storage_tab' => 'cleanup',
                'cleanup_filter' => 'plugin-folders',
                'plugin_folder_notice' => '1',
            ],
            $this->urls->getRedirectUrl($siteId)
        ));
        exit;
    }
}
