<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

defined('ABSPATH') || exit;

/**
 * Data of one request of the storage analysis page: website, stored
 * analysis, status, current tab, URLs and the totals per cleanup category.
 * Built by StorageAnalysisPage from the data Dashboard collects.
 */
class PageContext {
    public const TABS = ['overview', 'distribution', 'cleanup', 'metadata'];
    /** The file details are a drilldown view, not a tab. */
    public const FILE_VIEW = 'file';
    /** Former values of storage_tab, kept so bookmarks keep working. */
    protected const LEGACY_TABS = [
        'analysis' => 'overview',
        'missing-metadata' => 'metadata',
        'debug' => self::FILE_VIEW,
    ];

    protected array $data;
    protected Permissions $permissions;
    protected string $view;
    protected ?array $categoryTotals = null;

    public function __construct(array $data, Permissions $permissions, string $requestedView) {
        $this->data = $data;
        $this->permissions = $permissions;
        $this->view = self::resolveView($requestedView);
    }

    /** Current tab or the file view; unknown values open the overview. */
    public static function resolveView(string $requested): string {
        $requested = sanitize_key($requested);

        if (isset(self::LEGACY_TABS[$requested])) {
            return self::LEGACY_TABS[$requested];
        }

        if ($requested === self::FILE_VIEW || in_array($requested, self::TABS, true)) {
            return $requested;
        }

        return 'overview';
    }

    public function getView(): string {
        return $this->view;
    }

    public function get(string $key, mixed $fallback = null): mixed {
        return $this->data[$key] ?? $fallback;
    }

    /** @return array<string, mixed> */
    public function getData(): array {
        return $this->data;
    }

    public function getPermissions(): Permissions {
        return $this->permissions;
    }

    public function getSiteId(): int {
        return (int)($this->data['site_id'] ?? 0);
    }

    /** @return array<string, mixed> */
    public function getAnalysis(): array {
        return is_array($this->data['storage_analysis'] ?? null) ? $this->data['storage_analysis'] : [];
    }

    public function isAnalysisReady(): bool {
        return !empty($this->data['storage_analysis_ready']);
    }

    /** Reference check finished: only then the cleanup categories are reliable. */
    public function isReferenceCheckComplete(): bool {
        $status = is_array($this->data['storage_analysis_status']['orphan'] ?? null) ? $this->data['storage_analysis_status']['orphan'] : [];

        return (($this->getAnalysis()['orphan_analysis_state'] ?? '') === 'complete')
            || (string)($status['status'] ?? '') === 'complete';
    }

    /** An analysis of this website is running (scheduler run or one of its phases). */
    public function isAnalysisRunning(): bool {
        $status = is_array($this->data['storage_analysis_status'] ?? null) ? $this->data['storage_analysis_status'] : [];

        return !empty(((array)($this->data['storage_analysis_scheduler_status'] ?? []))['is_running'])
            || (string)($status['base']['status'] ?? '') === 'running'
            || (string)($status['orphan']['status'] ?? '') === 'running';
    }

    public function getUpdatingText(): string {
        return __('The analysis results are currently being updated. Please check back in a few minutes.', 'rrze-multisite-manager');
    }

    /**
     * Notice while the reference check is missing: plain words for what the
     * user can do, depending on whether an analysis is running.
     */
    public function getPendingReferenceCheckText(): string {
        return $this->isAnalysisRunning()
            ? $this->getUpdatingText()
            : __('It is not yet known which files are no longer needed. This is determined automatically by the next analysis.', 'rrze-multisite-manager');
    }

    public function getUrl(string $view, array $args = []): string {
        return add_query_arg(
            array_merge(['site_id' => $this->getSiteId(), 'storage_tab' => $view], $args),
            (string)($this->data['site_storage_analysis_base_url'] ?? '')
        );
    }

    /** Details of a media file; the back link returns to $returnTab (and the current cleanup filter). */
    public function getFileDetailsUrl(int $attachmentId, string $returnTab = ''): string {
        $args = ['attachment_id' => $attachmentId];

        if ($attachmentId <= 0) {
            return '';
        }

        if ($returnTab !== '' && $returnTab !== self::FILE_VIEW) {
            $args['return_tab'] = $returnTab;
        }

        if ($returnTab === 'cleanup' && $this->getRequestedCleanupFilter() !== '') {
            $args['cleanup_filter'] = $this->getRequestedCleanupFilter();
        }

        return $this->getUrl(self::FILE_VIEW, $args);
    }

    /** Cleanup category from the request (cleanup_filter), not yet checked against the visible ones. */
    public function getRequestedCleanupFilter(): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display parameter (cleanup category).
        return isset($_GET['cleanup_filter']) ? sanitize_key((string)wp_unslash($_GET['cleanup_filter'])) : '';
    }

    /**
     * Totals per cleanup category the user may see: count, bytes and
     * whether the count covers only the checked (largest) files. Empty
     * until the reference check is complete, except image variants, which
     * the base analysis already counts.
     *
     * @return array<string, array{count: int, bytes: int, partial: bool}>
     */
    public function getCategoryTotals(): array {
        if ($this->categoryTotals !== null) {
            return $this->categoryTotals;
        }

        $analysis = $this->getAnalysis();
        $siteId = $this->getSiteId();
        $totals = [];

        if ($this->isAnalysisReady() && $this->isReferenceCheckComplete()) {
            $totals['deletable'] = $this->sumRows((array)($analysis['orphan_files_without_content_matches'] ?? []), !empty($analysis['orphan_files_truncated']));
            $totals['media-unused'] = [
                'count' => (int)($analysis['unused_attachment_file_count'] ?? 0),
                'bytes' => (int)($analysis['unused_attachment_total_bytes'] ?? 0),
                'partial' => false,
            ];
            $totals['in-use'] = $this->sumRows((array)($analysis['orphan_files_found_in_content'] ?? []), !empty($analysis['orphan_files_truncated']));
            $totals['used'] = $this->sumRows((array)($analysis['used_attachment_files'] ?? []), false);
        } elseif ($this->isAnalysisReady()) {
            // Before the reference check only candidates exist.
            $totals['candidates'] = $this->sumRows((array)($analysis['largest_orphan_files'] ?? []), !empty($analysis['orphan_files_truncated']));
        }

        if ($this->isAnalysisReady()) {
            $totals['variants'] = [
                'count' => (int)($analysis['unregistered_image_size_variant_count'] ?? 0),
                'bytes' => (int)($analysis['unregistered_image_size_variant_total_bytes'] ?? 0),
                'partial' => false,
            ];
            $totals['plugin-folders'] = $this->sumPluginFolders((array)($analysis['plugin_upload_folders'] ?? []));
        }

        foreach (array_keys($totals) as $category) {
            if (!$this->permissions->canSeeCategory((string)$category, $siteId)) {
                unset($totals[$category]);
            }
        }

        $this->categoryTotals = $totals;

        return $totals;
    }

    /**
     * Counter of the cleanup tab: files the user can act on (deletable after
     * review and media library files without detected use). Null while the
     * reference check is not complete.
     */
    public function getCleanupCount(): ?int {
        $totals = $this->getCategoryTotals();

        if (!isset($totals['media-unused'])) {
            return null;
        }

        return (int)($totals['deletable']['count'] ?? 0) + (int)$totals['media-unused']['count'];
    }

    /** Counter of the metadata tab: entries with missing metadata, or null. */
    public function getMetadataCount(): ?int {
        $metadata = is_array($this->data['media_metadata_analysis'] ?? null) ? $this->data['media_metadata_analysis'] : [];

        if ((string)($metadata['status'] ?? '') !== 'complete') {
            return null;
        }

        return (int)array_sum(array_map('intval', (array)($metadata['counts'] ?? [])));
    }

    /** @param array<int, mixed> $rows */
    protected function sumRows(array $rows, bool $partial): array {
        $count = 0;
        $bytes = 0;
        $row = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }

            $count++;
            $bytes += (int)($row['size_bytes'] ?? 0);
        }

        return ['count' => $count, 'bytes' => $bytes, 'partial' => $partial];
    }

    /** Folders of plugins that are no longer active and can be deleted. */
    protected function sumPluginFolders(array $folders): array {
        $count = 0;
        $bytes = 0;
        $folder = [];

        foreach ($folders as $folder) {
            if (!is_array($folder) || empty($folder['deletable'])) {
                continue;
            }

            $count++;
            $bytes += (int)($folder['size_bytes'] ?? 0);
        }

        return ['count' => $count, 'bytes' => $bytes, 'partial' => false];
    }
}
