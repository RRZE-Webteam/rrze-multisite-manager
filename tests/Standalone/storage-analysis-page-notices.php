<?php
/**
 * Regression for the notices and stat tile values of the storage analysis
 * page (1.4.15-20 to -25): unknown image sizes, retired stored warnings,
 * tile sizes, the metadata tab without repeated completion and with the last
 * results while a new check runs.
 * Run: php tests/Standalone/storage-analysis-page-notices.php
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
check(str_contains(renderStorageVariant(false, '', [], ['image_sizes_unknown' => true]), 'Unused image sizes were not determined') && !str_contains($overview, 'Unused image sizes were not determined'), 'Unknown image sizes need a page notice.');
check(!str_contains(renderStorageVariant(false, '', [], ['warnings' => [['type' => 'warning', 'message' => 'Es wurden 252 potenziell verwaiste Dateien mit zusammen 23 MB gefunden.'], ['type' => 'warning', 'message' => '252 potentially orphaned files with a total of 23 MB were found.']]]), 'verwaiste Dateien mit zusammen') && str_contains(renderStorageVariant(false, '', [], ['warnings' => [['type' => 'info', 'message' => 'No fixed upload limit.']]]), 'No fixed upload limit.'), 'Stored orphan warnings are no longer shown, other warnings are.');
$sizedOverview = renderStorageVariant(true, '', [], ['actual_bytes' => 2147483648, 'difference_bytes' => -24], ['site_summary' => ['name' => 'Test', 'url' => 'https://example.org/', 'storage' => ['used_bytes' => 2147483672, 'used_label' => '2 GB (last measured)']]]);
check(str_contains($sizedOverview, 'rrze-msm-stat-value">2147483648 B/2</span>') && str_contains($sizedOverview, 'Last measured: 2147483672 B/2 (-24 B)'), 'Tile sizes use two decimals from one gigabyte, the detail has no duplicated label.');
check(!str_contains($metadataComplete = renderStoragePage(false, false, 'metadata', [], ['media_metadata_analysis' => ['status' => 'complete', 'finished_at' => '2026-11-30 10:00:00', 'counts' => [], 'results' => []]]), 'was completed as part of the last storage analysis') && !str_contains($metadataComplete, 'Last completed'), 'The metadata tab repeats neither completion nor date of the status line.');

// While a new metadata check runs, the last results stay visible below the updating notice.
$updating = renderStoragePage(false, false, 'metadata', [], ['media_metadata_analysis' => ['status' => 'complete', 'is_updating' => true, 'counts' => ['images' => 1], 'results' => ['images' => [['attachment_id' => 3, 'title' => 'Bild', 'file' => 'a.jpg', 'missing' => ['alt' => true]]]]]]);
check(str_contains($updating, 'The analysis results are currently being updated.') && str_contains($updating, 'attachment_id=3'), 'The metadata tab keeps the last results while a new check runs.');
$firstRun = renderStoragePage(false, false, 'metadata', [], ['media_metadata_analysis' => ['status' => 'running', 'counts' => ['images' => 1], 'results' => []]]);
check(str_contains($firstRun, 'The analysis results are currently being updated.') && !str_contains($firstRun, '<table'), 'Without earlier results a running check shows only the notice.');

// Media library by type: stacked bars after the reference check, plain bars for analyses without split.
$split = renderStorageVariant(true, '', [], ['unused_attachment_media_types' => ['images' => ['count' => 2, 'bytes' => 300000], 'documents' => ['count' => 1, 'bytes' => 90000]], 'unregistered_image_size_variant_count' => 4, 'unregistered_image_size_variant_total_bytes' => 100000]);
check(substr_count($split, 'class="rrze-msm-stacked-bar"') === 2 && str_contains($split, 'aria-label="Image sizes no longer used: 100000 B (11 %)"') && str_contains($split, 'aria-label="Media library files without detected use: 300000 B (33 %)"') && str_contains($split, 'aria-label="In use: 500000 B (56 %)"'), 'The image bar must be split into unused sizes, unclear use and other files, each with size and share.');
check(str_contains($split, 'aria-label="Media library files without detected use: 50000 B (100 %)"') && !str_contains($split, 'aria-label="In use: 0 B'), 'A flagged part must never exceed its bar; a part of 0 has no segment.');
check(str_contains($split, 'data-rrze-msm-stacked-view="table"') && str_contains($split, '<td class="rrze-msm-col-numeric">0 B</td>') && !str_contains($split, 'rrze-msm-segmented-bar'), 'Stacked bars with table toggle; the table shows parts of 0.');
$listFile = ['path' => 'a.pdf', 'size_bytes' => 20000, 'mime_type' => 'application/pdf'];
check(str_contains(renderStorageVariant(true, '', [], ['unused_attachment_file_count' => 1, 'unused_attachment_files' => [$listFile]]), 'aria-label="Media library files without detected use: 20000 B (40 %)"'), 'A complete stored list must provide the split for older analyses.');
check(!str_contains(renderStorageVariant(true, '', [], ['unused_attachment_file_count' => 1, 'unused_attachment_files' => [$listFile]]), 'Image sizes no longer used'), 'No legend entry or column for a part that no bar has.');
check(!str_contains(renderStorageVariant(true, '', [], ['unused_attachment_file_count' => 2, 'unused_attachment_files' => [$listFile], 'unregistered_image_size_variant_total_bytes' => 100000]), 'rrze-msm-stacked-bar'), 'Analyses with a truncated list and without split keep the plain bars.');

// "Last analysis" is stored in UTC and must be converted, independent of the PHP time zone.
$timezone = date_default_timezone_get();
date_default_timezone_set('Europe/Berlin');
check(str_contains(renderStoragePage(false, false), 'Last analysis: 30.11.2026 10:00'), 'The last analysis time is read as UTC.');
date_default_timezone_set($timezone);

echo "PASS: storage analysis page notices and stat tile values.\n";
