<?php

defined('ABSPATH') || exit;

$analysisTab = $analysis_tab === 'blocks' ? 'blocks' : 'shortcodes';
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only display parameter (filter text).
$filter = isset($_GET['analysis_filter']) ? sanitize_text_field(wp_unslash(substr((string)$_GET['analysis_filter'], 0, 1024))) : '';
$entries = is_array($analysis_result[$analysisTab] ?? null) ? $analysis_result[$analysisTab] : [];
$entryNameKey = $analysisTab === 'blocks' ? 'block' : 'shortcode';
$baseArgs = ['site_id' => (int)$site_id, 'analysis_tab' => $analysisTab];
$canViewPluginDetails = !empty($can_view_plugin_details);
$shortcodeUrl = add_query_arg(['site_id' => (int)$site_id, 'analysis_tab' => 'shortcodes'], $analysis_base_url);
$blockUrl = add_query_arg(['site_id' => (int)$site_id, 'analysis_tab' => 'blocks'], $analysis_base_url);
$sortColumns = $analysisTab === 'shortcodes'
    ? ['shortcode']
    : ['block', 'category', 'description'];
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only sort parameters, checked against the sortable columns.
$sortBy = isset($_GET['analysis_sort']) ? sanitize_key((string)wp_unslash($_GET['analysis_sort'])) : $entryNameKey;
$sortBy = in_array($sortBy, $sortColumns, true) ? $sortBy : $entryNameKey;
$sortOrder = isset($_GET['analysis_order']) ? sanitize_key((string)wp_unslash($_GET['analysis_order'])) : 'asc';
// phpcs:enable WordPress.Security.NonceVerification.Recommended
$sortOrder = $sortOrder === 'desc' ? 'desc' : 'asc';
$analysisGeneratedAt = (string)($analysis_result['generated_at'] ?? '');
$analysisNextRunTimestamp = (int)$analysis_next_run_timestamp;
$foundShortcodeCount = (int)($analysis_result['shortcodes_distinct'] ?? 0);
$foundBlockCount = (int)($analysis_result['blocks_distinct'] ?? 0);
$analysisTruncated = !empty($analysis_result[$analysisTab . '_truncated']);
$omittedSourceCount = (int)($analysis_result[$analysisTab . '_omitted_count'] ?? 0);
$omittedSources = array_values(array_filter((array)($analysis_result[$analysisTab . '_omitted_sources'] ?? []), 'is_array'));
$limitOmittedCount = (int)($analysis_result[$analysisTab . '_limit_omitted'] ?? 0);
$analysedPostCount = max(
    (int)($analysis_status['total_posts'] ?? 0),
    (int)($analysis_status['processed_posts'] ?? 0),
    (int)($analysis_status['phases']['shortcodes']['total_posts'] ?? 0),
    (int)($analysis_status['phases']['blocks']['total_posts'] ?? 0),
    (int)($analysis_result['total_posts'] ?? 0),
    (int)($analysis_result['processed_posts'] ?? 0)
);
$getSortUrl = static function (string $column) use ($analysis_base_url, $site_id, $analysisTab, $filter, $sortBy, $sortOrder): string {
    $nextOrder = $column === $sortBy && $sortOrder === 'asc' ? 'desc' : 'asc';
    $args = [
        'site_id' => (int)$site_id,
        'analysis_tab' => $analysisTab,
        'analysis_sort' => $column,
        'analysis_order' => $nextOrder,
    ];

    if ($filter !== '') {
        $args['analysis_filter'] = $filter;
    }

    return add_query_arg($args, $analysis_base_url);
};
$renderSortHeader = static function (string $column, string $label) use ($getSortUrl, $sortBy, $sortOrder): string {
    $isCurrent = $column === $sortBy;
    $indicator = $isCurrent ? ($sortOrder === 'asc' ? ' ▲' : ' ▼') : '';
    $ariaSort = $isCurrent ? ($sortOrder === 'asc' ? 'ascending' : 'descending') : 'none';

    return '<th aria-sort="' . esc_attr($ariaSort) . '"><a href="' . esc_url($getSortUrl($column)) . '">' . esc_html($label . $indicator) . '</a></th>';
};
$renderLocation = static function (array $location): string {
    $title = (string)($location['post_title'] ?? '');
    $url = (string)($location['post_url'] ?? '');
    $metaKeys = (array)($location['meta_keys'] ?? []);
    $html = '<li>';

    if ($url !== '') {
        $html .= '<a href="' . esc_url($url) . '">' . esc_html($title) . '</a>';
    } else {
        $html .= esc_html($title);
    }

    if (!empty($metaKeys)) {
        /* translators: %s: comma-separated post meta field names. */
        $html .= ' <span class="description">' . esc_html(sprintf(__('Meta fields: %s', 'rrze-multisite-manager'), implode(', ', $metaKeys))) . '</span>';
    }

    return $html . '</li>';
};

$groupedEntries = [];

foreach ($entries as $entry) {
    if (!is_array($entry)) {
        continue;
    }

    $entryName = (string)($entry[$entryNameKey] ?? '');

    if ($entryName === '') {
        continue;
    }

    $groupKey = strtolower($entryName);

    if (!isset($groupedEntries[$groupKey])) {
        $entry['locations'] = [];
        $entry['raw_shortcodes'] = [];
        $entry['location_sort'] = '';
        $groupedEntries[$groupKey] = $entry;
    }

    if ($analysisTab === 'shortcodes') {
        $rawShortcode = (string)($entry['raw_shortcode'] ?? '[' . $entryName . ']');
        $groupedEntries[$groupKey]['raw_shortcodes'][$rawShortcode] = $rawShortcode;
    }

    foreach (['block_title', 'origin', 'description', 'category'] as $detailKey) {
        if (empty($groupedEntries[$groupKey][$detailKey]) && !empty($entry[$detailKey])) {
            $groupedEntries[$groupKey][$detailKey] = $entry[$detailKey];
        }
    }

    $locationKey = !empty($entry['post_id'])
        ? 'post-' . (int)$entry['post_id']
        : 'url-' . md5((string)($entry['post_url'] ?? '') . (string)($entry['post_title'] ?? ''));

    if (!isset($groupedEntries[$groupKey]['locations'][$locationKey])) {
        $groupedEntries[$groupKey]['locations'][$locationKey] = [
            'post_title' => (string)($entry['post_title'] ?? ''),
            'post_url' => (string)($entry['post_url'] ?? ''),
            'meta_keys' => [],
        ];
    }

    if (!empty($entry['metadata_key'])) {
        $groupedEntries[$groupKey]['locations'][$locationKey]['meta_keys'][(string)$entry['metadata_key']] = (string)$entry['metadata_key'];
    }
}

$entries = array_values($groupedEntries);

foreach ($entries as &$entry) {
    $entry['locations'] = array_values((array)($entry['locations'] ?? []));
    $entry['raw_shortcodes'] = array_values((array)($entry['raw_shortcodes'] ?? []));
    $entry['location_sort'] = implode(' ', array_map(static fn ($location): string => (string)($location['post_title'] ?? ''), $entry['locations']));
}
unset($entry);

$showBlockDescription = $analysisTab === 'blocks' && (bool)array_filter($entries, static fn ($entry): bool => trim((string)($entry['description'] ?? '')) !== '');
$columnCount = $analysisTab === 'shortcodes'
    ? 3
    : 3 + (int)$showBlockDescription;

?>
<div class="wrap rrze-multisite-manager-admin <?php echo esc_attr($mode_class); ?>">
    <div class="rrze-msm-page-shell">
        <div class="rrze-msm-page-header">
            <div>
                <h1><?php echo esc_html__('Shortcodes and Blocks', 'rrze-multisite-manager'); ?></h1>
            </div>
            <div class="rrze-msm-header-controls">
                <button type="button" class="button button-secondary rrze-msm-mode-toggle" data-next-mode="<?php echo esc_attr(str_contains($mode_class, 'dark') ? 'light' : 'dark'); ?>"><?php echo esc_html($mode_toggle_label); ?></button>
            </div>
        </div>

        <?php if (!$is_local_page && $site_id <= 0) { ?>
            <section class="rrze-msm-widget rrze-msm-widget-span-12 rrze-msm-details-selector rrze-msm-details-selector-empty">
                <div class="rrze-msm-site-search-wrap">
                    <input id="rrze-msm-site-search" class="regular-text" type="search" placeholder="<?php echo esc_attr($site_search_placeholder); ?>" autocomplete="off">
                    <div class="rrze-msm-site-search-results" id="rrze-msm-site-search-results"></div>
                </div>
            </section>
        <?php } elseif (!empty($site_summary)) { ?>
            <section class="rrze-msm-widget rrze-msm-widget-span-12">
                <header class="rrze-msm-widget-header">
                    <h2><?php echo esc_html((string)($site_summary['name'] ?? '')); ?></h2>
                    <p><?php echo esc_html((string)($site_summary['url'] ?? '')); ?></p>
                </header>
                <?php if ($requested === '1') { ?>
                    <div class="notice notice-success inline"><p><?php echo esc_html__('The shortcode and block analysis has been scheduled.', 'rrze-multisite-manager'); ?></p></div>
                <?php } elseif ($requested === 'individual-restart') { ?>
                    <div class="notice notice-success inline"><p><?php echo esc_html__('The failed shared analysis has been restarted as an individual task.', 'rrze-multisite-manager'); ?></p></div>
                <?php } elseif ($requested === 'running') { ?>
                    <div class="notice notice-info inline"><p><?php echo esc_html__('The shortcode and block analysis is already running.', 'rrze-multisite-manager'); ?></p></div>
                <?php } elseif ($requested === 'inactive') { ?>
                    <div class="notice notice-warning inline"><p><?php echo esc_html__('The shortcode and block analysis cannot be scheduled for this inactive website.', 'rrze-multisite-manager'); ?></p></div>
                <?php } elseif ($requested === 'failed') { ?>
                    <div class="notice notice-error inline"><p><?php echo esc_html__('The shortcode and block analysis task could not be scheduled. Please check the error log.', 'rrze-multisite-manager'); ?></p></div>
                <?php } ?>
                <?php if (!empty($is_local_page) && !is_super_admin() && !empty($show_analysis_request_notice) && empty($analysis_is_configured)) { ?>
                    <div class="notice notice-info inline"><p><?php
                    /* translators: %s: email address for analysis requests (linked). */
                    echo wp_kses(sprintf(esc_html__('No shortcode and block analysis is currently configured for this website. To request one, please email %s.', 'rrze-multisite-manager'), \RRZE\MultisiteManager\Support\WidgetMarkup::mailLink((string)$network_administrator_email)), ['a' => ['href' => true]]);
                    ?></p></div>
                <?php } ?>
                <div class="notice notice-info inline rrze-msm-analysis-scope">
                    <p><strong><?php echo esc_html__('Scope of the analysis', 'rrze-multisite-manager'); ?></strong></p>
                    <ul>
                        <li><?php echo esc_html__('Searched is only the content of posts and pages (all statuses except automatic drafts, revisions and the trash).', 'rrze-multisite-manager'); ?></li>
                        <li><?php echo esc_html__('Not included: post metadata (for example custom fields or page builder data), other content types, widgets, menus and settings of themes and plugins. Shortcodes or blocks used only there are not listed.', 'rrze-multisite-manager'); ?></li>
                        <li><?php echo esc_html__('Every text in square brackets that has the form of a shortcode is listed, for example also [PDF]. A listed shortcode is therefore not necessarily provided by a plugin.', 'rrze-multisite-manager'); ?></li>
                        <li><?php echo esc_html__('Content above the configured input size and findings beyond the result limit are not evaluated; such results are marked as incomplete.', 'rrze-multisite-manager'); ?></li>
                    </ul>
                </div>
                <ul>
                    <li>
                        <?php
                        echo esc_html(
                            sprintf(
                                /* translators: 1: date and time of the last analysis, 2: date and time of the next scheduled analysis. */
                                __('Last analysis: %1$s (Next scheduled analysis: %2$s)', 'rrze-multisite-manager'),
                                $analysisGeneratedAt !== '' ? get_date_from_gmt($analysisGeneratedAt, 'd.m.Y H:i') : '-',
                                $analysisNextRunTimestamp > 0 ? wp_date('d.m.Y H:i', $analysisNextRunTimestamp) : '-'
                            )
                        );
                        ?>
                    </li>
                    <li><?php
                    /* translators: %d: number of searched posts and pages. */
                    echo esc_html(sprintf(__('Searched posts and pages: %d', 'rrze-multisite-manager'), $analysedPostCount));
                    ?></li>
                    <li><?php
                    /* translators: %d: number of distinct blocks found. */
                    echo esc_html(sprintf(__('Found blocks: %d', 'rrze-multisite-manager'), $foundBlockCount));
                    ?></li>
                    <li><?php
                    /* translators: %d: number of distinct shortcodes found. */
                    echo esc_html(sprintf(__('Found shortcodes: %d', 'rrze-multisite-manager'), $foundShortcodeCount));
                    ?></li>
                </ul>
                <?php if (!empty($can_request_analysis) && ($analysis_assignment_mode ?? 'unassigned') !== 'batch') { ?>
                    <form method="post" action="<?php echo esc_url($request_action); ?>">
                        <input type="hidden" name="site_id" value="<?php echo esc_attr((string)$site_id); ?>">
                        <input type="hidden" name="redirect_to" value="<?php echo esc_attr(add_query_arg(['site_id' => (int)$site_id, 'analysis_tab' => $analysisTab], $analysis_base_url)); ?>">
                        <?php wp_nonce_field('rrze_msm_request_shortcode_block_analysis_' . (int)$site_id); ?>
                        <button type="submit" class="button button-secondary"><?php echo esc_html__('Request analysis', 'rrze-multisite-manager'); ?></button>
                    </form>
                <?php } ?>
            </section>

            <nav class="nav-tab-wrapper rrze-msm-page-tabs" aria-label="<?php echo esc_attr__('Analysis result types', 'rrze-multisite-manager'); ?>">
                <a class="nav-tab<?php echo $analysisTab === 'shortcodes' ? ' nav-tab-active' : ''; ?>"<?php echo $analysisTab === 'shortcodes' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url($shortcodeUrl); ?>"><?php echo esc_html__('Shortcodes', 'rrze-multisite-manager'); ?></a>
                <a class="nav-tab<?php echo $analysisTab === 'blocks' ? ' nav-tab-active' : ''; ?>"<?php echo $analysisTab === 'blocks' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url($blockUrl); ?>"><?php echo esc_html__('Blocks', 'rrze-multisite-manager'); ?></a>
            </nav>

            <section class="rrze-msm-widget rrze-msm-widget-span-12">
                <header class="rrze-msm-widget-header">
                    <h2><?php echo esc_html($analysisTab === 'blocks' ? __('Blocks', 'rrze-multisite-manager') : __('Shortcodes', 'rrze-multisite-manager')); ?></h2>
                </header>
                <form method="get" class="rrze-msm-table-filter">
                    <?php foreach ($baseArgs as $key => $value) { ?>
                        <input type="hidden" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr((string)$value); ?>">
                    <?php } ?>
                    <input type="hidden" name="page" value="<?php echo esc_attr(sanitize_key((string)wp_unslash($_GET['page'] ?? ''))); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation parameter (admin page). ?>">
                    <label for="rrze-msm-analysis-filter"><?php echo esc_html($analysisTab === 'blocks' ? __('Filter blocks', 'rrze-multisite-manager') : __('Filter shortcodes', 'rrze-multisite-manager')); ?></label>
                    <input id="rrze-msm-analysis-filter" type="search" name="analysis_filter" value="<?php echo esc_attr($filter); ?>">
                    <button type="submit" class="button button-secondary"><?php echo esc_html__('Filter', 'rrze-multisite-manager'); ?></button>
                </form>
                <?php if ($analysisTruncated) { ?>
                    <div class="notice notice-warning inline">
                        <p><?php echo esc_html__('The analysis reached a data limit. Some findings or oversized input values were omitted or shortened; these results are incomplete.', 'rrze-multisite-manager'); ?></p>
                        <?php if ($omittedSourceCount > 0) { ?>
                            <p><?php echo esc_html(sprintf(
                                /* translators: %d: number of data-limit events. */
                                _n('%d data-limit event was recorded.', '%d data-limit events were recorded.', $omittedSourceCount, 'rrze-multisite-manager'),
                                $omittedSourceCount
                            )); ?></p>
                        <?php } else { ?>
                            <p><?php echo esc_html__('This result was generated before detailed data-limit diagnostics were available. Run the analysis again to identify the affected source.', 'rrze-multisite-manager'); ?></p>
                        <?php } ?>
                        <?php if (!empty($omittedSources)) { ?>
                            <ul>
                                <?php foreach ($omittedSources as $source) { ?>
                                    <?php $postId = (int)($source['post_id'] ?? 0); ?>
                                    <?php $postTitle = (string)($source['post_title'] ?? ''); ?>
                                    <?php $metadataKey = (string)($source['metadata_key'] ?? ''); ?>
                                    <?php $field = (string)($source['field'] ?? ''); ?>
                                    <?php
                                    $postTitleLabel = $postTitle !== '' ? $postTitle : __('without title', 'rrze-multisite-manager');
                                    $postTitleLink = $postId > 0
                                        ? '<a href="' . esc_url(get_admin_url((int)$site_id, 'post.php?post=' . $postId . '&action=edit')) . '">' . esc_html($postTitleLabel) . '</a>'
                                        : esc_html($postTitleLabel);
                                    ?>
                                    <li>
                                        <?php if (($source['reason'] ?? '') === 'post_meta_too_large') { ?>
                                            <?php echo wp_kses_post(sprintf(
                                                /* translators: 1: post ID, 2: post title, 3: meta key, 4: configured input limit. */
                                                __('Post #%1$d (%2$s), meta field %3$s: value exceeds the %4$s input limit.', 'rrze-multisite-manager'),
                                                $postId,
                                                $postTitleLink,
                                                esc_html($metadataKey),
                                                esc_html($analysis_input_limit_label)
                                            )); ?>
                                        <?php } elseif (($source['reason'] ?? '') === 'finding_count_limit' && $limitOmittedCount > 0) { ?>
                                            <?php echo wp_kses_post(sprintf(
                                                /* translators: 1: configured result limit, 2: post ID, 3: post title, 4: number of findings that were not stored. */
                                                _n(
                                                    'The result limit of %1$s findings was reached. From post #%2$d (%3$s) on, %4$s further finding was not stored.',
                                                    'The result limit of %1$s findings was reached. From post #%2$d (%3$s) on, %4$s further findings were not stored.',
                                                    $limitOmittedCount,
                                                    'rrze-multisite-manager'
                                                ),
                                                esc_html(number_format_i18n(max(0, (int)($source['limit'] ?? 0)))),
                                                $postId,
                                                $postTitleLink,
                                                esc_html(number_format_i18n($limitOmittedCount))
                                            )); ?>
                                        <?php } elseif (($source['reason'] ?? '') === 'finding_count_limit') { ?>
                                            <?php echo wp_kses_post(sprintf(
                                                /* translators: 1: post ID, 2: post title. */
                                                __('Further findings were omitted after the configured result limit was reached at post #%1$d (%2$s).', 'rrze-multisite-manager'),
                                                $postId,
                                                $postTitleLink
                                            )); ?>
                                        <?php } elseif (($source['reason'] ?? '') === 'finding_bytes_limit') { ?>
                                            <?php echo wp_kses_post(sprintf(
                                                /* translators: 1: post ID, 2: post title. */
                                                __('A finding was omitted because the result-size limit was reached at post #%1$d (%2$s).', 'rrze-multisite-manager'),
                                                $postId,
                                                $postTitleLink
                                            )); ?>
                                        <?php } elseif (($source['reason'] ?? '') === 'finding_value_shortened') { ?>
                                            <?php echo wp_kses_post(sprintf(
                                                /* translators: 1: post ID, 2: post title, 3: finding field. */
                                                __('The %3$s field was shortened for the finding at post #%1$d (%2$s).', 'rrze-multisite-manager'),
                                                $postId,
                                                $postTitleLink,
                                                esc_html($field)
                                            )); ?>
                                        <?php } else { ?>
                                            <?php echo wp_kses_post(sprintf(
                                                /* translators: 1: post ID, 2: post title, 3: configured input limit. */
                                                __('Post #%1$d (%2$s): content exceeds the %3$s input limit.', 'rrze-multisite-manager'),
                                                $postId,
                                                $postTitleLink,
                                                esc_html($analysis_input_limit_label)
                                            )); ?>
                                        <?php } ?>
                                    </li>
                                <?php } ?>
                            </ul>
                        <?php } ?>
                    </div>
                <?php } ?>
                <?php if (isset($analysis_list_table) && $analysis_list_table instanceof \WP_List_Table) { ?>
                    <?php $analysis_list_table->display(); ?>
                <?php } else { ?>
                <nav class="tablenav" aria-label="<?php echo esc_attr__('Analysis result pages', 'rrze-multisite-manager'); ?>">
                    <?php $resultPage = max(1, (int)($analysis_result['page'] ?? 1)); ?>
                    <?php $pageArgs = $baseArgs + ['analysis_filter' => $filter, 'analysis_sort' => $sortBy, 'analysis_order' => $sortOrder]; ?>
                    <?php if ($resultPage > 1) { ?>
                        <a class="button" href="<?php echo esc_url(add_query_arg($pageArgs + ['analysis_page' => $resultPage - 1], $analysis_base_url)); ?>"><?php echo esc_html__('Previous page', 'rrze-multisite-manager'); ?></a>
                    <?php } ?>
                    <span><?php echo esc_html(sprintf(/* translators: %d: result page number. */ __('Page %d — up to 50 findings per page; locations are grouped within this page.', 'rrze-multisite-manager'), $resultPage)); ?></span>
                    <?php if (!empty($analysis_result['has_more'])) { ?>
                        <a class="button" href="<?php echo esc_url(add_query_arg($pageArgs + ['analysis_page' => $resultPage + 1], $analysis_base_url)); ?>"><?php echo esc_html__('Next page', 'rrze-multisite-manager'); ?></a>
                    <?php } ?>
                </nav>
                <table class="widefat striped rrze-msm-table rrze-msm-shortcode-analysis-table">
                    <caption class="screen-reader-text"><?php echo esc_html($analysisTab === 'blocks' ? __('Blocks', 'rrze-multisite-manager') : __('Shortcodes', 'rrze-multisite-manager')); ?></caption>
                    <thead><tr>
                        <?php echo $renderSortHeader($entryNameKey, $analysisTab === 'blocks' ? _x('Block', 'Block editor content', 'rrze-multisite-manager') : __('Shortcode', 'rrze-multisite-manager')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Header helper escapes URL and label. ?>
                        <?php if ($analysisTab === 'blocks') { ?>
                            <?php echo $renderSortHeader('category', __('Category', 'rrze-multisite-manager')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Header helper escapes URL and label. ?>
                        <?php } ?>
                        <th><?php echo esc_html__('Location(s)', 'rrze-multisite-manager'); ?></th>
                        <?php if ($analysisTab === 'shortcodes') { ?><th><?php echo esc_html__('Raw shortcode', 'rrze-multisite-manager'); ?></th><?php } ?>
                        <?php if ($analysisTab === 'blocks' && $showBlockDescription) { ?><?php echo $renderSortHeader('description', __('Description', 'rrze-multisite-manager')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Header helper escapes URL and label. ?><?php } ?>
                    </tr></thead>
                    <tbody>
                        <?php if (empty($entries)) { ?>
                            <tr><td colspan="<?php echo esc_attr((string)$columnCount); ?>"><?php echo esc_html__('No results are available yet.', 'rrze-multisite-manager'); ?></td></tr>
                        <?php } else { foreach ($entries as $entry) { ?>
                            <tr>
                                <td><strong><?php echo esc_html((string)($entry[$analysisTab === 'blocks' ? 'block_title' : $entryNameKey] ?? ($entry[$entryNameKey] ?? ''))); ?></strong><?php if ($analysisTab === 'blocks') { ?><br><code><?php echo esc_html((string)($entry['block'] ?? '')); ?></code><?php } ?></td>
                                <?php if ($analysisTab === 'blocks') { ?>
                                    <td><?php echo esc_html((string)($entry['category'] ?? '')); ?></td>
                                <?php } ?>
                                <td>
                                    <?php $locations = (array)($entry['locations'] ?? []); ?>
                                    <ul>
                                        <?php foreach (array_slice($locations, 0, 10) as $location) { ?>
                                            <?php echo $renderLocation($location); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Location helper escapes all values. ?>
                                        <?php } ?>
                                    </ul>
                                    <?php if (count($locations) > 10) { ?>
                                        <details><summary><?php echo esc_html__('Show more…', 'rrze-multisite-manager'); ?></summary>
                                            <ul>
                                                <?php foreach (array_slice($locations, 10) as $location) { ?>
                                                    <?php echo $renderLocation($location); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Location helper escapes all values. ?>
                                                <?php } ?>
                                            </ul>
                                        </details>
                                    <?php } ?>
                                </td>
                                <?php if ($analysisTab === 'shortcodes') { ?>
                                    <td>
                                        <?php $rawShortcodes = (array)($entry['raw_shortcodes'] ?? []); ?>
                                        <ul><?php foreach (array_slice($rawShortcodes, 0, 10) as $rawShortcode) { ?><li><code><?php echo esc_html((string)$rawShortcode); ?></code></li><?php } ?></ul>
                                        <?php if (count($rawShortcodes) > 10) { ?>
                                            <details><summary><?php echo esc_html__('Show more…', 'rrze-multisite-manager'); ?></summary>
                                                <ul><?php foreach (array_slice($rawShortcodes, 10) as $rawShortcode) { ?><li><code><?php echo esc_html((string)$rawShortcode); ?></code></li><?php } ?></ul>
                                            </details>
                                        <?php } ?>
                                    </td>
                                <?php } ?>
                                <?php if ($analysisTab === 'blocks' && $showBlockDescription) { ?><td><?php echo esc_html((string)($entry['description'] ?? '')); ?></td><?php } ?>
                            </tr>
                        <?php } } ?>
                    </tbody>
                </table>
                <?php } ?>
            </section>
        <?php } ?>
    </div>
</div>
