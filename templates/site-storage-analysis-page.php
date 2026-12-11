<?php
defined('ABSPATH') || exit;
// phpcs:ignoreFile WordPress.Security.EscapeOutput.OutputNotEscaped -- Template outputs trusted internal admin markup fragments.
?>
<div class="wrap rrze-multisite-manager-admin <?php echo esc_attr($mode_class); ?>">
    <?php
    $storageAttachmentAuthorLabel = static function (array $row): string {
        $attachmentId = absint($row['attachment_id'] ?? 0);
        $author = is_array($row['upload_author'] ?? null) ? $row['upload_author'] : [];
        $label = trim((string)($author['label'] ?? ''));

        if ($label !== '') {
            return $label;
        }

        return $attachmentId > 0
            ? __('No upload author', 'rrze-multisite-manager')
            : __('Not registered in media library', 'rrze-multisite-manager');
    };
    $storageMediaHoverActions = static function (array $row, string $detailsUrl = ''): string {
        $actions = [];
        $editUrl = (string)($row['media_edit_url'] ?? '');
        $fileUrl = (string)($row['file_url'] ?? '');

        if ($detailsUrl !== '') {
            $actions[] = '<span class="view"><a href="' . esc_url($detailsUrl) . '">' . esc_html__('Details', 'rrze-multisite-manager') . '</a></span>';
        }

        if ($editUrl !== '') {
            $actions[] = '<span class="edit"><a href="' . esc_url($editUrl) . '">' . esc_html__('Edit', 'rrze-multisite-manager') . '</a></span>';
        }

        if ($fileUrl !== '') {
            $actions[] = '<span class="view"><a href="' . esc_url($fileUrl) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Open file', 'rrze-multisite-manager') . '</a></span>';
        }

        return implode(' | ', $actions);
    };
    ?>
    <div class="rrze-msm-page-shell">
        <?php if (!empty($storage_analysis['result_truncated'])) { ?>
            <div class="notice notice-warning"><p><?php echo !empty($storage_analysis['requires_reanalysis']) ? esc_html__('The stored analysis exceeded its storage limit. Run the analysis again to restore its details.', 'rrze-multisite-manager') : esc_html__('Some analysis details were shortened or omitted. Summary totals are unchanged.', 'rrze-multisite-manager'); ?></p></div>
        <?php } ?>
        <div class="rrze-msm-page-header">
            <div>
                <h1><?php echo esc_html__('Storage Analysis', 'rrze-multisite-manager'); ?></h1>
                <p><?php echo esc_html__('Diagnosis of the storage usage of a single website based on its uploads directory.', 'rrze-multisite-manager'); ?></p>
            </div>
            <div class="rrze-msm-header-controls">
                <?php if (empty($site_storage_analysis_is_site_context) && !empty($site_summary)) { ?>
                    <div class="rrze-msm-site-header-search">
                        <label class="screen-reader-text" for="rrze-msm-site-search"><?php echo esc_html__('Search website', 'rrze-multisite-manager'); ?></label>
                        <input id="rrze-msm-site-search" class="regular-text" type="search" placeholder="<?php echo esc_attr($site_search_placeholder); ?>" autocomplete="off">
                        <div class="rrze-msm-site-search-results" id="rrze-msm-site-search-results"></div>
                    </div>
                <?php } ?>
                <button type="button" class="button button-secondary rrze-msm-mode-toggle" data-next-mode="<?php echo esc_attr($mode_class === 'rrze-msm-mode-dark' ? 'light' : 'dark'); ?>">
                    <?php echo esc_html($mode_toggle_label); ?>
                </button>
            </div>
        </div>

        <?php if (empty($site_summary)) { ?>
            <section class="rrze-msm-detail-search-entry">
                <div class="rrze-msm-detail-search-entry-inner">
                    <label class="screen-reader-text" for="rrze-msm-site-search"><?php echo esc_html__('Search website', 'rrze-multisite-manager'); ?></label>
                    <input id="rrze-msm-site-search" class="regular-text" type="search" placeholder="<?php echo esc_attr($site_search_placeholder); ?>" autocomplete="off">
                    <div class="rrze-msm-site-search-results" id="rrze-msm-site-search-results"></div>
                </div>
            </section>
        <?php } ?>

        <?php if (!empty($site_summary)) { ?>
            <?php
            $orphanStatus = is_array($storage_analysis_status['orphan'] ?? null) ? (array)$storage_analysis_status['orphan'] : [];
            $orphanState = (string)($orphanStatus['status'] ?? 'idle');
            $orphanAnalysisComplete = (($storage_analysis['orphan_analysis_state'] ?? '') === 'complete') || $orphanState === 'complete';
            $storageAnalysisTasksAllowed = !empty($storage_analysis_tasks_allowed);
            $schedulerStatus = is_array($storage_analysis_scheduler_status ?? null) ? $storage_analysis_scheduler_status : [];
            $nextScheduledRunTimestamp = (int)($schedulerStatus['next_run_timestamp'] ?? 0);
            $lastAnalysisCompletedAt = (string)($schedulerStatus['last_completed_at'] ?? '');
            if ($lastAnalysisCompletedAt === '') {
                $lastAnalysisCompletedAt = (string)($storage_analysis['generated_at'] ?? ($storage_analysis_status['cached_generated_at'] ?? ''));
            }

            $storageTab = isset($_GET['storage_tab']) ? sanitize_key((string)wp_unslash($_GET['storage_tab'])) : 'analysis';
            $storageTab = in_array($storageTab, ['analysis', 'debug', 'missing-metadata'], true) ? $storageTab : 'analysis';
            $storageAnalysisScheduled = isset($_GET['storage_analysis_scheduled']) ? sanitize_key((string)wp_unslash($_GET['storage_analysis_scheduled'])) : '';
            $analysisTabUrl = add_query_arg(['site_id' => (int)$site_id, 'storage_tab' => 'analysis'], $site_storage_analysis_base_url);
            $debugTabUrl = add_query_arg(['site_id' => (int)$site_id, 'storage_tab' => 'debug'], $site_storage_analysis_base_url);
            $missingMetadataTabUrl = add_query_arg(['site_id' => (int)$site_id, 'storage_tab' => 'missing-metadata'], $site_storage_analysis_base_url);
            $siteStorageLabel = (string)($site_summary['storage']['used_label'] ?? __('Unknown', 'rrze-multisite-manager'));
            $unregisteredImageSizeVariants = (array)($storage_analysis['largest_unregistered_image_size_variants'] ?? []);
            $unregisteredImageSizeVariantResults = array_merge(
                (array)($storage_analysis['unregistered_image_size_variants_found_in_content'] ?? []),
                (array)($storage_analysis['unregistered_image_size_variants_without_content_matches'] ?? [])
            );
            $unregisteredImageSizeVariantResultsByPath = [];

            foreach ($unregisteredImageSizeVariantResults as $unregisteredImageSizeVariantResult) {
                if (!is_array($unregisteredImageSizeVariantResult) || empty($unregisteredImageSizeVariantResult['path'])) {
                    continue;
                }

                $unregisteredImageSizeVariantResultsByPath[(string)$unregisteredImageSizeVariantResult['path']] = $unregisteredImageSizeVariantResult;
            }
            ?>
            <?php if (!empty($site_storage_analysis_is_site_context) && !is_super_admin() && !empty($show_analysis_request_notice) && empty($storage_analysis_is_configured)) { ?>
                <div class="notice notice-info inline"><p><?php
                /* translators: %s: network administrator email address. */
                echo esc_html(sprintf(__('No storage analysis is currently configured for this website. To request one, please email %s.', 'rrze-multisite-manager'), (string)$network_administrator_email));
                ?></p></div>
            <?php } ?>
            <?php if (!empty($orphan_file_error)) { ?>
                <section class="rrze-msm-widget rrze-msm-widget-span-12">
                    <div class="notice notice-error inline">
                        <p><?php echo esc_html(rawurldecode((string)$orphan_file_error)); ?></p>
                    </div>
                </section>
            <?php } ?>

            <section class="rrze-msm-widget rrze-msm-widget-span-12 rrze-msm-site-details-hero">
                <header class="rrze-msm-widget-header">
                    <h2><?php echo esc_html((string)($site_summary['name'] ?? '')); ?></h2>
                    <p><a href="<?php echo esc_url((string)($site_summary['url'] ?? '')); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html((string)($site_summary['url'] ?? '')); ?></a></p>
                </header>
                <div class="rrze-msm-site-details-hero-grid">
                    <div class="rrze-msm-site-details-logo">
                        <?php if (!empty($site_summary['branding']['url'])) { ?>
                            <img src="<?php echo esc_url((string)$site_summary['branding']['url']); ?>" alt="<?php echo esc_attr((string)($site_summary['name'] ?? '')); ?>">
                        <?php } else { ?>
                            <span class="rrze-msm-site-branding-empty"><?php echo esc_html__('No logo', 'rrze-multisite-manager'); ?></span>
                        <?php } ?>
                    </div>
                    <div class="rrze-msm-site-details-meta">
                    <div class="rrze-msm-site-details-meta-item">
                        <strong><?php echo esc_html__('Website details', 'rrze-multisite-manager'); ?></strong>
                        <div class="rrze-msm-site-actions">
                            <?php if (!empty($site_details_url)) { ?>
                                <a class="button button-secondary" href="<?php echo esc_url($site_details_url); ?>"><?php echo esc_html__('Back to website details', 'rrze-multisite-manager'); ?></a>
                            <?php } ?>
                                <?php if (!empty($site_media_library_url)) { ?>
                                    <a class="button button-secondary" href="<?php echo esc_url($site_media_library_url); ?>"><?php echo esc_html__('Website media library', 'rrze-multisite-manager'); ?></a>
                                <?php } ?>
                            </div>
                        </div>
                        <div class="rrze-msm-site-details-meta-item">
                            <?php if (is_super_admin()) { ?>
                                <p>
                                    <strong><?php echo esc_html__('Last measured storage usage', 'rrze-multisite-manager'); ?></strong>
                                    <span class="rrze-msm-site-size"><?php echo esc_html($siteStorageLabel); ?></span>
                                </p>
                                <p>
                                    <strong><?php echo esc_html__('Detected size', 'rrze-multisite-manager'); ?></strong>
                                    <span class="rrze-msm-site-size"><?php echo esc_html((string)($storage_analysis['actual_label'] ?? '')); ?></span>
                                </p>
                            <?php } else { ?>
                                <?php // Website admins see one value: the measured size if available, otherwise the last known value. ?>
                                <p>
                                    <strong><?php echo esc_html__('Used storage', 'rrze-multisite-manager'); ?></strong>
                                    <span class="rrze-msm-site-size"><?php echo esc_html(!empty($storage_analysis['actual_label']) ? (string)$storage_analysis['actual_label'] : $siteStorageLabel); ?></span>
                                </p>
                            <?php } ?>
                            <p>
                                <strong><?php echo esc_html__('Last completed', 'rrze-multisite-manager'); ?></strong>
                                <span class="rrze-msm-site-size">
                                    <?php
                                    echo esc_html($lastAnalysisCompletedAt !== ''
                                        ? mysql2date(get_option('date_format') . ' ' . get_option('time_format'), $lastAnalysisCompletedAt, true)
                                        : __('No completed storage analysis is available yet.', 'rrze-multisite-manager'));
                                    ?>
                                </span>
                            </p>
                            <p>
                                <strong><?php echo esc_html__('Next scheduled run', 'rrze-multisite-manager'); ?></strong>
                                <span class="rrze-msm-site-size">
                                    <?php
                                    echo esc_html($nextScheduledRunTimestamp > 0
                                        ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), $nextScheduledRunTimestamp)
                                        : __('No scheduled batch is currently available.', 'rrze-multisite-manager'));
                                    ?>
                                </span>
                            </p>
                        </div>
                    </div>
                </div>
            </section>

            <nav class="nav-tab-wrapper rrze-msm-page-tabs" aria-label="<?php echo esc_attr__('Storage analysis sections', 'rrze-multisite-manager'); ?>">
                <a class="nav-tab<?php echo $storageTab === 'analysis' ? ' nav-tab-active' : ''; ?>"<?php echo $storageTab === 'analysis' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url($analysisTabUrl); ?>"><?php echo esc_html__('Analysis', 'rrze-multisite-manager'); ?></a>
                <a class="nav-tab<?php echo $storageTab === 'missing-metadata' ? ' nav-tab-active' : ''; ?>"<?php echo $storageTab === 'missing-metadata' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url($missingMetadataTabUrl); ?>"><?php echo esc_html__('Missing metadata', 'rrze-multisite-manager'); ?></a>
                <a class="nav-tab<?php echo $storageTab === 'debug' ? ' nav-tab-active' : ''; ?>"<?php echo $storageTab === 'debug' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url($debugTabUrl); ?>"><?php echo esc_html__('Media file details', 'rrze-multisite-manager'); ?></a>
            </nav>

            <?php if ($storageTab === 'debug') { ?>
                <?php require __DIR__ . '/site-storage-attachment-debug.php'; ?>
            <?php } elseif ($storageTab === 'missing-metadata') { ?>
                <?php require __DIR__ . '/site-storage-missing-metadata.php'; ?>
            <?php } else { ?>
            <?php if ($storageAnalysisScheduled === 'requested') { ?>
                <div class="notice notice-success inline"><p><?php echo esc_html__('The storage analysis has been scheduled and will start shortly.', 'rrze-multisite-manager'); ?></p></div>
            <?php } elseif ($storageAnalysisScheduled === 'running') { ?>
                <div class="notice notice-info inline"><p><?php echo esc_html__('A storage analysis is already running for this website.', 'rrze-multisite-manager'); ?></p></div>
            <?php } elseif ($storageAnalysisScheduled === 'inactive') { ?>
                <div class="notice notice-warning inline"><p><?php echo esc_html__('Storage analysis is inactive for this website because its current website or monitoring status does not permit scheduled tasks.', 'rrze-multisite-manager'); ?></p></div>
            <?php } ?>
            <?php if (!$storageAnalysisTasksAllowed && $storageAnalysisScheduled !== 'inactive') { ?>
                <div class="notice notice-warning inline"><p><?php echo esc_html__('Storage analysis is inactive for this website because its current website or monitoring status does not permit scheduled tasks.', 'rrze-multisite-manager'); ?></p></div>
            <?php } ?>
            <?php if (!empty($storage_analysis['error'])) { ?>
                <section class="rrze-msm-widget rrze-msm-widget-span-12">
                    <div class="notice notice-error inline">
                        <p><?php echo esc_html((string)$storage_analysis['error']); ?></p>
                    </div>
                </section>
            <?php } elseif (!empty($storage_analysis_ready)) { ?>
                <?php if (!empty($storage_analysis['warnings'])) { ?>
                    <section class="rrze-msm-widget rrze-msm-widget-span-12">
                        <?php foreach ((array)$storage_analysis['warnings'] as $warning_row) { ?>
                            <div class="notice <?php echo esc_attr((string)($warning_row['type'] ?? '') === 'info' ? 'notice-info' : 'notice-warning'); ?> inline">
                                <p><?php echo esc_html((string)($warning_row['message'] ?? '')); ?></p>
                            </div>
                        <?php } ?>
                    </section>
                <?php } ?>

                <section class="rrze-msm-widget rrze-msm-widget-span-12">
                    <header class="rrze-msm-widget-header">
                        <h2><?php echo esc_html__('Overview', 'rrze-multisite-manager'); ?></h2>
                        <p><?php echo is_super_admin()
                            ? esc_html__('Compares the previously measured storage usage with the upload directory that was actually scanned.', 'rrze-multisite-manager')
                            : esc_html__('What the storage analysis found in the upload directory of this website.', 'rrze-multisite-manager'); ?></p>
                    </header>
                    <table class="striped rrze-msm-datatable">
                        <tbody>
                            <?php foreach ((array)($storage_analysis['summary_rows'] ?? []) as $summary_row) { ?>
                                <?php $summary_label = (string)($summary_row['label'] ?? ''); ?>
                                <?php if (in_array($summary_label, ['Potentially orphaned files', __('Potentially orphaned files', 'rrze-multisite-manager'), 'Difference', __('Difference', 'rrze-multisite-manager')], true)) { ?>
                                    <?php continue; ?>
                                <?php } ?>
                                <?php if (!is_super_admin() && in_array($summary_label, ['Previously measured storage usage', __('Previously measured storage usage', 'rrze-multisite-manager')], true)) { ?>
                                    <?php continue; ?>
                                <?php } ?>
                                <?php
                                $summary_value = (string)($summary_row['value'] ?? '');
                                $is_empty_media_type = !empty($summary_row['is_empty']);
                                $media_type_keys = [
                                    'Audio files' => 'audio',
                                    'Video files' => 'video',
                                    'Documents' => 'documents',
                                    'Spreadsheets' => 'spreadsheets',
                                    __('Audio files', 'rrze-multisite-manager') => 'audio',
                                    __('Video files', 'rrze-multisite-manager') => 'video',
                                    __('Documents', 'rrze-multisite-manager') => 'documents',
                                    __('Spreadsheets', 'rrze-multisite-manager') => 'spreadsheets',
                                ];
                                $media_type_key = $media_type_keys[$summary_label] ?? '';

                                if ($media_type_key !== '') {
                                    $is_empty_media_type = (int)($storage_analysis['attachment_stats']['media_types'][$media_type_key]['count'] ?? 0) === 0;
                                }

                                if (is_super_admin() && ($summary_label === 'Found in the uploads directory' || $summary_label === __('Found in the uploads directory', 'rrze-multisite-manager'))) {
                                    $summary_value = sprintf(
                                        /* translators: %1$s: scanned upload size, %2$s: difference from WordPress storage. */
                                        __('%1$s (%2$s difference)', 'rrze-multisite-manager'),
                                        (string)($storage_analysis['actual_label'] ?? $summary_value),
                                        (string)($storage_analysis['difference_label'] ?? '')
                                    );
                                }
                                ?>
                                <tr>
                                    <th><?php echo esc_html($summary_label); ?></th>
                                    <td><?php echo $is_empty_media_type ? '<em>' . esc_html__('Not present', 'rrze-multisite-manager') . '</em>' : esc_html($summary_value); ?></td>
                                </tr>
                            <?php } ?>
                            <?php if (is_super_admin()) { ?>
                                <tr>
                                    <th><?php echo esc_html__('Uploads URL', 'rrze-multisite-manager'); ?></th>
                                    <td><code><?php echo esc_html((string)($storage_analysis['upload_baseurl'] ?? '')); ?></code></td>
                                </tr>
                                <tr>
                                    <th><?php echo esc_html__('Uploads directory', 'rrze-multisite-manager'); ?></th>
                                    <td><code><?php echo esc_html((string)($storage_analysis['upload_basedir'] ?? '')); ?></code></td>
                                </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </section>
                <section class="rrze-msm-widget rrze-msm-widget-span-12">
                    <header class="rrze-msm-widget-header">
                        <h2><?php echo esc_html__('Top-level folders in the uploads directory', 'rrze-multisite-manager'); ?></h2>
                        <p><?php echo esc_html__('Shows which top-level folders in the uploads area consume how much storage.', 'rrze-multisite-manager'); ?></p>
                    </header>
                    <?php if (!empty($storage_analysis['top_level_directories'])) { ?>
                        <div class="rrze-msm-site-table-wrap" data-table-id="top-level-directories" data-default-per-page="20" data-current-page="1" data-sort-key="size" data-sort-direction="desc">
                            <table class="widefat striped rrze-msm-table">
                                <thead>
                                    <tr>
                                        <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="name" data-sort-direction="asc"><span><?php echo esc_html__('Folders', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                        <th class="rrze-msm-col-numeric"><button type="button" class="rrze-msm-site-table-sort" data-sort-key="files" data-sort-direction="desc"><span><?php echo esc_html__('Files', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                        <th class="rrze-msm-col-numeric"><button type="button" class="rrze-msm-site-table-sort" data-sort-key="size" data-sort-direction="desc"><span><?php echo esc_html__('Size', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                        <th class="rrze-msm-col-numeric"><button type="button" class="rrze-msm-site-table-sort" data-sort-key="share" data-sort-direction="desc"><span><?php echo esc_html__('Share', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ((array)$storage_analysis['top_level_directories'] as $directory_row) { ?>
                                        <tr data-sort-name="<?php echo esc_attr(mb_strtolower((string)($directory_row['path'] ?? ''))); ?>" data-sort-files="<?php echo esc_attr((string)($directory_row['file_count'] ?? 0)); ?>" data-sort-size="<?php echo esc_attr((string)($directory_row['size_bytes'] ?? 0)); ?>" data-sort-share="<?php echo esc_attr((string)($directory_row['percent'] ?? 0)); ?>">
                                            <td>
                                                <code><?php echo esc_html((string)($directory_row['path'] ?? '')); ?></code>
                                                <?php if (!empty($directory_row['plugin_label'])) { ?>
                                                    <span class="rrze-msm-plugin-folder-label"><?php echo esc_html(sprintf(
                                                        /* translators: %s: plugin name(s). */
                                                        __('Plugin: %s', 'rrze-multisite-manager'),
                                                        (string)$directory_row['plugin_label']
                                                    )); ?></span>
                                                <?php } ?>
                                                <?php if (!empty($directory_row['protected_label'])) { ?>
                                                    <span class="rrze-msm-plugin-folder-label"><?php echo esc_html(sprintf(
                                                        /* translators: %s: plugin name. */
                                                        __('Protected files (%s)', 'rrze-multisite-manager'),
                                                        (string)$directory_row['protected_label']
                                                    )); ?></span>
                                                <?php } ?>
                                            </td>
                                            <td class="rrze-msm-col-numeric"><?php echo esc_html(number_format_i18n((int)($directory_row['file_count'] ?? 0))); ?></td>
                                            <td class="rrze-msm-col-numeric"><?php echo esc_html((string)($directory_row['size_label'] ?? '')); ?></td>
                                            <?php $directoryPercent = max(0, min(100, (int)($directory_row['percent'] ?? 0))); ?>
                                            <td class="rrze-msm-col-numeric rrze-msm-share-cell">
                                                <span class="rrze-msm-share-bar" aria-hidden="true"><span class="rrze-msm-share-bar-fill" style="width: <?php echo esc_attr((string)$directoryPercent); ?>%;"></span></span>
                                                <span class="rrze-msm-share-value"><?php echo esc_html(sprintf(
                                                    /* translators: %d: directory storage percentage. */
                                                    __('%d%%', 'rrze-multisite-manager'),
                                                    $directoryPercent
                                                )); ?></span>
                                            </td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                            <div class="tablenav bottom"><div class="tablenav-pages rrze-msm-site-table-pagination" aria-label="<?php echo esc_attr__('Pagination', 'rrze-multisite-manager'); ?>"></div></div>
                        </div>
                    <?php } else { ?>
                        <p><?php echo esc_html__('No usable folder data was found in the uploads directory.', 'rrze-multisite-manager'); ?></p>
                    <?php } ?>
                </section>

                <section class="rrze-msm-widget rrze-msm-widget-span-12">
                    <header class="rrze-msm-widget-header">
                        <h2><?php echo esc_html__('Largest files', 'rrze-multisite-manager'); ?></h2>
                        <p><?php echo esc_html__('Files in the uploads folder with the highest storage consumption.', 'rrze-multisite-manager'); ?></p>
                    </header>
                    <?php if (!empty($storage_analysis['largest_files'])) { ?>
                        <div class="rrze-msm-site-table-wrap" data-table-id="largest-files" data-default-per-page="20" data-current-page="1" data-sort-key="size" data-sort-direction="desc">
                            <div class="tablenav top">
                                <div class="alignleft actions">
                                    <label for="rrze-msm-largest-files-per-page"><?php echo esc_html__('Show:', 'rrze-multisite-manager'); ?></label>
                                    <select class="rrze-msm-site-table-per-page" id="rrze-msm-largest-files-per-page">
                                        <option value="20" selected><?php echo esc_html__('Standard (20)', 'rrze-multisite-manager'); ?></option>
                                        <option value="10">10</option>
                                        <option value="30">30</option>
                                        <option value="50">50</option>
                                        <option value="100">100</option>
                                    </select>
                                </div>
                            </div>
                            <table class="widefat striped rrze-msm-table">
                                    <thead>
                                        <tr>
                                            <th class="rrze-msm-col-numeric"><?php echo esc_html__('ID', 'rrze-multisite-manager'); ?></th>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="name" data-sort-direction="asc"><span><?php echo esc_html__('File', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="type" data-sort-direction="asc"><span><?php echo esc_html__('Type', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="author" data-sort-direction="asc"><span><?php echo esc_html__('Uploaded by', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th class="rrze-msm-col-numeric"><button type="button" class="rrze-msm-site-table-sort" data-sort-key="size" data-sort-direction="desc"><span><?php echo esc_html__('Size', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="modified" data-sort-direction="desc"><span><?php echo esc_html__('Last modified', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ((array)$storage_analysis['largest_files'] as $file_row) { ?>
                                            <?php $fileAttachmentId = (int)($file_row['attachment_id'] ?? 0); ?>
                                            <?php $fileAttachmentDetailsUrl = $fileAttachmentId > 0 ? add_query_arg('debug_attachment_id', $fileAttachmentId, $debugTabUrl) : ''; ?>
                                            <tr data-sort-name="<?php echo esc_attr(mb_strtolower((string)($file_row['path'] ?? ''))); ?>" data-sort-type="<?php echo esc_attr(mb_strtolower((string)($file_row['type_label'] ?? ''))); ?>" data-sort-author="<?php echo esc_attr(mb_strtolower($storageAttachmentAuthorLabel($file_row))); ?>" data-sort-size="<?php echo esc_attr((string)($file_row['size_bytes'] ?? 0)); ?>" data-sort-modified="<?php echo esc_attr((string)($file_row['modified_timestamp'] ?? 0)); ?>">
                                            <td class="rrze-msm-col-numeric">
                                                <?php if ($fileAttachmentDetailsUrl !== '') { ?>
                                                    <a href="<?php echo esc_url($fileAttachmentDetailsUrl); ?>"><?php echo esc_html((string)$fileAttachmentId); ?></a>
                                                <?php } else { ?>
                                                    &mdash;
                                                <?php } ?>
                                            </td>
                                            <td class="rrze-msm-media-file-name">
                                                <?php if (!empty($file_row['media_edit_url'])) { ?>
                                                    <a href="<?php echo esc_url((string)$file_row['media_edit_url']); ?>"><code><?php echo esc_html((string)($file_row['path'] ?? '')); ?></code></a>
                                                <?php } else { ?>
                                                    <code><?php echo esc_html((string)($file_row['path'] ?? '')); ?></code>
                                                <?php } ?>
                                                <?php $fileRowHoverActions = $storageMediaHoverActions($file_row, $fileAttachmentDetailsUrl); ?>
                                                <?php if ($fileRowHoverActions !== '') { ?>
                                                    <div class="row-actions">
                                                        <?php echo $fileRowHoverActions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Links are escaped in the local template helper. ?>
                                                        <?php if (!empty($file_row['file_url'])) { ?> | <span class="google"><a href="<?php echo esc_url('https://www.google.com/search?q=' . rawurlencode('"' . (string)$file_row['file_url'] . '"')); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Search on Google', 'rrze-multisite-manager'); ?></a></span><?php } ?>
                                                    </div>
                                                <?php } ?>
                                            </td>
                                            <td><?php echo esc_html((string)($file_row['type_label'] ?? '')); ?></td>
                                            <td><?php echo esc_html($storageAttachmentAuthorLabel($file_row)); ?></td>
                                            <td class="rrze-msm-col-numeric"><?php echo esc_html((string)($file_row['size_label'] ?? '')); ?></td>
                                            <td><?php echo esc_html((string)($file_row['modified_label'] ?? '')); ?></td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                            <div class="tablenav bottom">
                                <div class="tablenav-pages rrze-msm-site-table-pagination" aria-label="<?php echo esc_attr__('Pagination', 'rrze-multisite-manager'); ?>"></div>
                            </div>
                        </div>
                    <?php } else { ?>
                        <p><?php echo esc_html__('No files were found.', 'rrze-multisite-manager'); ?></p>
                    <?php } ?>
                </section>

                <?php // Used media files do not help with cleaning up; only super admins see them for diagnosis. ?>
                <?php if (is_super_admin() && $orphanAnalysisComplete && !empty($storage_analysis['used_attachment_files'])) { ?>
                    <section class="rrze-msm-widget rrze-msm-widget-span-12">
                        <header class="rrze-msm-widget-header">
                            <h2><?php echo esc_html__('Registered in the media library and found through references', 'rrze-multisite-manager'); ?></h2>
                            <p><?php echo esc_html__('These media library files were detected through references in content, blocks, templates, widgets, or inspected meta fields. These files were not inserted normally through the editor, but are referenced either through URLs, block attributes, widget options, or additional fields managed by themes or plugins. Even if the media library reports no connection, these files are still referenced by the website.', 'rrze-multisite-manager'); ?></p>
                        </header>
                        <div class="rrze-msm-site-table-wrap" data-table-id="used-attachment-files" data-default-per-page="20" data-current-page="1" data-sort-key="size" data-sort-direction="desc">
                            <table class="widefat striped rrze-msm-table">
                                <thead><tr><th class="rrze-msm-col-numeric"><?php echo esc_html__('ID', 'rrze-multisite-manager'); ?></th><th><?php echo esc_html__('File', 'rrze-multisite-manager'); ?></th><th><?php echo esc_html__('Type', 'rrze-multisite-manager'); ?></th><th><?php echo esc_html__('Uploaded by', 'rrze-multisite-manager'); ?></th><th class="rrze-msm-col-numeric"><?php echo esc_html__('Size', 'rrze-multisite-manager'); ?></th><th><?php echo esc_html__('References', 'rrze-multisite-manager'); ?></th></tr></thead>
                                <tbody>
                                    <?php foreach ((array)$storage_analysis['used_attachment_files'] as $orphan_row) { ?>
                                        <?php $usedAttachmentDetailsUrl = !empty($orphan_row['attachment_id']) ? add_query_arg('debug_attachment_id', absint($orphan_row['attachment_id']), $debugTabUrl) : ''; ?>
                                        <tr data-sort-name="<?php echo esc_attr(mb_strtolower((string)($orphan_row['path'] ?? ''))); ?>" data-sort-type="<?php echo esc_attr(mb_strtolower((string)($orphan_row['type_label'] ?? ''))); ?>" data-sort-author="<?php echo esc_attr(mb_strtolower($storageAttachmentAuthorLabel($orphan_row))); ?>" data-sort-size="<?php echo esc_attr((string)($orphan_row['size_bytes'] ?? 0)); ?>">
                                            <td class="rrze-msm-col-numeric">
                                                <?php if (!empty($orphan_row['media_edit_url'])) { ?>
                                                    <a href="<?php echo esc_url((string)$orphan_row['media_edit_url']); ?>"><?php echo esc_html((string)($orphan_row['attachment_id'] ?? '')); ?></a>
                                                <?php } else { ?>
                                                    <?php echo esc_html((string)($orphan_row['attachment_id'] ?? '')); ?>
                                                <?php } ?>
                                            </td>
                                            <td class="rrze-msm-media-file-name">
                                                <?php if (!empty($orphan_row['media_edit_url'])) { ?><a href="<?php echo esc_url((string)$orphan_row['media_edit_url']); ?>"><code><?php echo esc_html((string)($orphan_row['path'] ?? '')); ?></code></a><?php } else { ?><code><?php echo esc_html((string)($orphan_row['path'] ?? '')); ?></code><?php } ?>
                                                <?php $usedAttachmentHoverActions = $storageMediaHoverActions($orphan_row, $usedAttachmentDetailsUrl); ?>
                                                <?php if ($usedAttachmentHoverActions !== '') { ?><div class="row-actions"><?php echo $usedAttachmentHoverActions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Links are escaped in the local template helper. ?></div><?php } ?>
                                            </td>
                                            <td><?php echo esc_html((string)($orphan_row['type_label'] ?? '')); ?></td>
                                            <td><?php echo esc_html($storageAttachmentAuthorLabel($orphan_row)); ?></td>
                                            <td class="rrze-msm-col-numeric"><?php echo esc_html((string)($orphan_row['size_label'] ?? '')); ?></td>
                                            <td><?php echo esc_html((string)($orphan_row['content_usage_label'] ?? '')); ?></td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                            <div class="tablenav bottom"><div class="tablenav-pages rrze-msm-site-table-pagination" aria-label="<?php echo esc_attr__('Pagination', 'rrze-multisite-manager'); ?>"></div></div>
                        </div>
                    </section>
                <?php } ?>

                <section class="rrze-msm-widget rrze-msm-widget-span-12">
                    <header class="rrze-msm-widget-header">
                        <h2><?php echo esc_html__('Files that may no longer be needed', 'rrze-multisite-manager'); ?></h2>
                        <p><?php echo esc_html__('Files without a media library entry and media library files for which the analysis found no use on this website. Review them before deleting.', 'rrze-multisite-manager'); ?></p>
                    </header>
                    <details class="rrze-msm-storage-check-details">
                        <summary><?php echo esc_html__('How was this checked?', 'rrze-multisite-manager'); ?></summary>
                        <p><?php echo esc_html__('The base analysis lists all files in the uploads directory and compares them with the attachment index of the media library. The reference check then searches the content of posts and pages, blocks, templates, widgets and inspected meta fields for the file URLs. Files without a media library entry also count as used if active plugins, MU plugins or the active theme register them through register/enqueue calls.', 'rrze-multisite-manager'); ?></p>
                        <p><?php echo esc_html__('Not detected: uses in theme options, in most other meta fields, on other websites of the network and in external documents or links.', 'rrze-multisite-manager'); ?></p>
                    </details>
                    <p>
                        <strong><?php echo esc_html(number_format_i18n((int)($storage_analysis['combined_flagged_file_count'] ?? 0))); ?></strong>
                        <?php echo esc_html__('Files', 'rrze-multisite-manager'); ?>
                        ,
                        <strong><?php echo esc_html((string)($storage_analysis['combined_flagged_total_label'] ?? '')); ?></strong>
                    </p>
                    <?php
                    $pluginFolders = is_array($storage_analysis['plugin_upload_folders'] ?? null) ? $storage_analysis['plugin_upload_folders'] : [];
                    $pluginFolderNotice = isset($plugin_folder_notice) && is_array($plugin_folder_notice) ? $plugin_folder_notice : [];
                    ?>
                    <?php if (!empty($pluginFolders) || !empty($pluginFolderNotice)) { ?>
                        <h3 id="rrze-msm-plugin-folders"><?php echo esc_html__('Folders managed by plugins', 'rrze-multisite-manager'); ?></h3>
                        <p><?php echo esc_html__('These folders belong to plugins that store their own files in the uploads directory. Their files are not listed as unused. A folder can be deleted with all its files once its plugin is no longer active on this website.', 'rrze-multisite-manager'); ?></p>
                        <?php if (!empty($pluginFolderNotice)) { ?>
                            <?php if (!empty($pluginFolderNotice['complete'])) { ?>
                                <div class="notice notice-success inline" role="status"><p><?php echo esc_html(sprintf(
                                    /* translators: 1: folder name, 2: number of files, 3: storage size. */
                                    __('Folder %1$s deleted: %2$s files, %3$s. The storage values update with the next analysis.', 'rrze-multisite-manager'),
                                    (string)($pluginFolderNotice['folder'] ?? ''),
                                    number_format_i18n((int)($pluginFolderNotice['files'] ?? 0)),
                                    size_format((int)($pluginFolderNotice['bytes'] ?? 0))
                                )); ?></p></div>
                            <?php } else { ?>
                                <div class="notice notice-<?php echo !empty($pluginFolderNotice['deleted']) ? 'warning' : 'error'; ?> inline" role="alert"><p><?php echo esc_html(sprintf(
                                    /* translators: 1: folder name, 2: message, 3: number of deleted files. */
                                    __('Folder %1$s: %2$s (%3$s files deleted)', 'rrze-multisite-manager'),
                                    (string)($pluginFolderNotice['folder'] ?? ''),
                                    (string)($pluginFolderNotice['message'] ?? ''),
                                    number_format_i18n((int)($pluginFolderNotice['files'] ?? 0))
                                )); ?></p></div>
                            <?php } ?>
                        <?php } ?>
                        <?php if (!empty($pluginFolders)) { ?>
                            <table class="widefat striped rrze-msm-table rrze-msm-plugin-folder-table">
                                <thead>
                                    <tr>
                                        <th scope="col"><?php echo esc_html__('Folder', 'rrze-multisite-manager'); ?></th>
                                        <th scope="col"><?php echo esc_html__('Plugin', 'rrze-multisite-manager'); ?></th>
                                        <th scope="col"><?php echo esc_html__('Status', 'rrze-multisite-manager'); ?></th>
                                        <th scope="col" class="rrze-msm-col-numeric"><?php echo esc_html__('Files', 'rrze-multisite-manager'); ?></th>
                                        <th scope="col" class="rrze-msm-col-numeric"><?php echo esc_html__('Size', 'rrze-multisite-manager'); ?></th>
                                        <th scope="col"><?php echo esc_html__('Action', 'rrze-multisite-manager'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($pluginFolders as $plugin_folder) { ?>
                                        <?php
                                        $pluginFolderName = (string)($plugin_folder['folder'] ?? '');
                                        $pluginFolderStatus = (string)($plugin_folder['plugin_status'] ?? '');
                                        ?>
                                        <tr>
                                            <td><code><?php echo esc_html($pluginFolderName); ?></code></td>
                                            <td><?php echo esc_html((string)($plugin_folder['plugin_label'] ?? '')); ?></td>
                                            <td><?php
                                            if ($pluginFolderStatus === 'active') {
                                                echo esc_html__('Active on this website', 'rrze-multisite-manager');
                                            } elseif ($pluginFolderStatus === 'inactive') {
                                                echo esc_html__('Not active on this website', 'rrze-multisite-manager');
                                            } else {
                                                echo esc_html__('Not installed', 'rrze-multisite-manager');
                                            }
                                            ?></td>
                                            <td class="rrze-msm-col-numeric"><?php echo esc_html(number_format_i18n((int)($plugin_folder['file_count'] ?? 0))); ?></td>
                                            <td class="rrze-msm-col-numeric"><?php echo esc_html((string)($plugin_folder['size_label'] ?? '')); ?></td>
                                            <td>
                                                <?php if (!empty($plugin_folder['deletable']) && !empty($can_delete_storage_files) && !empty($plugin_folder_delete_action)) { ?>
                                                    <details class="rrze-msm-plugin-folder-delete">
                                                        <summary><?php echo esc_html__('Delete folder …', 'rrze-multisite-manager'); ?></summary>
                                                        <form method="post" action="<?php echo esc_url((string)$plugin_folder_delete_action); ?>">
                                                            <input type="hidden" name="action" value="rrze_multisite_manager_delete_plugin_folder">
                                                            <input type="hidden" name="site_id" value="<?php echo esc_attr((string)$site_id); ?>">
                                                            <input type="hidden" name="folder" value="<?php echo esc_attr($pluginFolderName); ?>">
                                                            <?php wp_nonce_field('rrze_multisite_manager_delete_plugin_folder_' . $site_id . '_' . $pluginFolderName); ?>
                                                            <p>
                                                                <label>
                                                                    <input type="checkbox" name="confirm_delete" value="1" required>
                                                                    <?php echo esc_html(sprintf(
                                                                        /* translators: 1: folder name, 2: number of files. */
                                                                        __('Permanently delete the folder %1$s with all %2$s files. This cannot be undone.', 'rrze-multisite-manager'),
                                                                        $pluginFolderName,
                                                                        number_format_i18n((int)($plugin_folder['file_count'] ?? 0))
                                                                    )); ?>
                                                                </label>
                                                            </p>
                                                            <p><button type="submit" class="button button-link-delete"><?php echo esc_html__('Delete folder permanently', 'rrze-multisite-manager'); ?></button></p>
                                                        </form>
                                                    </details>
                                                <?php } elseif ($pluginFolderStatus === 'active') { ?>
                                                    <?php echo esc_html__('Not deletable while the plugin is active', 'rrze-multisite-manager'); ?>
                                                <?php } ?>
                                            </td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        <?php } ?>
                    <?php } ?>
                    <?php if (!empty($unregisteredImageSizeVariants)) { ?>
                        <h3><?php echo esc_html__('Image sizes no longer used by the theme or plugins', 'rrze-multisite-manager'); ?></h3>
                        <p>
                            <?php echo esc_html(sprintf(
                                /* translators: 1: file count, 2: storage size. */
                                __('%1$s image variants (%2$s) belong to image sizes that WordPress, the theme and the plugins no longer use. They are listed for information only.', 'rrze-multisite-manager'),
                                number_format_i18n((int)($storage_analysis['unregistered_image_size_variant_count'] ?? 0)),
                                (string)($storage_analysis['unregistered_image_size_variant_total_label'] ?? '')
                            )); ?>
                        </p>
                        <?php if (!empty($storage_analysis['unregistered_image_size_variants_truncated'])) { ?>
                            <div class="notice notice-warning inline">
                                <p><?php echo esc_html__('For performance reasons, this list is limited to the largest detected image variants.', 'rrze-multisite-manager'); ?></p>
                            </div>
                        <?php } ?>
                        <?php if (!$orphanAnalysisComplete) { ?>
                            <div class="notice notice-info inline">
                                <p><?php echo esc_html__('Only after the reference check is complete can the page say whether these image variants are still used.', 'rrze-multisite-manager'); ?></p>
                            </div>
                        <?php } ?>
                        <div class="rrze-msm-site-table-wrap" data-table-id="unregistered-image-size-variants" data-default-per-page="20" data-current-page="1" data-sort-key="size" data-sort-direction="desc">
                            <table class="widefat striped rrze-msm-table">
                                <thead>
                                    <tr>
                                        <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="name" data-sort-direction="asc"><?php echo esc_html__('File', 'rrze-multisite-manager'); ?><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                        <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="image-size" data-sort-direction="asc"><?php echo esc_html__('Former image size', 'rrze-multisite-manager'); ?><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                        <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="author" data-sort-direction="asc"><?php echo esc_html__('Uploaded by', 'rrze-multisite-manager'); ?><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                        <th class="rrze-msm-col-numeric"><button type="button" class="rrze-msm-site-table-sort" data-sort-key="size" data-sort-direction="desc"><?php echo esc_html__('Size', 'rrze-multisite-manager'); ?><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                        <th class="rrze-msm-col-numeric"><?php echo esc_html__('References', 'rrze-multisite-manager'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($unregisteredImageSizeVariants as $unregisteredImageSizeVariant) { ?>
                                        <?php
                                        $unregisteredImageSizeVariantPath = (string)($unregisteredImageSizeVariant['path'] ?? '');
                                        $unregisteredImageSizeVariantResult = is_array($unregisteredImageSizeVariantResultsByPath[$unregisteredImageSizeVariantPath] ?? null)
                                            ? $unregisteredImageSizeVariantResultsByPath[$unregisteredImageSizeVariantPath]
                                            : $unregisteredImageSizeVariant;
                                        $unregisteredImageSizeVariantDetailsUrl = !empty($unregisteredImageSizeVariant['attachment_id'])
                                            ? add_query_arg('debug_attachment_id', absint($unregisteredImageSizeVariant['attachment_id']), $debugTabUrl)
                                            : '';
                                        ?>
                                        <tr data-sort-name="<?php echo esc_attr(mb_strtolower($unregisteredImageSizeVariantPath)); ?>" data-sort-image-size="<?php echo esc_attr(mb_strtolower((string)($unregisteredImageSizeVariant['image_size_slug'] ?? ''))); ?>" data-sort-author="<?php echo esc_attr(mb_strtolower($storageAttachmentAuthorLabel($unregisteredImageSizeVariant))); ?>" data-sort-size="<?php echo esc_attr((string)($unregisteredImageSizeVariant['size_bytes'] ?? 0)); ?>">
                                            <td class="rrze-msm-media-file-name">
                                                <?php if (!empty($unregisteredImageSizeVariant['media_edit_url'])) { ?>
                                                    <a href="<?php echo esc_url((string)$unregisteredImageSizeVariant['media_edit_url']); ?>"><code><?php echo esc_html($unregisteredImageSizeVariantPath); ?></code></a>
                                                <?php } else { ?>
                                                    <code><?php echo esc_html($unregisteredImageSizeVariantPath); ?></code>
                                                <?php } ?>
                                                <?php $unregisteredImageSizeVariantHoverActions = $storageMediaHoverActions($unregisteredImageSizeVariant, $unregisteredImageSizeVariantDetailsUrl); ?>
                                                <?php if ($unregisteredImageSizeVariantHoverActions !== '') { ?><div class="row-actions"><?php echo $unregisteredImageSizeVariantHoverActions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Links are escaped in the local template helper. ?></div><?php } ?>
                                            </td>
                                            <td><code><?php echo esc_html((string)($unregisteredImageSizeVariant['image_size_slug'] ?? '')); ?></code></td>
                                            <td><?php echo esc_html($storageAttachmentAuthorLabel($unregisteredImageSizeVariant)); ?></td>
                                            <td class="rrze-msm-col-numeric"><?php echo esc_html((string)($unregisteredImageSizeVariant['size_label'] ?? '')); ?></td>
                                            <td class="rrze-msm-col-numeric"><?php echo $orphanAnalysisComplete ? esc_html((string)($unregisteredImageSizeVariantResult['content_usage_label'] ?? '')) : esc_html__('Not checked yet', 'rrze-multisite-manager'); ?></td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                            <div class="tablenav bottom"><div class="tablenav-pages rrze-msm-site-table-pagination" aria-label="<?php echo esc_attr__('Pagination', 'rrze-multisite-manager'); ?>"></div></div>
                        </div>
                    <?php } ?>
                    <?php if (!empty($storage_analysis['orphan_files_truncated'])) { ?>
                        <div class="notice notice-warning inline">
                            <p><?php echo esc_html(sprintf(
                                /* translators: 1: total number of potentially orphaned files, 2: configured limit for detailed checks. */
                                __('%1$s potentially orphaned files were found. For performance reasons, only the %2$s largest files are checked and shown in detail.', 'rrze-multisite-manager'),
                                number_format_i18n((int)($storage_analysis['orphan_file_count'] ?? 0)),
                                number_format_i18n((int)($storage_analysis['orphan_files_limit'] ?? 250))
                            )); ?></p>
                        </div>
                    <?php } ?>
                    <?php if (!empty($storage_analysis['largest_orphan_files']) || ($orphanAnalysisComplete && !empty($storage_analysis['unused_attachment_files']))) { ?>
                        <?php if ($orphanAnalysisComplete && !empty($storage_analysis['orphan_files_found_in_content'])) { ?>
                            <h3><?php echo esc_html__('Still in use – do not delete', 'rrze-multisite-manager'); ?></h3>
                            <p><?php echo esc_html__('These files have no media library entry, but the website still uses them.', 'rrze-multisite-manager'); ?></p>
                            <div class="rrze-msm-site-table-wrap" data-table-id="orphan-files-referenced" data-default-per-page="20" data-current-page="1" data-sort-key="size" data-sort-direction="desc">
                                <div class="tablenav top">
                                    <div class="alignleft actions">
                                        <label for="rrze-msm-orphan-files-referenced-per-page"><?php echo esc_html__('Show:', 'rrze-multisite-manager'); ?></label>
                                        <select class="rrze-msm-site-table-per-page" id="rrze-msm-orphan-files-referenced-per-page">
                                            <option value="20" selected><?php echo esc_html__('Standard (20)', 'rrze-multisite-manager'); ?></option>
                                            <option value="10">10</option>
                                            <option value="30">30</option>
                                            <option value="50">50</option>
                                            <option value="100">100</option>
                                        </select>
                                    </div>
                                </div>
                                <table class="widefat striped rrze-msm-table">
                                    <thead>
                                        <tr>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="name" data-sort-direction="asc"><span><?php echo esc_html__('File', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="type" data-sort-direction="asc"><span><?php echo esc_html__('Type', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="author" data-sort-direction="asc"><span><?php echo esc_html__('Uploaded by', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th class="rrze-msm-col-numeric"><button type="button" class="rrze-msm-site-table-sort" data-sort-key="size" data-sort-direction="desc"><span><?php echo esc_html__('Size', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th><?php echo esc_html__('References', 'rrze-multisite-manager'); ?></th>
                                            <th class="rrze-msm-col-actions rrze-msm-col-actions-text"><?php echo esc_html__('Actions', 'rrze-multisite-manager'); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ((array)$storage_analysis['orphan_files_found_in_content'] as $orphan_row) { ?>
                                            <tr data-sort-name="<?php echo esc_attr(mb_strtolower((string)($orphan_row['path'] ?? ''))); ?>" data-sort-type="<?php echo esc_attr(mb_strtolower((string)($orphan_row['type_label'] ?? ''))); ?>" data-sort-author="<?php echo esc_attr(mb_strtolower($storageAttachmentAuthorLabel($orphan_row))); ?>" data-sort-size="<?php echo esc_attr((string)($orphan_row['size_bytes'] ?? 0)); ?>">
                                                <td><code><?php echo esc_html((string)($orphan_row['path'] ?? '')); ?></code></td>
                                                <td><?php echo esc_html((string)($orphan_row['type_label'] ?? '')); ?></td>
                                                <td><?php echo esc_html($storageAttachmentAuthorLabel($orphan_row)); ?></td>
                                                <td class="rrze-msm-col-numeric"><?php echo esc_html((string)($orphan_row['size_label'] ?? '')); ?></td>
                                                <td><?php echo esc_html((string)($orphan_row['content_usage_label'] ?? '')); ?></td>
                                                <td class="rrze-msm-col-actions rrze-msm-col-actions-text">
                                                    <div class="rrze-msm-site-actions">
                                                        <?php if (!empty($orphan_row['file_url'])) { ?>
                                                            <a class="button button-secondary" href="<?php echo esc_url((string)$orphan_row['file_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Open file', 'rrze-multisite-manager'); ?></a>
                                                            <a class="button button-secondary" href="<?php echo esc_url('https://www.google.com/search?q=' . rawurlencode('"' . (string)$orphan_row['file_url'] . '"')); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Search on Google', 'rrze-multisite-manager'); ?></a>
                                                        <?php } ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                                <div class="tablenav bottom">
                                    <div class="tablenav-pages rrze-msm-site-table-pagination" aria-label="<?php echo esc_attr__('Pagination', 'rrze-multisite-manager'); ?>"></div>
                                </div>
                            </div>
                        <?php } elseif ($orphanAnalysisComplete && !empty($storage_analysis['largest_orphan_files'])) { ?>
                            <h3><?php echo esc_html__('No use found for the files without media library entry', 'rrze-multisite-manager'); ?></h3>
                            <p><?php echo esc_html__('None of the checked files without media library entry is still used by the website.', 'rrze-multisite-manager'); ?></p>
                        <?php } elseif (!$orphanAnalysisComplete) { ?>
                            <div class="notice notice-info inline">
                                <p><?php echo esc_html__('So far, only candidates have been collected. Start the reference check so that the use of these files is actually verified.', 'rrze-multisite-manager'); ?></p>
                            </div>
                        <?php } ?>

                        <?php if ($orphanAnalysisComplete && !empty($storage_analysis['unused_attachment_files'])) { ?>
                            <h3 id="rrze-msm-unused-attachments"><?php echo esc_html__('Media library files without detected use', 'rrze-multisite-manager'); ?></h3>
                            <p><?php echo esc_html__('These files are in the media library, but the analysis found no use on this website.', 'rrze-multisite-manager'); ?></p>
                            <p><?php echo esc_html__('Review these files in the media library before deleting them; other sources may still use them.', 'rrze-multisite-manager'); ?></p>
                            <?php if ((int)($storage_analysis['unused_attachment_file_count'] ?? 0) > count((array)$storage_analysis['unused_attachment_files'])) { ?>
                                <p><?php echo esc_html(sprintf(
                                    /* translators: 1: displayed recent unused media files, 2: total unused media files. */
                                    __('Showing the %1$s newest of %2$s media files without detected references.', 'rrze-multisite-manager'),
                                    number_format_i18n(count((array)$storage_analysis['unused_attachment_files'])),
                                    number_format_i18n((int)$storage_analysis['unused_attachment_file_count'])
                                )); ?></p>
                            <?php } ?>
                            <?php if (!empty($orphan_file_delete_notice)) { ?>
                                <div class="notice notice-success inline">
                                    <p><?php echo esc_html(sprintf(_n('%d file deleted.', '%d files deleted.', (int)($orphan_file_delete_notice['count'] ?? 0), 'rrze-multisite-manager'), (int)($orphan_file_delete_notice['count'] ?? 0))); ?></p>
                                    <?php if (!empty($orphan_file_delete_notice['files']) && is_array($orphan_file_delete_notice['files'])) { ?>
                                        <p><strong><?php echo esc_html__('Deleted files:', 'rrze-multisite-manager'); ?></strong></p>
                                        <ul>
                                            <?php foreach ((array)$orphan_file_delete_notice['files'] as $deleted_file) { ?>
                                                <li><code><?php echo esc_html((string)$deleted_file); ?></code></li>
                                            <?php } ?>
                                        </ul>
                                        <?php if ((int)($orphan_file_delete_notice['count'] ?? 0) > count($orphan_file_delete_notice['files'])) { ?>
                                            <p><?php echo esc_html(sprintf(
                                                /* translators: %d: number of additional deleted files. */
                                                __('and %d more files.', 'rrze-multisite-manager'),
                                                (int)($orphan_file_delete_notice['count'] ?? 0) - count($orphan_file_delete_notice['files'])
                                            )); ?></p>
                                        <?php } ?>
                                    <?php } ?>
                                </div>
                            <?php } ?>
                            <?php
                            // First level of the upload path (usually the year) for the folder column and filter.
                            $unusedAttachmentFolders = [];
                            foreach ((array)$storage_analysis['unused_attachment_files'] as $folder_row) {
                                $folderPath = (string)($folder_row['path'] ?? '');
                                $folderName = str_contains($folderPath, '/') ? (string)strstr($folderPath, '/', true) : '';
                                if (!isset($unusedAttachmentFolders[$folderName])) {
                                    $unusedAttachmentFolders[$folderName] = ['count' => 0, 'bytes' => 0];
                                }
                                $unusedAttachmentFolders[$folderName]['count']++;
                                $unusedAttachmentFolders[$folderName]['bytes'] += max(0, (int)($folder_row['size_bytes'] ?? 0));
                            }
                            krsort($unusedAttachmentFolders, SORT_NATURAL);
                            $rootFolderLabel = __('(uploads folder itself)', 'rrze-multisite-manager');
                            ?>
                            <form method="post" action="<?php echo esc_url((string)$orphan_file_delete_action); ?>">
                                <input type="hidden" name="action" value="rrze_multisite_manager_delete_orphan_file">
                                <input type="hidden" name="site_id" value="<?php echo esc_attr((string)$site_id); ?>">
                                <?php wp_nonce_field('rrze_multisite_manager_delete_orphan_files_' . $site_id); ?>
                                <div class="rrze-msm-site-table-wrap" data-table-id="unused-attachment-files" data-default-per-page="20" data-current-page="1" data-sort-key="size" data-sort-direction="desc">
                                    <div class="tablenav top">
                                        <div class="alignleft actions bulkactions">
                                            <label class="screen-reader-text" for="rrze-msm-unused-attachment-files-bulk-action-top"><?php echo esc_html__('Select bulk action', 'rrze-multisite-manager'); ?></label>
                                            <select id="rrze-msm-unused-attachment-files-bulk-action-top">
                                                <option value="-1"><?php echo esc_html__('Bulk actions', 'rrze-multisite-manager'); ?></option>
                                                <option value="delete"><?php echo esc_html__('Delete', 'rrze-multisite-manager'); ?></option>
                                            </select>
                                            <button type="button" class="button action rrze-msm-open-orphan-file-bulk-delete-modal" data-site-id="<?php echo esc_attr((string)$site_id); ?>" data-selection-name="attachment_ids[]" data-bulk-action-selector="#rrze-msm-unused-attachment-files-bulk-action-top" data-delete-nonce="<?php echo esc_attr(wp_create_nonce('rrze_multisite_manager_delete_orphan_files_' . $site_id)); ?>"><?php echo esc_html__('Apply', 'rrze-multisite-manager'); ?></button>
                                        </div>
                                        <?php if (count($unusedAttachmentFolders) > 1) { ?>
                                            <div class="alignleft actions">
                                                <label class="screen-reader-text" for="rrze-msm-unused-attachment-files-folder-filter"><?php echo esc_html__('Filter by folder', 'rrze-multisite-manager'); ?></label>
                                                <select class="rrze-msm-site-table-folder-filter" id="rrze-msm-unused-attachment-files-folder-filter">
                                                    <option value="__all"><?php echo esc_html__('All folders', 'rrze-multisite-manager'); ?></option>
                                                    <?php foreach ($unusedAttachmentFolders as $folderName => $folderStats) { ?>
                                                        <option value="<?php echo esc_attr((string)$folderName); ?>"><?php echo esc_html(sprintf(
                                                            /* translators: 1: folder name, 2: number of files, 3: total size. */
                                                            _n('%1$s (%2$s file, %3$s)', '%1$s (%2$s files, %3$s)', (int)$folderStats['count'], 'rrze-multisite-manager'),
                                                            (string)$folderName !== '' ? (string)$folderName : $rootFolderLabel,
                                                            number_format_i18n((int)$folderStats['count']),
                                                            size_format((int)$folderStats['bytes'])
                                                        )); ?></option>
                                                    <?php } ?>
                                                </select>
                                                <button type="button" class="button rrze-msm-site-table-folder-filter-apply"><?php echo esc_html__('Filter', 'rrze-multisite-manager'); ?></button>
                                            </div>
                                        <?php } ?>
                                        <div class="alignleft actions">
                                            <label for="rrze-msm-unused-attachment-files-per-page"><?php echo esc_html__('Show:', 'rrze-multisite-manager'); ?></label>
                                            <select class="rrze-msm-site-table-per-page" id="rrze-msm-unused-attachment-files-per-page">
                                                <option value="20" selected><?php echo esc_html__('Standard (20)', 'rrze-multisite-manager'); ?></option>
                                                <option value="10">10</option>
                                                <option value="30">30</option>
                                                <option value="50">50</option>
                                                <option value="100">100</option>
                                            </select>
                                        </div>
                                    </div>
                                <table class="widefat striped rrze-msm-table rrze-msm-unused-attachment-files-table">
                                    <thead>
                                        <tr>
                                            <th class="check-column"><input type="checkbox" class="rrze-msm-orphan-select-all" aria-label="<?php echo esc_attr__('Select all', 'rrze-multisite-manager'); ?>"></th>
                                            <th class="rrze-msm-col-numeric"><?php echo esc_html__('ID', 'rrze-multisite-manager'); ?></th>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="name" data-sort-direction="asc"><span><?php echo esc_html__('File', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="folder" data-sort-direction="desc"><span><?php echo esc_html__('Folder', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="type" data-sort-direction="asc"><span><?php echo esc_html__('Type', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="author" data-sort-direction="asc"><span><?php echo esc_html__('Uploaded by', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th class="rrze-msm-col-numeric"><button type="button" class="rrze-msm-site-table-sort" data-sort-key="size" data-sort-direction="desc"><span><?php echo esc_html__('Size', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="modified" data-sort-direction="desc"><span><?php echo esc_html__('Last modified', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ((array)$storage_analysis['unused_attachment_files'] as $orphan_row) { ?>
                                            <?php
                                            $attachmentId = absint($orphan_row['attachment_id'] ?? 0);
                                            $mediaEditUrl = $attachmentId > 0
                                                ? get_admin_url((int)$site_id, 'post.php?post=' . $attachmentId . '&action=edit')
                                                : '';
                                            $mediaDetailsUrl = $attachmentId > 0 ? add_query_arg('debug_attachment_id', $attachmentId, $debugTabUrl) : '';
                                            $orphan_row['media_edit_url'] = $mediaEditUrl;
                                            $rowPath = (string)($orphan_row['path'] ?? '');
                                            $rowFolder = str_contains($rowPath, '/') ? (string)strstr($rowPath, '/', true) : '';
                                            ?>
                                            <tr data-folder="<?php echo esc_attr($rowFolder); ?>" data-sort-folder="<?php echo esc_attr(mb_strtolower($rowFolder)); ?>" data-sort-name="<?php echo esc_attr(mb_strtolower((string)($orphan_row['path'] ?? ''))); ?>" data-sort-type="<?php echo esc_attr(mb_strtolower((string)($orphan_row['type_label'] ?? ''))); ?>" data-sort-author="<?php echo esc_attr(mb_strtolower($storageAttachmentAuthorLabel($orphan_row))); ?>" data-sort-size="<?php echo esc_attr((string)($orphan_row['size_bytes'] ?? 0)); ?>" data-sort-modified="<?php echo esc_attr((string)($orphan_row['modified_timestamp'] ?? 0)); ?>">
                                                <th class="check-column"><input type="checkbox" name="attachment_ids[]" value="<?php echo esc_attr((string)$attachmentId); ?>" data-size-bytes="<?php echo esc_attr((string)(int)($orphan_row['size_bytes'] ?? 0)); ?>" data-file-path="<?php echo esc_attr((string)($orphan_row['path'] ?? '')); ?>" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: file path. */ __('Select %s', 'rrze-multisite-manager'), (string)($orphan_row['path'] ?? ''))); ?>"></th>
                                                <td class="rrze-msm-col-numeric">
                                                    <?php if ($mediaEditUrl !== '') { ?>
                                                        <a href="<?php echo esc_url($mediaEditUrl); ?>"><?php echo esc_html((string)($orphan_row['attachment_id'] ?? '')); ?></a>
                                                    <?php } else { ?>
                                                        <?php echo esc_html((string)($orphan_row['attachment_id'] ?? '')); ?>
                                                    <?php } ?>
                                                </td>
                                                <td class="rrze-msm-media-file-name">
                                                    <?php if ($mediaEditUrl !== '') { ?>
                                                        <a href="<?php echo esc_url($mediaEditUrl); ?>"><code><?php echo esc_html((string)($orphan_row['path'] ?? '')); ?></code></a>
                                                    <?php } else { ?>
                                                        <code><?php echo esc_html((string)($orphan_row['path'] ?? '')); ?></code>
                                                    <?php } ?>
                                                    <?php $unusedAttachmentHoverActions = $storageMediaHoverActions($orphan_row, $mediaDetailsUrl); ?>
                                                    <div class="row-actions">
                                                        <?php echo $unusedAttachmentHoverActions; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Links are escaped in the local template helper. ?>
                                                        <?php if ($unusedAttachmentHoverActions !== '') { ?> | <?php } ?>
                                                        <span class="delete"><a href="#" class="submitdelete rrze-msm-open-unused-attachment-delete-modal" data-site-id="<?php echo esc_attr((string)$site_id); ?>" data-attachment-id="<?php echo esc_attr((string)$attachmentId); ?>" data-file-path="<?php echo esc_attr((string)($orphan_row['path'] ?? '')); ?>" data-size-bytes="<?php echo esc_attr((string)(int)($orphan_row['size_bytes'] ?? 0)); ?>" data-delete-nonce="<?php echo esc_attr(wp_create_nonce('rrze_multisite_manager_delete_orphan_files_' . $site_id)); ?>"><?php echo esc_html__('Delete', 'rrze-multisite-manager'); ?></a></span>
                                                        <?php if (!empty($orphan_row['file_url'])) { ?> | <span class="google"><a href="<?php echo esc_url('https://www.google.com/search?q=' . rawurlencode('"' . (string)$orphan_row['file_url'] . '"')); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Search on Google', 'rrze-multisite-manager'); ?></a></span><?php } ?>
                                                    </div>
                                                </td>
                                                <td><?php echo esc_html($rowFolder !== '' ? $rowFolder : $rootFolderLabel); ?></td>
                                                <td><?php echo esc_html((string)($orphan_row['type_label'] ?? '')); ?></td>
                                                <td><?php echo esc_html($storageAttachmentAuthorLabel($orphan_row)); ?></td>
                                                <td class="rrze-msm-col-numeric"><?php echo esc_html((string)($orphan_row['size_label'] ?? '')); ?></td>
                                                <td><?php echo esc_html((string)($orphan_row['modified_label'] ?? '')); ?></td>
                                            </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                                <div class="tablenav bottom">
                                    <div class="alignleft actions bulkactions">
                                        <label class="screen-reader-text" for="rrze-msm-unused-attachment-files-bulk-action-bottom"><?php echo esc_html__('Select bulk action', 'rrze-multisite-manager'); ?></label>
                                        <select id="rrze-msm-unused-attachment-files-bulk-action-bottom">
                                            <option value="-1"><?php echo esc_html__('Bulk actions', 'rrze-multisite-manager'); ?></option>
                                            <option value="delete"><?php echo esc_html__('Delete', 'rrze-multisite-manager'); ?></option>
                                        </select>
                                        <button type="button" class="button action rrze-msm-open-orphan-file-bulk-delete-modal" data-site-id="<?php echo esc_attr((string)$site_id); ?>" data-selection-name="attachment_ids[]" data-bulk-action-selector="#rrze-msm-unused-attachment-files-bulk-action-bottom" data-delete-nonce="<?php echo esc_attr(wp_create_nonce('rrze_multisite_manager_delete_orphan_files_' . $site_id)); ?>"><?php echo esc_html__('Apply', 'rrze-multisite-manager'); ?></button>
                                    </div>
                                    <div class="tablenav-pages rrze-msm-site-table-pagination" aria-label="<?php echo esc_attr__('Pagination', 'rrze-multisite-manager'); ?>"></div>
                                </div>
                                </div>
                            </form>
                        <?php } ?>

                        <?php if ($orphanAnalysisComplete && !empty($storage_analysis['orphan_files_without_content_matches'])) { ?>
                            <h3><?php echo esc_html__('No use found – review and delete if appropriate', 'rrze-multisite-manager'); ?></h3>
                            <p><?php echo esc_html__('These files have no media library entry, and the analysis found no use on this website.', 'rrze-multisite-manager'); ?></p>
                            <form method="post" action="<?php echo esc_url((string)$orphan_file_delete_action); ?>">
                                <input type="hidden" name="action" value="rrze_multisite_manager_delete_orphan_file">
                                <input type="hidden" name="site_id" value="<?php echo esc_attr((string)$site_id); ?>">
                                <?php wp_nonce_field('rrze_multisite_manager_delete_orphan_files_' . $site_id); ?>
                            <div class="rrze-msm-site-table-wrap" data-table-id="orphan-files-unreferenced" data-default-per-page="20" data-current-page="1" data-sort-key="size" data-sort-direction="desc">
                                <div class="tablenav top">
                                    <div class="alignleft actions bulkactions">
                                        <label class="screen-reader-text" for="rrze-msm-orphan-files-unreferenced-bulk-action-top"><?php echo esc_html__('Select bulk action', 'rrze-multisite-manager'); ?></label>
                                        <select id="rrze-msm-orphan-files-unreferenced-bulk-action-top">
                                            <option value="-1"><?php echo esc_html__('Bulk actions', 'rrze-multisite-manager'); ?></option>
                                            <option value="delete"><?php echo esc_html__('Delete', 'rrze-multisite-manager'); ?></option>
                                        </select>
                                        <button type="button" class="button action rrze-msm-open-orphan-file-bulk-delete-modal" data-site-id="<?php echo esc_attr((string)$site_id); ?>" data-bulk-action-selector="#rrze-msm-orphan-files-unreferenced-bulk-action-top" data-delete-nonce="<?php echo esc_attr(wp_create_nonce('rrze_multisite_manager_delete_orphan_files_' . $site_id)); ?>"><?php echo esc_html__('Apply', 'rrze-multisite-manager'); ?></button>
                                    </div>
                                    <div class="alignleft actions">
                                        <label for="rrze-msm-orphan-files-unreferenced-per-page"><?php echo esc_html__('Show:', 'rrze-multisite-manager'); ?></label>
                                        <select class="rrze-msm-site-table-per-page" id="rrze-msm-orphan-files-unreferenced-per-page">
                                            <option value="20" selected><?php echo esc_html__('Standard (20)', 'rrze-multisite-manager'); ?></option>
                                            <option value="10">10</option>
                                            <option value="30">30</option>
                                            <option value="50">50</option>
                                            <option value="100">100</option>
                                        </select>
                                    </div>
                                </div>
                                <table class="widefat striped rrze-msm-table">
                                    <thead>
                                        <tr>
                                            <th class="check-column"><input type="checkbox" class="rrze-msm-orphan-select-all" aria-label="<?php echo esc_attr__('Select all', 'rrze-multisite-manager'); ?>"></th>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="name" data-sort-direction="asc"><span><?php echo esc_html__('File', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="type" data-sort-direction="asc"><span><?php echo esc_html__('Type', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="author" data-sort-direction="asc"><span><?php echo esc_html__('Uploaded by', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th class="rrze-msm-col-numeric"><button type="button" class="rrze-msm-site-table-sort" data-sort-key="size" data-sort-direction="desc"><span><?php echo esc_html__('Size', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="modified" data-sort-direction="desc"><span><?php echo esc_html__('Last modified', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ((array)$storage_analysis['orphan_files_without_content_matches'] as $orphan_row) { ?>
                                            <tr data-sort-name="<?php echo esc_attr(mb_strtolower((string)($orphan_row['path'] ?? ''))); ?>" data-sort-type="<?php echo esc_attr(mb_strtolower((string)($orphan_row['type_label'] ?? ''))); ?>" data-sort-author="<?php echo esc_attr(mb_strtolower($storageAttachmentAuthorLabel($orphan_row))); ?>" data-sort-size="<?php echo esc_attr((string)($orphan_row['size_bytes'] ?? 0)); ?>" data-sort-modified="<?php echo esc_attr((string)($orphan_row['modified_timestamp'] ?? 0)); ?>">
                                                <th class="check-column"><input type="checkbox" name="relative_paths[]" value="<?php echo esc_attr((string)($orphan_row['path'] ?? '')); ?>" data-size-bytes="<?php echo esc_attr((string)(int)($orphan_row['size_bytes'] ?? 0)); ?>" data-file-path="<?php echo esc_attr((string)($orphan_row['path'] ?? '')); ?>" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: file path. */ __('Select %s', 'rrze-multisite-manager'), (string)($orphan_row['path'] ?? ''))); ?>"></th>
                                                <td class="rrze-msm-media-file-name">
                                                    <code><?php echo esc_html((string)($orphan_row['path'] ?? '')); ?></code>
                                                    <div class="row-actions">
                                                        <?php if (!empty($orphan_row['file_url'])) { ?>
                                                            <span class="view"><a href="<?php echo esc_url((string)$orphan_row['file_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Open file', 'rrze-multisite-manager'); ?></a></span> |
                                                            <span class="google"><a href="<?php echo esc_url('https://www.google.com/search?q=' . rawurlencode('"' . (string)$orphan_row['file_url'] . '"')); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Search on Google', 'rrze-multisite-manager'); ?></a></span> |
                                                        <?php } ?>
                                                        <span class="delete"><a href="#" class="submitdelete rrze-msm-open-orphan-file-delete-modal" data-site-id="<?php echo esc_attr((string)$site_id); ?>" data-file-path="<?php echo esc_attr((string)($orphan_row['path'] ?? '')); ?>" data-size-bytes="<?php echo esc_attr((string)(int)($orphan_row['size_bytes'] ?? 0)); ?>" data-delete-nonce="<?php echo esc_attr(wp_create_nonce('rrze_multisite_manager_delete_orphan_file_' . $site_id . '_' . (string)($orphan_row['path'] ?? ''))); ?>"><?php echo esc_html__('Delete', 'rrze-multisite-manager'); ?></a></span>
                                                    </div>
                                                </td>
                                                <td><?php echo esc_html((string)($orphan_row['type_label'] ?? '')); ?></td>
                                                <td><?php echo esc_html($storageAttachmentAuthorLabel($orphan_row)); ?></td>
                                                <td class="rrze-msm-col-numeric"><?php echo esc_html((string)($orphan_row['size_label'] ?? '')); ?></td>
                                                <td><?php echo esc_html((string)($orphan_row['modified_label'] ?? '')); ?></td>
                                            </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                                <div class="tablenav bottom">
                                    <div class="alignleft actions bulkactions">
                                        <label class="screen-reader-text" for="rrze-msm-orphan-files-unreferenced-bulk-action-bottom"><?php echo esc_html__('Select bulk action', 'rrze-multisite-manager'); ?></label>
                                        <select id="rrze-msm-orphan-files-unreferenced-bulk-action-bottom">
                                            <option value="-1"><?php echo esc_html__('Bulk actions', 'rrze-multisite-manager'); ?></option>
                                            <option value="delete"><?php echo esc_html__('Delete', 'rrze-multisite-manager'); ?></option>
                                        </select>
                                        <button type="button" class="button action rrze-msm-open-orphan-file-bulk-delete-modal" data-site-id="<?php echo esc_attr((string)$site_id); ?>" data-bulk-action-selector="#rrze-msm-orphan-files-unreferenced-bulk-action-bottom" data-delete-nonce="<?php echo esc_attr(wp_create_nonce('rrze_multisite_manager_delete_orphan_files_' . $site_id)); ?>"><?php echo esc_html__('Apply', 'rrze-multisite-manager'); ?></button>
                                    </div>
                                    <div class="tablenav-pages rrze-msm-site-table-pagination" aria-label="<?php echo esc_attr__('Pagination', 'rrze-multisite-manager'); ?>"></div>
                                </div>
                            </div>
                            </form>
                        <?php } ?>

                        <?php if (empty($storage_analysis['orphan_files_found_in_content']) && empty($storage_analysis['orphan_files_without_content_matches']) && empty($storage_analysis['unused_attachment_files'])) { ?>
                            <form method="post" action="<?php echo esc_url((string)$orphan_file_delete_action); ?>">
                                <input type="hidden" name="action" value="rrze_multisite_manager_delete_orphan_file">
                                <input type="hidden" name="site_id" value="<?php echo esc_attr((string)$site_id); ?>">
                                <?php wp_nonce_field('rrze_multisite_manager_delete_orphan_files_' . $site_id); ?>
                                <p class="rrze-msm-site-actions">
                                    <button
                                        type="button"
                                        class="button button-secondary rrze-msm-toggle-orphan-file-selection"
                                        data-select-label="<?php echo esc_attr__('Select all', 'rrze-multisite-manager'); ?>"
                                        data-unselect-label="<?php echo esc_attr__('Clear selection', 'rrze-multisite-manager'); ?>">
                                        <?php echo esc_html__('Select all', 'rrze-multisite-manager'); ?>
                                    </button>
                                    <button type="button" class="button button-primary rrze-msm-open-orphan-file-bulk-delete-modal" data-site-id="<?php echo esc_attr((string)$site_id); ?>" data-delete-nonce="<?php echo esc_attr(wp_create_nonce('rrze_multisite_manager_delete_orphan_files_' . $site_id)); ?>"><?php echo esc_html__('Delete selected files', 'rrze-multisite-manager'); ?></button>
                                </p>
                            <div class="rrze-msm-site-table-wrap" data-table-id="orphan-files-fallback" data-default-per-page="20" data-current-page="1" data-sort-key="size" data-sort-direction="desc">
                                <div class="tablenav top">
                                    <div class="alignleft actions">
                                        <label for="rrze-msm-orphan-files-fallback-per-page"><?php echo esc_html__('Show:', 'rrze-multisite-manager'); ?></label>
                                        <select class="rrze-msm-site-table-per-page" id="rrze-msm-orphan-files-fallback-per-page">
                                            <option value="20" selected><?php echo esc_html__('Standard (20)', 'rrze-multisite-manager'); ?></option>
                                            <option value="10">10</option>
                                            <option value="30">30</option>
                                            <option value="50">50</option>
                                            <option value="100">100</option>
                                        </select>
                                    </div>
                                </div>
                                <table class="widefat striped rrze-msm-table">
                                    <thead>
                                        <tr>
                                            <th><?php echo esc_html__('Selection', 'rrze-multisite-manager'); ?></th>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="name" data-sort-direction="asc"><span><?php echo esc_html__('File', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="type" data-sort-direction="asc"><span><?php echo esc_html__('Type', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="author" data-sort-direction="asc"><span><?php echo esc_html__('Uploaded by', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th class="rrze-msm-col-numeric"><button type="button" class="rrze-msm-site-table-sort" data-sort-key="size" data-sort-direction="desc"><span><?php echo esc_html__('Size', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="modified" data-sort-direction="desc"><span><?php echo esc_html__('Last modified', 'rrze-multisite-manager'); ?></span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>
                                            <th class="rrze-msm-col-actions rrze-msm-col-actions-text"><?php echo esc_html__('Actions', 'rrze-multisite-manager'); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ((array)$storage_analysis['largest_orphan_files'] as $orphan_row) { ?>
                                            <tr data-sort-name="<?php echo esc_attr(mb_strtolower((string)($orphan_row['path'] ?? ''))); ?>" data-sort-type="<?php echo esc_attr(mb_strtolower((string)($orphan_row['type_label'] ?? ''))); ?>" data-sort-author="<?php echo esc_attr(mb_strtolower($storageAttachmentAuthorLabel($orphan_row))); ?>" data-sort-size="<?php echo esc_attr((string)($orphan_row['size_bytes'] ?? 0)); ?>" data-sort-modified="<?php echo esc_attr((string)($orphan_row['modified_timestamp'] ?? 0)); ?>">
                                                <td><input type="checkbox" name="relative_paths[]" value="<?php echo esc_attr((string)($orphan_row['path'] ?? '')); ?>" data-size-bytes="<?php echo esc_attr((string)(int)($orphan_row['size_bytes'] ?? 0)); ?>" data-file-path="<?php echo esc_attr((string)($orphan_row['path'] ?? '')); ?>" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: file path. */ __('Select %s', 'rrze-multisite-manager'), (string)($orphan_row['path'] ?? ''))); ?>"></td>
                                                <td><code><?php echo esc_html((string)($orphan_row['path'] ?? '')); ?></code></td>
                                                <td><?php echo esc_html((string)($orphan_row['type_label'] ?? '')); ?></td>
                                                <td><?php echo esc_html($storageAttachmentAuthorLabel($orphan_row)); ?></td>
                                                <td class="rrze-msm-col-numeric"><?php echo esc_html((string)($orphan_row['size_label'] ?? '')); ?></td>
                                                <td><?php echo esc_html((string)($orphan_row['modified_label'] ?? '')); ?></td>
                                                <td class="rrze-msm-col-actions rrze-msm-col-actions-text">
                                                    <div class="rrze-msm-site-actions">
                                                        <?php if (!empty($orphan_row['file_url'])) { ?>
                                                            <a class="button button-secondary" href="<?php echo esc_url((string)$orphan_row['file_url']); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Open file', 'rrze-multisite-manager'); ?></a>
                                                            <a class="button button-secondary" href="<?php echo esc_url('https://www.google.com/search?q=' . rawurlencode('"' . (string)$orphan_row['file_url'] . '"')); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__('Search on Google', 'rrze-multisite-manager'); ?></a>
                                                            <button
                                                                type="button"
                                                                class="button button-primary rrze-msm-open-orphan-file-delete-modal"
                                                                data-site-id="<?php echo esc_attr((string)$site_id); ?>"
                                                                data-file-path="<?php echo esc_attr((string)($orphan_row['path'] ?? '')); ?>"
                                                                data-size-bytes="<?php echo esc_attr((string)(int)($orphan_row['size_bytes'] ?? 0)); ?>"
                                                                data-delete-nonce="<?php echo esc_attr(wp_create_nonce('rrze_multisite_manager_delete_orphan_file_' . $site_id . '_' . (string)($orphan_row['path'] ?? ''))); ?>">
                                                                <?php echo esc_html__('Delete file', 'rrze-multisite-manager'); ?>
                                                            </button>
                                                        <?php } ?>
                                                    </div>
                                                </td>
                                            </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                                <div class="tablenav bottom">
                                    <div class="tablenav-pages rrze-msm-site-table-pagination" aria-label="<?php echo esc_attr__('Pagination', 'rrze-multisite-manager'); ?>"></div>
                                </div>
                            </div>
                            <p class="rrze-msm-site-actions">
                                <button
                                    type="button"
                                    class="button button-secondary rrze-msm-toggle-orphan-file-selection"
                                    data-select-label="<?php echo esc_attr__('Select all', 'rrze-multisite-manager'); ?>"
                                    data-unselect-label="<?php echo esc_attr__('Clear selection', 'rrze-multisite-manager'); ?>">
                                    <?php echo esc_html__('Select all', 'rrze-multisite-manager'); ?>
                                </button>
                                <button type="button" class="button button-primary rrze-msm-open-orphan-file-bulk-delete-modal" data-site-id="<?php echo esc_attr((string)$site_id); ?>" data-delete-nonce="<?php echo esc_attr(wp_create_nonce('rrze_multisite_manager_delete_orphan_files_' . $site_id)); ?>"><?php echo esc_html__('Delete selected files', 'rrze-multisite-manager'); ?></button>
                            </p>
                            </form>
                        <?php } ?>
                    <?php } elseif (!$orphanAnalysisComplete) { ?>
                        <div class="notice notice-info inline">
                            <p><?php echo esc_html__('The base analysis is complete. Only after the reference check can the page say reliably which files are no longer needed.', 'rrze-multisite-manager'); ?></p>
                        </div>
                    <?php } else { ?>
                        <p><?php echo esc_html__('No files that may no longer be needed were found.', 'rrze-multisite-manager'); ?></p>
                    <?php } ?>
                </section>
            <?php } else { ?>
                <section class="rrze-msm-widget rrze-msm-widget-span-12">
                    <div class="notice notice-info inline">
                        <p><?php echo esc_html__('There is no completed storage analysis for this website yet. Start the base analysis above. As soon as it finishes, the detail tables will appear here.', 'rrze-multisite-manager'); ?></p>
                    </div>
                </section>
            <?php } ?>

                <?php // The JavaScript picks the wording from these attributes: kind of entry and whether media library entries go to the trash (MEDIA_TRASH). ?>
                <div
                    class="rrze-msm-modal"
                    id="rrze-msm-orphan-file-delete-modal"
                    data-media-trash="<?php echo !empty($media_trash_enabled) ? '1' : '0'; ?>"
                    data-title-file="<?php echo esc_attr__('Permanently delete files', 'rrze-multisite-manager'); ?>"
                    data-title-attachment="<?php echo esc_attr__('Permanently delete media library entries', 'rrze-multisite-manager'); ?>"
                    data-title-attachment-trash="<?php echo esc_attr__('Move media library entries to the trash', 'rrze-multisite-manager'); ?>"
                    data-message-file="<?php echo esc_attr__('These files have no media library entry and are removed directly from the uploads folder. This cannot be undone; they can only be restored from a backup.', 'rrze-multisite-manager'); ?>"
                    data-message-attachment="<?php echo esc_attr__('The media library entries and their files are deleted permanently. This cannot be undone; they can only be restored from a backup.', 'rrze-multisite-manager'); ?>"
                    data-message-attachment-trash="<?php echo esc_attr__('The media library entries are moved to the trash of the media library and can be restored there.', 'rrze-multisite-manager'); ?>"
                    data-confirm-permanent="<?php echo esc_attr__('I understand that the selection will be deleted permanently.', 'rrze-multisite-manager'); ?>"
                    data-confirm-trash="<?php echo esc_attr__('I understand that the selection will be moved to the trash.', 'rrze-multisite-manager'); ?>"
                    data-submit-permanent="<?php echo esc_attr__('Delete permanently', 'rrze-multisite-manager'); ?>"
                    data-submit-trash="<?php echo esc_attr__('Move to trash', 'rrze-multisite-manager'); ?>"
                    data-count-one="<?php echo esc_attr__('1 entry', 'rrze-multisite-manager'); ?>"
                    data-count-many="<?php
                    /* translators: %s: number of selected entries (inserted by JavaScript). */
                    echo esc_attr__('%s entries', 'rrze-multisite-manager');
                    ?>"
                    data-summary="<?php
                    /* translators: 1: number of entries, 2: total size (both inserted by JavaScript). */
                    echo esc_attr__('Selected: %1$s, together %2$s', 'rrze-multisite-manager');
                    ?>"
                    hidden>
                    <div class="rrze-msm-modal-backdrop rrze-msm-close-orphan-file-delete-modal"></div>
                    <div class="rrze-msm-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="rrze-msm-orphan-file-delete-title" aria-describedby="rrze-msm-orphan-file-delete-message rrze-msm-orphan-file-delete-summary rrze-msm-orphan-file-delete-limits">
                        <h3 id="rrze-msm-orphan-file-delete-title"><?php echo esc_html__('Permanently delete files', 'rrze-multisite-manager'); ?></h3>
                        <p class="rrze-msm-modal-text" id="rrze-msm-orphan-file-delete-message"></p>
                        <p class="rrze-msm-modal-summary" id="rrze-msm-orphan-file-delete-summary"></p>
                        <p class="rrze-msm-modal-target"><span id="rrze-msm-orphan-file-delete-target"></span></p>
                        <p class="rrze-msm-modal-limits" id="rrze-msm-orphan-file-delete-limits"><?php echo esc_html__('The analysis checked content, blocks, templates, widgets and selected additional fields of this website. Uses in theme options, in most other additional fields, on other websites or in external documents are not detected. If in doubt, look at the file first.', 'rrze-multisite-manager'); ?></p>
                        <form method="post" action="<?php echo esc_url((string)$orphan_file_delete_action); ?>">
                            <input type="hidden" name="action" value="rrze_multisite_manager_delete_orphan_file">
                            <input type="hidden" name="site_id" id="rrze-msm-orphan-file-delete-site-id" value="">
                            <input type="hidden" name="relative_path" id="rrze-msm-orphan-file-delete-path" value="">
                            <input type="hidden" name="_wpnonce" id="rrze-msm-orphan-file-delete-nonce" value="">
                            <div id="rrze-msm-orphan-file-delete-paths"></div>
                            <label class="rrze-msm-modal-checkbox">
                                <input type="checkbox" id="rrze-msm-orphan-file-delete-confirm">
                                <span id="rrze-msm-orphan-file-delete-confirm-label"><?php echo esc_html__('I understand that the selection will be deleted permanently.', 'rrze-multisite-manager'); ?></span>
                            </label>
                            <div class="rrze-msm-modal-actions">
                                <button type="button" class="button button-secondary rrze-msm-close-orphan-file-delete-modal"><?php echo esc_html__('Cancel', 'rrze-multisite-manager'); ?></button>
                                <button type="submit" class="button button-primary" id="rrze-msm-orphan-file-delete-submit"><?php echo esc_html__('Delete permanently', 'rrze-multisite-manager'); ?></button>
                            </div>
                        </form>
                    </div>
                </div>


            <?php } ?>
        <?php } ?>
    </div>
</div>
