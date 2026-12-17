<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\MetricsService;

defined('ABSPATH') || exit;

/**
 * One step of the bulk deletion on the storage analysis page. The browser
 * sends at most Config::STORAGE_BULK_DELETE_STEP_SIZE entries per request
 * and shows the progress; there is no job store and no lock on the server.
 * Every entry runs through the checked single deletion
 * (deleteSiteOrphanFile() or deleteSiteUnusedAttachment()), which re-checks
 * it immediately before deleting and returns the reason if it refuses.
 */
class BulkDeleteHandler {
    public const ACTION = 'rrze_msm_bulk_delete_storage_files';

    protected MetricsService $metrics;
    protected Permissions $permissions;

    public function __construct(MetricsService $metrics, Permissions $permissions) {
        $this->metrics = $metrics;
        $this->permissions = $permissions;
    }

    public function register(): void {
        add_action('wp_ajax_' . self::ACTION, [$this, 'handle']);
    }

    /** Nonce of one website; the same as for the bulk form of the tables. */
    public static function getNonceAction(int $siteId): string {
        return 'rrze_multisite_manager_delete_orphan_files_' . $siteId;
    }

    public function handle(): void {
        $siteId = isset($_POST['site_id']) ? absint(wp_unslash($_POST['site_id'])) : 0;
        $kind = isset($_POST['kind']) ? sanitize_key((string)wp_unslash($_POST['kind'])) : '';
        $items = isset($_POST['items']) && is_array($_POST['items']) ? array_map('sanitize_text_field', wp_unslash((array)$_POST['items'])) : [];

        // Files without a media library entry: administrators. Media library
        // entries: also editors; each entry is checked with delete_post.
        if (!($kind === 'attachment' ? $this->permissions->canDeleteAttachments($siteId) : $this->permissions->canDeleteFiles($siteId))) {
            wp_send_json_error(['message' => __('You are not allowed to delete upload files.', 'rrze-multisite-manager')], 403);
        }

        check_ajax_referer(self::getNonceAction($siteId), 'nonce');

        $items = $this->normalizeItems($kind, $items);

        if ($siteId <= 0 || $items === null) {
            wp_send_json_error(['message' => __('Invalid request.', 'rrze-multisite-manager')], 400);
        }

        wp_send_json_success(['results' => $this->deleteItems($siteId, $kind, $items)]);
    }

    /**
     * Valid kind and at most one step of non-empty entries; null otherwise.
     *
     * @param list<string> $items
     * @return list<string>|null
     */
    public function normalizeItems(string $kind, array $items): ?array {
        $normalized = [];
        $item = '';

        if (!in_array($kind, ['file', 'attachment'], true)) {
            return null;
        }

        foreach ($items as $item) {
            $item = trim((string)$item);

            if ($item === '' || ($kind === 'attachment' && absint($item) <= 0)) {
                continue;
            }

            $normalized[] = $kind === 'attachment' ? (string)absint($item) : $item;
        }

        $normalized = array_values(array_unique($normalized));

        return $normalized === [] || count($normalized) > Config::STORAGE_BULK_DELETE_STEP_SIZE ? null : $normalized;
    }

    /**
     * @param list<string> $items
     * @return list<array{item: string, deleted: bool, message: string, kept: list<string>}>
     */
    public function deleteItems(int $siteId, string $kind, array $items): array {
        $results = [];
        $index = 0;
        $item = '';
        $result = [];
        $kept = [];
        $leftover = [];
        // One step, one website switch and one write of the stored result.
        $deleted = (array)$this->metrics->deleteSiteStorageItems($siteId, $kind, $items);

        foreach ($items as $index => $item) {
            $result = (array)($deleted[$index] ?? []);
            $kept = [];

            // Image files kept next to a deleted media library entry are reported like skipped entries.
            foreach ((array)($result['leftovers_kept'] ?? []) as $leftover) {
                $kept[] = (string)($leftover['path'] ?? '') . ': ' . (string)($leftover['message'] ?? '');
            }

            $results[] = [
                'item' => $item,
                'deleted' => !empty($result['deleted']),
                'message' => (string)($result['message'] ?? ''),
                'kept' => $kept,
            ];
        }

        return $results;
    }
}
