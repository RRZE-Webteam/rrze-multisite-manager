<?php
/**
 * Regression for the storage analysis page (StorageAnalysisPage, task 1.1.3
 * stages 1 and 2). Renders the tabs with a fixed analysis for a super admin and for
 * a website admin and checks the central output:
 * - underline tabs with counters, legacy storage_tab values, file details as
 *   drilldown with a back link;
 * - overview: stat tiles, what you can do, media types, largest folders and
 *   files; possible savings only from files deletable after review;
 * - website admins see one storage value, no used-files table, no internal
 *   comparison; super admins keep their diagnosis;
 * - no "Top 10" chart, folder table with 20 rows per page and share bars;
 * - cleanup: filter links with counters, one category per view, folder and
 *   upload author filter, plugin folders;
 * - missing metadata and file details (classes since stage 3), the
 *   attachment_id parameter and the return to tab and cleanup filter;
 * - no inline script;
 * - the delete dialog carries the wording for files, media library entries
 *   and the trash setting, plus sizes on every selectable row.
 * Run: php tests/Standalone/storage-analysis-page.php
 */
declare(strict_types=1);

// Standalone CLI code: no direct web access, never inside a WordPress request.
if (!defined('ABSPATH')) {
    if (PHP_SAPI !== 'cli') {
        exit;
    }
} else {
    throw new RuntimeException('Run this test in a separate PHP process, outside WordPress.');
}
define('ABSPATH', __DIR__ . '/');

require_once dirname(__DIR__) . '/Support/StoragePageFixture.php';

$overview = renderStoragePage(false, false);
$superOverview = renderStoragePage(true, true);
$distribution = renderStoragePage(false, false, 'distribution');
$admin = renderStoragePage(false, false, 'cleanup');
$super = renderStoragePage(true, true, 'cleanup');
$adminMedia = renderStoragePage(false, false, 'cleanup', ['cleanup_filter' => 'media-unused']);
$superMedia = renderStoragePage(true, true, 'cleanup', ['cleanup_filter' => 'media-unused']);
$adminFolders = renderStoragePage(false, false, 'cleanup', ['cleanup_filter' => 'plugin-folders']);
$superUsed = renderStoragePage(true, true, 'cleanup', ['cleanup_filter' => 'used']);
$adminUsed = renderStoragePage(false, false, 'cleanup', ['cleanup_filter' => 'used']);

// Tabs: underline tabs as in the monitoring settings, counters, current tab.
check(str_contains($overview, 'rrze-msm-subtabs rrze-msm-underline-tabs') && !str_contains($overview, 'nav-tab-wrapper'), 'The tabs must use the underline tabs of the design system.');
check(str_contains($overview, 'is-active" aria-current="page" href="tools.php?page=storage&amp;site_id=7&amp;storage_tab=overview">Overview'), 'Overview must be the default tab.');
check(str_contains($overview, 'Clean up <span class="rrze-msm-subtab-count">4</span>'), 'The cleanup tab counts deletable files and media files without use.');
check(str_contains($overview, 'Missing metadata <span class="rrze-msm-subtab-count">4</span>'), 'The metadata tab counts entries with missing metadata.');
check(str_contains(renderStoragePage(false, false, 'analysis'), 'storage_tab=overview">Overview</a>') && str_contains(renderStoragePage(false, false, 'missing-metadata'), 'aria-current="page" href="tools.php?page=storage&amp;site_id=7&amp;storage_tab=metadata"'), 'Former tab values must keep working.');
$fileView = renderStoragePage(false, false, 'debug', ['return_tab' => 'cleanup']);
check(!str_contains($fileView, 'aria-current="page"') && str_contains($fileView, 'storage_tab=cleanup">') && str_contains($fileView, 'rrze-msm-storage-back'), 'File details are a drilldown with a back link to the calling tab.');

// Header: plain title for website admins, website name and address only for super admins; no description, no media library button.
check(str_contains($overview, '<h1>Storage Analysis</h1>') && !str_contains($overview, '(Test, '), 'Website admins see the plain title without website name and address.');
check(str_contains($superOverview, '<h1>Storage Analysis (Test, <a href="https://example.org/"'), 'Super admins see website name and address behind the title.');
check(!str_contains($overview, 'Diagnosis of the storage usage') && !str_contains($overview, 'Website media library'), 'Description and media library button are removed.');

// Overview: stat tiles, actions, media types, folders, files.
check(substr_count($overview, 'class="rrze-msm-stat-tile"') === 4 && str_contains($overview, '<span class="rrze-msm-stat-value">980 MB</span>'), 'The overview needs four stat tiles with the used storage.');
check(!str_contains($overview, 'Last measured') && str_contains($superOverview, 'Last measured: 1 GB (last measured) (+20 MB)'), 'Only super admins see the comparison with the last measurement.');
check(str_contains($overview, 'Possible savings</span><span class="rrze-msm-stat-value">7644 B</span>') && str_contains($overview, '4 files without detected use'), 'Possible savings add files without media library entry and media library files without detected use, like the cleanup counter.');
check(str_contains($overview, 'rrze-msm-storage-actions') && str_contains($overview, 'storage_tab=cleanup&amp;cleanup_filter=deletable') && str_contains($overview, 'storage_tab=cleanup&amp;cleanup_filter=plugin-folders') && str_contains($overview, 'storage_tab=metadata'), 'What you can do must link into the filtered cleanup tab and the metadata tab.');
check(str_contains($overview, 'rrze-msm-ranked-bars') && str_contains($overview, 'Images (30 entries)') && !str_contains($overview, 'Video files (0'), 'Media types appear as ranked bars, empty types are left out.');
check(str_contains($overview, '<a href="https://example.org/wp-admin/upload.php">Open media library</a>'), 'The media types widget links to the media library of the website.');
check(str_contains($overview, 'rrze-msm-badge-info">Incomplete</span>') && str_contains($overview, 'rrze-msm-badge-warning">Use unclear</span>') && str_contains($overview, 'rrze-msm-badge-warning">Plugin inactive</span>') && !str_contains($overview, '>Complete<'), 'Badges describe the state, not an action.');
check(str_contains($overview, 'Show storage distribution') && str_contains($overview, 'Show all largest files'), 'Folder and file widgets link to the distribution tab.');
check(!str_contains($overview, '<script'), 'The page must not contain inline JavaScript.');

// Distribution: folder table with 20 per page and share bars, largest files.
check(str_contains($distribution, 'data-table-id="top-level-directories" data-remember-state="1" data-default-per-page="20"'), 'The folder table must show 20 rows per page.');
check(str_contains($distribution, 'rrze-msm-share-bar-fill" style="width: 92%;"') && str_contains($distribution, '<span class="rrze-msm-share-value">92%</span>'), 'The share column needs a bar and the percentage as text.');
check(str_contains($distribution, 'Plugin: WS Form LITE') && str_contains($distribution, 'data-table-id="largest-files"'), 'Plugin folders are marked; the largest files follow.');

// Cleanup: filter links with counters, one category at a time, first category by default.
check(str_contains($admin, '<ul class="subsubsub">') && str_contains($admin, 'cleanup_filter=deletable" class="current" aria-current="page">No use found <span class="count">(1)</span>'), 'The cleanup tab opens the first category with hits as current filter.');
check(str_contains($admin, 'Media library without use <span class="count">(3)</span>') && str_contains($admin, 'Plugin folders <span class="count">(2)</span>'), 'Filter links need their counters.');
check(!str_contains($admin, 'cleanup_filter=used') && str_contains($super, 'cleanup_filter=used'), 'Only super admins get the filter for used media files.');
check(str_contains($admin, 'id="rrze-msm-cleanup-deletable"') && str_contains($admin, 'rrze-msm-badge-danger">No use found') && !str_contains($admin, 'data-table-id="unused-attachment-files"'), 'Only the current category is rendered, with its badge.');
check(str_contains($adminMedia, 'cleanup_filter=media-unused" class="current"') && str_contains($adminMedia, 'data-table-id="unused-attachment-files"') && !str_contains($adminMedia, 'data-table-id="orphan-files-unreferenced"'), 'The filter switches the category.');
check(!str_contains($adminUsed, 'data-table-id="used-attachment-files"') && substr_count($superUsed, 'data-table-id="used-attachment-files"') === 1, 'Website admins must not see used files, even with the filter in the URL.');
check(str_contains($admin, 'Files that may no longer be needed') && str_contains($admin, 'How was this checked?'), 'Plain-language heading and explanation are missing.');

// Delete dialog: wording, trash flag and sizes; only where something can be deleted.
check(str_contains($adminMedia, 'data-media-trash="0"') && str_contains($superMedia, 'data-media-trash="1"'), 'The dialog must carry the MEDIA_TRASH state.');
check(str_contains($admin, 'data-message-file=') && str_contains($admin, 'data-message-attachment-trash=') && str_contains($admin, 'id="rrze-msm-orphan-file-delete-limits"'), 'The dialog needs the wording for files, attachments, trash and the limits note.');
check(str_contains($adminMedia, 'name="attachment_ids[]" value="9" data-size-bytes="4096"') && str_contains($adminMedia, 'data-selection-name="attachment_ids[]"'), 'Selectable media rows need their size.');
check(str_contains($admin, 'name="relative_paths[]" value="2026/11/a.pdf" data-size-bytes="2048"') && str_contains($admin, 'rrze-msm-open-orphan-file-delete-modal'), 'Selectable file rows need their size and a delete action.');
// Bulk deletion (1.4.15-53): steps via AJAX, progress, category, "select all matches", outdated analysis.
check(str_contains($admin, 'data-bulk-action="rrze_msm_bulk_delete_storage_files"') && str_contains($admin, 'data-step-size="25"') && str_contains($admin, 'role="progressbar"') && str_contains($admin, 'id="rrze-msm-bulk-delete-status" aria-live="polite"') && str_contains($admin, 'Cancel after this step'), 'The delete dialog runs bulk deletions in steps with progress, live status and cancel.');
check(str_contains($admin, 'data-category="No use found"') && str_contains($adminMedia, 'data-category="Media library without use"'), 'The bulk button names the cleanup category for the dialog.');
check(str_contains($admin, 'class="rrze-msm-select-matches" hidden data-stale="0"') && str_contains($admin, 'Select all %1$s matches of this category (%2$s)'), 'Deletable tables offer "select all matches".');
$staleAdmin = renderStoragePage(false, false, 'cleanup', [], ['storage_analysis_stale' => 'age']);
check(str_contains($staleAdmin, 'data-stale="1"') && str_contains($staleAdmin, 'The analysis is older than 14 days.'), 'An outdated analysis locks "select all matches" and shows a warning.');
check(str_contains(renderStoragePage(false, false, 'cleanup', [], ['storage_analysis_stale' => 'content']), 'Content of this website has changed since the analysis.'), 'Content changed after the analysis is named as reason.');
check(!str_contains($admin, 'The analysis is older than') && !str_contains($adminFolders, 'rrze-msm-select-matches'), 'Without outdated analysis or selection there is neither warning nor selection bar.');
check(!str_contains($overview, 'rrze-msm-orphan-file-delete-modal') && !str_contains($adminFolders, 'id="rrze-msm-orphan-file-delete-modal"'), 'The delete dialog belongs to deletable categories only.');

// Folder and upload author filter (WordPress style, one Filter button).
check(str_contains($adminMedia, 'data-sort-key="folder"') && str_contains($adminMedia, '<tr data-folder="2025" data-author="No upload author"'), 'Rows need folder and upload author.');
check(str_contains($adminMedia, 'class="rrze-msm-site-table-folder-filter"') && str_contains($adminMedia, 'rrze-msm-site-table-folder-filter-apply'), 'The folder filter with its button is missing.');
check(str_contains($adminMedia, '<option value="2026">2026 (1 file, 4096 B)</option>') && str_contains($adminMedia, '<option value="2025">2025 (2 files, 1500 B)</option>'), 'Folder options need count and size per folder.');
check(strpos($adminMedia, '<option value="2026">') < strpos($adminMedia, '<option value="2025">'), 'Folders must be listed newest first.');

// Plugin folders: listed with status, deletable only when inactive.
check(str_contains($adminFolders, 'id="rrze-msm-cleanup-plugin-folders"'), 'Plugin folders must be listed.');
check(substr_count($adminFolders, 'name="action" value="rrze_multisite_manager_delete_plugin_folder"') === 1 && str_contains($adminFolders, 'name="folder" value="ws-form"') && !str_contains($adminFolders, 'name="folder" value="elementor"'), 'Only the folder of an inactive plugin may offer deletion.');
check(str_contains($adminFolders, 'name="confirm_delete" value="1" required') && str_contains($adminFolders, 'Not deletable while the plugin is active'), 'Deleting needs the confirmation; active plugins explain why not.');

// Missing metadata (stage 3: class instead of template).
$metadataData = ['media_metadata_analysis' => ['status' => 'complete', 'finished_at' => '2026-12-01 10:00:00', 'counts' => ['images' => 1, 'documents' => 0], 'results' => ['images' => [
    ['attachment_id' => 12, 'title' => 'Campus', 'missing_count' => 2, 'modified_timestamp' => 100, 'modified_label' => '1.12.2026', 'preview_url' => 'https://example.org/c.jpg', 'fields' => ['alt' => false, 'caption' => true, 'description' => false]],
]]]];
$metadata = renderStoragePage(false, false, 'metadata', [], $metadataData);
check(str_contains($metadata, 'data-table-id="media-metadata-images" data-remember-state="1"') && str_contains($metadata, 'Images with missing metadata') && !str_contains($metadata, 'Documents with missing metadata'), 'The metadata tab lists only categories with entries.');
check(str_contains($metadata, 'storage_tab=file&amp;attachment_id=12&amp;return_tab=metadata') && str_contains($metadata, 'post.php?post=12&amp;action=edit'), 'Metadata rows link to the file details (attachment_id) and to the editor.');
check(substr_count($metadata, 'rrze-msm-media-metadata-missing') === 2 && substr_count($metadata, 'rrze-msm-media-metadata-present') === 1, 'Missing and present fields must be marked per row.');
check(str_contains(renderStoragePage(false, false, 'metadata', [], ['media_metadata_analysis' => ['status' => 'idle']]), 'will be checked with the next scheduled storage analysis'), 'Without a metadata check the tab explains when it runs.');

// File details (stage 3: class instead of template).
$detailsData = ['debug_attachment_id' => 12, 'attachment_debug' => [
    'attachment_id' => 12, 'title' => 'Campus', 'mime_type' => 'image/jpeg', 'exists' => true, 'is_image' => true, 'file_exists' => true,
    'file_url' => 'https://example.org/c.jpg', 'normalized_path' => '2026/12/c.jpg', 'metadata_fields' => ['alternative_text' => ''],
    'image_size_variants' => [['slug' => 'thumbnail', 'width' => 150, 'height' => 150, 'size_label' => '8 KB', 'file_url' => 'https://example.org/c-150x150.jpg']],
    'matches_without_code' => [['post_type' => 'page', 'title' => 'Home', 'edit_url' => 'https://example.org/wp-admin/post.php?post=2', 'matches_label' => '1']],
]];
$fileAdmin = renderStoragePage(false, false, 'file', ['return_tab' => 'cleanup', 'cleanup_filter' => 'media-unused'], $detailsData);
$fileSuper = renderStoragePage(true, false, 'file', [], $detailsData);
check(str_contains($fileAdmin, 'storage_tab=cleanup&amp;cleanup_filter=media-unused">') && str_contains($fileAdmin, 'name="return_tab" value="cleanup"') && str_contains($fileAdmin, 'name="cleanup_filter" value="media-unused"'), 'The file details return to the tab and filter they were opened from, also after a new search.');
check(str_contains($fileAdmin, 'type="hidden" id="rrze-msm-debug-attachment-id" name="attachment_id"') && str_contains($fileAdmin, 'Open media details'), 'Website admins need a way to open a search result.');
check(str_contains($fileSuper, 'type="number" min="1" value="12"') && str_contains($fileSuper, 'Normalized path') && !str_contains($fileAdmin, 'Normalized path') && !str_contains($fileAdmin, 'In attachment index'), 'Only super admins see the ID field and the diagnosis rows.');
check(str_contains($fileAdmin, '<th scope="row">Alternative text</th><td>Not set</td>') && str_contains($fileAdmin, '<code>thumbnail</code>') && str_contains($fileAdmin, '>Home</a>') && str_contains($fileAdmin, 'alt="Campus"'), 'The file details show metadata, variants, references and the preview.');
check(str_contains(renderStoragePage(false, false, 'file', [], ['attachment_debug' => ['error' => 'Not found.']]), 'rrze-msm-notice is-error'), 'Errors of the file details use the notice of the design system.');

// Without completed reference check: no cleanup categories, only candidates; no savings and no cleanup counter.
$pending = ['orphan_analysis_state' => 'running'];
$pendingData = ['storage_analysis_status' => ['orphan' => ['status' => 'running']]];
$pendingOverview = renderStorageVariant(false, '', [], $pending, $pendingData);
$pendingCleanup = renderStorageVariant(false, 'cleanup', [], $pending, $pendingData);
check(str_contains($pendingOverview, 'Reference check pending') && !str_contains($pendingOverview, 'Reference check complete'), 'The status line must show the pending reference check.');
check(str_contains($pendingOverview, 'Possible savings</span><span class="rrze-msm-stat-value">–</span>') && str_contains($pendingOverview, 'Known after the reference check'), 'Without reference check the savings are unknown.');
check(str_contains($pendingOverview, 'Please check back in a few minutes.') && str_contains(renderStorageVariant(false, '', [], $pending, ['storage_analysis_status' => ['orphan' => ['status' => 'idle']]]), 'It is not yet known which files are no longer needed.') && !str_contains($pendingOverview, 'cleanup_filter=deletable') && !str_contains($pendingOverview, 'cleanup_filter=media-unused'), 'Without reference check the overview offers no deletable categories.');
check(!str_contains($pendingOverview, 'Clean up <span class="rrze-msm-subtab-count">'), 'Without reference check the cleanup tab has no counter.');
check(str_contains($pendingCleanup, 'cleanup_filter=candidates') && !str_contains($pendingCleanup, 'cleanup_filter=deletable') && !str_contains($pendingCleanup, 'cleanup_filter=in-use'), 'Without reference check the cleanup tab lists only candidates.');
check(str_contains(renderStorageVariant(false, 'cleanup', ['cleanup_filter' => 'candidates'], $pending, $pendingData), '>Not checked yet</span>'), 'Candidates carry the badge for unchecked files.');
check(str_contains(renderStorageVariant(false, 'cleanup', ['cleanup_filter' => 'variants'], $pending + ['unregistered_image_size_variant_count' => 2], $pendingData), 'Only after the reference check is complete can the page say whether these image variants are still used.'), 'Image sizes need a hint while the reference check is pending.');

// Truncated lists: hint with totals, request form only for those who may start an analysis, partial sums marked.
$truncated = ['orphan_files_truncated' => true, 'orphan_file_count' => 900, 'orphan_files_limit' => 250, 'unused_attachment_file_count' => 10, 'unregistered_image_size_variants_truncated' => true, 'unregistered_image_size_variant_count' => 2];
$requestData = ['storage_analysis_request_action' => 'admin-post.php', 'can_request_storage_analysis' => true];
$truncatedDeletable = renderStorageVariant(true, 'cleanup', ['cleanup_filter' => 'deletable'], $truncated, $requestData);
check(str_contains($truncatedDeletable, '900 potentially orphaned files were found. For performance reasons, only the 250 largest files are checked') && str_contains($truncatedDeletable, 'value="rrze_multisite_manager_request_site_storage_analysis"'), 'Truncated orphan lists need the hint and the request form.');
check(!str_contains(renderStorageVariant(false, 'cleanup', ['cleanup_filter' => 'deletable'], $truncated), 'rrze-msm-storage-request-form'), 'Without permission to request an analysis there is no request form.');
check(str_contains(renderStorageVariant(false, 'cleanup', ['cleanup_filter' => 'media-unused'], $truncated), 'Showing the 3 newest of 10 media files without detected references.'), 'Truncated media lists name shown and total entries.');
check(str_contains(renderStorageVariant(false, 'cleanup', ['cleanup_filter' => 'variants'], $truncated), 'this list is limited to the largest detected image variants'), 'Truncated image size lists need a hint.');
check(str_contains(renderStorageVariant(false, '', [], $truncated), '(largest files checked)'), 'Partial sums in the overview are marked.');
check(str_contains(renderStorageVariant(false, '', [], ['result_truncated' => true]), 'Some analysis details were shortened or omitted.') && str_contains(renderStorageVariant(false, '', [], ['result_truncated' => true, 'requires_reanalysis' => true]), 'Run the analysis again to restore its details.'), 'Shortened stored results need a page notice.');
check(str_contains(renderStoragePage(false, false, 'metadata', [], ['media_metadata_analysis' => ['status' => 'complete', 'result_truncated' => true, 'counts' => [], 'results' => []]]), 'Some analysis details were shortened or omitted.'), 'Shortened metadata results need a notice.');

// Errors: page-level error notice, no stat tiles, tabs fall back to the missing-analysis hint.
$failed = ['storage_analysis_ready' => false, 'storage_analysis' => ['error' => 'Scan failed.']];
$failedOverview = renderStoragePage(false, false, '', [], $failed);
check(str_contains($failedOverview, 'rrze-msm-notice is-error') && str_contains($failedOverview, 'Scan failed.') && !str_contains($failedOverview, 'rrze-msm-stat-tile') && !str_contains($failedOverview, 'There is no completed storage analysis'), 'A failed analysis shows its error once and no key figures.');
check(str_contains(renderStoragePage(false, false, 'cleanup', [], $failed), 'There is no completed storage analysis') && str_contains(renderStoragePage(false, false, 'distribution', [], $failed), 'There is no completed storage analysis'), 'Tabs without analysis show the missing-analysis hint.');
check(str_contains(renderStoragePage(false, false, '', [], ['storage_analysis_ready' => false, 'storage_analysis' => []]), 'There is no completed storage analysis'), 'Without analysis and error the overview names the missing analysis.');
check(str_contains(renderStoragePage(false, false, 'cleanup', [], ['orphan_file_error' => 'File%20could%20not%20be%20deleted.']), 'File could not be deleted.'), 'Delete errors from the redirect are decoded and shown.');

// "Back to website details" only when opened from the website details (marker from=site-details), not via menu or website search.
$pageUrlsConfig = (new ReflectionClass(RRZE\MultisiteManager\Config::class))->newInstanceWithoutConstructor();
(new ReflectionProperty(RRZE\MultisiteManager\Config::class, 'config'))->setValue($pageUrlsConfig, ['menu_settings' => []]);
$pageUrls = new RRZE\MultisiteManager\StorageAnalysisPage\PageUrls($pageUrlsConfig);
$_GET = [];
check(str_contains($pageUrls->getNetworkUrlFromSiteDetails(7), 'from=site-details') && !$pageUrls->isFromSiteDetails() && !str_contains($pageUrls->getNetworkBaseUrl(), 'from='), 'Without marker the page must not offer the way back to the website details.');
$_GET = ['from' => 'site-details'];
check($pageUrls->isFromSiteDetails() && str_contains($pageUrls->getNetworkBaseUrl(), 'from=site-details'), 'The marker must survive the tab links.');
check(!str_contains($overview, 'Back to website details') && preg_match('~<a class="button button-secondary rrze-msm-back-to-site" href="[^"]+">Back to website details</a><button type="button" class="button button-secondary rrze-msm-mode-toggle"~', renderStoragePage(true, false, '', [], ['site_details_url' => 'admin.php?page=details&site_id=7'])) === 1, 'The back button depends on the website details URL and sits right before the colour mode button.');

// Editor view (task 1.1.5): only media library categories; checkbox and
// delete link only for entries with delete_post; note on what they may delete.
$GLOBALS['test_caps'] = ['upload_files', 'edit_others_posts', 'delete_post'];
$GLOBALS['test_denied_posts'] = [8];
$editorData = ['can_delete_storage_files' => false, 'can_delete_storage_attachments' => true, 'is_local_editor_view' => true];
$editorMedia = renderStoragePage(false, false, 'cleanup', ['cleanup_filter' => 'media-unused'], $editorData);
$editorDeletable = renderStoragePage(false, false, 'cleanup', ['cleanup_filter' => 'deletable'], $editorData);
check(!str_contains($editorMedia, 'cleanup_filter=deletable') && !str_contains($editorMedia, 'cleanup_filter=plugin-folders') && str_contains($editorMedia, 'id="rrze-msm-cleanup-media-unused"'), 'Editors see only the media library categories.');
check(!str_contains($editorDeletable, 'data-table-id="orphan-files-unreferenced"'), 'Editors must not see files without media library entry, even with the filter in the URL.');
check(str_contains($editorMedia, 'name="attachment_ids[]" value="9"') && !str_contains($editorMedia, 'name="attachment_ids[]" value="8"'), 'An entry without delete_post has no checkbox.');
check(substr_count($editorMedia, 'rrze-msm-open-unused-attachment-delete-modal') === 2, 'Only entries with delete_post get the delete link.');
check(str_contains($editorMedia, 'id="rrze-msm-orphan-file-delete-modal"') && str_contains($editorMedia, 'Files without a media library entry are cleaned up by the administrators'), 'Editors get the delete dialog and the note on their rights.');
check(!str_contains($adminMedia, 'Files without a media library entry are cleaned up by the administrators'), 'Administrators do not get the editor note.');
$editorNoAttachments = renderStoragePage(false, false, 'cleanup', ['cleanup_filter' => 'media-unused'], array_merge($editorData, ['can_delete_storage_attachments' => false]));
check(!str_contains($editorNoAttachments, 'name="attachment_ids[]"') && !str_contains($editorNoAttachments, 'id="rrze-msm-orphan-file-delete-modal"'), 'Without the right to delete attachments there is no selection and no dialog.');
$editorRequest = renderStoragePage(false, false, '', [], array_merge($editorData, ['site_storage_analysis_is_site_context' => true, 'show_analysis_request_notice' => true, 'storage_analysis_is_configured' => false, 'network_administrator_email' => 'webteam@example.test']));
check(str_contains($editorRequest, 'To request one, please email <a href="mailto:webteam@example.test">webteam@example.test</a>.'), 'Editors also see the request notice with the configured address as mailto link (text only, no action).');
check(!str_contains($editorRequest, 'rrze_multisite_manager_request_site_storage_analysis'), 'Editors get no request form.');
unset($GLOBALS['test_caps'], $GLOBALS['test_denied_posts']);

echo "PASS: storage analysis page renders underline tabs with counters, the overview with stat tiles and widgets, the distribution and the cleanup tab with filter links, file tables and its delete dialog.\n";
