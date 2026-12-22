<?php
defined('ABSPATH') || exit;
?>
<div class="wrap rrze-multisite-manager-admin <?php echo esc_attr($mode_class); ?>">
    <?php $site_detail_current_section = !empty($site_detail_current_section) ? (string)$site_detail_current_section : 'overview'; ?>
    <div class="rrze-msm-page-shell">
        <div class="rrze-msm-page-header">
            <div>
                <h1><?php echo esc_html__('Website Details', 'rrze-multisite-manager'); ?></h1>
            </div>
            <div class="rrze-msm-header-controls">
                <?php if (!empty($site_details)) { ?>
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

        <?php if (empty($site_details)) { ?>
            <section class="rrze-msm-detail-search-entry">
                <div class="rrze-msm-detail-search-entry-inner">
                    <label class="screen-reader-text" for="rrze-msm-site-search"><?php echo esc_html__('Search website', 'rrze-multisite-manager'); ?></label>
                    <input id="rrze-msm-site-search" class="regular-text" type="search" placeholder="<?php echo esc_attr($site_search_placeholder); ?>" autocomplete="off">
                    <div class="rrze-msm-site-search-results" id="rrze-msm-site-search-results"></div>
                </div>
            </section>
        <?php } ?>

        <?php if (!empty($site_details)) { ?>
            <section class="rrze-msm-widget rrze-msm-widget-span-12 rrze-msm-site-details-hero">
                <header class="rrze-msm-widget-header">
                    <h2><?php echo esc_html((string)$site_details['name']); ?></h2>
                    <p><a href="<?php echo esc_url((string)$site_details['url']); ?>"><?php echo esc_html((string)$site_details['url']); ?></a></p>
                </header>
                <div class="rrze-msm-site-details-hero-grid">
                    <div class="rrze-msm-site-details-logo">
                        <?php if (!empty($site_details['branding']['url'])) { ?>
                            <img src="<?php echo esc_url((string)$site_details['branding']['url']); ?>" alt="<?php echo esc_attr((string)$site_details['name']); ?>">
                        <?php } else { ?>
                            <span class="rrze-msm-site-branding-empty"><?php echo esc_html__('No logo', 'rrze-multisite-manager'); ?></span>
                        <?php } ?>
                    </div>
                    <div class="rrze-msm-site-details-meta">
                        <div class="rrze-msm-site-details-meta-item">
                            <strong><?php echo esc_html__('Status', 'rrze-multisite-manager'); ?></strong>
                            <div><?php
                                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Dashboard::renderStatusBadgesHtml() escapes all values.
                                echo $status_badges_html; ?></div>
                        </div>
                        <div class="rrze-msm-site-details-meta-item">
                            <strong><?php echo esc_html__('Actions', 'rrze-multisite-manager'); ?></strong>
                            <div class="rrze-msm-site-details-actions"><?php
                                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SiteOverviewWidget::renderActionsForSite() escapes all values.
                                echo $site_actions; ?></div>
                        </div>
                        <div class="rrze-msm-site-details-meta-item">
                            <strong><?php echo esc_html__('Admin email', 'rrze-multisite-manager'); ?></strong>
                            <div><a href="mailto:<?php echo esc_attr((string)$site_details['admin_email']); ?>"><?php echo esc_html((string)$site_details['admin_email']); ?></a></div>
                        </div>
                        <div class="rrze-msm-site-details-meta-item">
                            <strong><?php echo esc_html__('Registered', 'rrze-multisite-manager'); ?></strong>
                            <div><?php echo esc_html((string)$site_details['registered_label']); ?></div>
                        </div>
                        <div class="rrze-msm-site-details-meta-item">
                            <strong><?php echo esc_html__('Last updated', 'rrze-multisite-manager'); ?></strong>
                            <div><?php echo esc_html((string)$site_details['last_updated_label']); ?></div>
                        </div>
                        <div class="rrze-msm-site-details-meta-item rrze-msm-site-details-storage-item">
                            <strong><?php echo esc_html__('Storage usage', 'rrze-multisite-manager'); ?></strong>
                            <?php
                            $usedPercent = isset($site_details['storage']['percent']) && is_int($site_details['storage']['percent']) ? max(0, min(100, (int)$site_details['storage']['percent'])) : 100;
                            $freePercent = max(0, 100 - $usedPercent);
                            $storageGradient = 'conic-gradient(var(--rrze-msm-status-info-bg) 0% ' . $usedPercent . '%, var(--rrze-msm-surface-alt) ' . $usedPercent . '% 100%)';
                            ?>
                            <div class="rrze-msm-site-storage-visual rrze-msm-site-storage-visual-compact">
                                <div class="rrze-msm-site-storage-pie" style="background: <?php echo esc_attr($storageGradient); ?>;"></div>
                                <div class="rrze-msm-site-storage-text">
                                    <strong><?php echo esc_html((string)($site_details['storage']['used_label'] ?? '')); ?></strong>
                                    <?php if (!empty($site_details['storage']['max_label'])) { ?>
                                        <br><?php echo esc_html(sprintf(/* translators: %s: storage limit, shown below the used storage (e.g. "2 GB"). */ __('Limit: %s', 'rrze-multisite-manager'), (string)$site_details['storage']['max_label'])); ?>
                                    <?php } ?>
                                    <?php if (isset($site_details['storage']['percent']) && is_int($site_details['storage']['percent'])) { ?>
                                        <br><?php echo esc_html(sprintf(/* translators: %d: storage usage percentage. */ __('%d%% used', 'rrze-multisite-manager'), (int)$site_details['storage']['percent'])); ?>
                                        <br><?php echo esc_html(sprintf(
                                            /* translators: %d: available storage percentage. */
                                            __('%d%% free', 'rrze-multisite-manager'),
                                            $freePercent
                                        )); ?>
                                    <?php } ?>
                                    <?php if (!empty($site_storage_analysis_url)) { ?>
                                        <br><a class="button button-secondary" href="<?php echo esc_url((string)$site_storage_analysis_url); ?>"><?php echo esc_html__('Analyze storage', 'rrze-multisite-manager'); ?></a>
                                    <?php } ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <nav class="nav-tab-wrapper rrze-msm-page-tabs" aria-label="<?php echo esc_attr__('Sections of website details', 'rrze-multisite-manager'); ?>">
                <a class="nav-tab<?php echo $site_detail_current_section === 'overview' ? ' nav-tab-active' : ''; ?>"<?php echo $site_detail_current_section === 'overview' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg(['site_id' => (int)$site_id, 'section' => 'overview'], $site_details_base_url)); ?>"><?php echo esc_html__('Overview', 'rrze-multisite-manager'); ?></a>
                <a class="nav-tab<?php echo $site_detail_current_section === 'users' ? ' nav-tab-active' : ''; ?>"<?php echo $site_detail_current_section === 'users' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg(['site_id' => (int)$site_id, 'section' => 'users'], $site_details_base_url)); ?>"><?php echo esc_html__('Users', 'rrze-multisite-manager'); ?></a>
                <a class="nav-tab<?php echo $site_detail_current_section === 'theme' ? ' nav-tab-active' : ''; ?>"<?php echo $site_detail_current_section === 'theme' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg(['site_id' => (int)$site_id, 'section' => 'theme'], $site_details_base_url)); ?>"><?php echo esc_html__('Theme', 'rrze-multisite-manager'); ?></a>
                <a class="nav-tab<?php echo $site_detail_current_section === 'plugins' ? ' nav-tab-active' : ''; ?>"<?php echo $site_detail_current_section === 'plugins' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg(['site_id' => (int)$site_id, 'section' => 'plugins'], $site_details_base_url)); ?>"><?php echo esc_html__('Plugins', 'rrze-multisite-manager'); ?></a>
                <a class="nav-tab<?php echo $site_detail_current_section === 'image-sizes' ? ' nav-tab-active' : ''; ?>"<?php echo $site_detail_current_section === 'image-sizes' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg(['site_id' => (int)$site_id, 'section' => 'image-sizes'], $site_details_base_url)); ?>"><?php echo esc_html__('Image sizes', 'rrze-multisite-manager'); ?></a>
                <a class="nav-tab<?php echo $site_detail_current_section === 'content' ? ' nav-tab-active' : ''; ?>"<?php echo $site_detail_current_section === 'content' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg(['site_id' => (int)$site_id, 'section' => 'content'], $site_details_base_url) . '#rrze-msm-site-content'); ?>"><?php echo esc_html__('Content types', 'rrze-multisite-manager'); ?></a>
                <a class="nav-tab<?php echo $site_detail_current_section === 'options' ? ' nav-tab-active' : ''; ?>"<?php echo $site_detail_current_section === 'options' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg(['site_id' => (int)$site_id, 'section' => 'options'], $site_details_base_url) . '#rrze-msm-site-options'); ?>"><?php echo esc_html__('Options', 'rrze-multisite-manager'); ?></a>
                <a class="nav-tab<?php echo $site_detail_current_section === 'process' ? ' nav-tab-active' : ''; ?>"<?php echo $site_detail_current_section === 'process' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg(['site_id' => (int)$site_id, 'section' => 'process'], $site_details_base_url) . '#rrze-msm-site-process'); ?>"><?php echo esc_html__('Process data', 'rrze-multisite-manager'); ?></a>
            </nav>

            <div class="rrze-msm-grid">
                <?php if ($site_detail_current_section === 'overview') { ?>
                <section class="rrze-msm-widget rrze-msm-widget-span-12">
                    <header class="rrze-msm-widget-header">
                        <h2><?php echo esc_html__('Status and monitoring', 'rrze-multisite-manager'); ?></h2>
                    </header>
                    <div id="rrze-msm-site-monitoring" class="rrze-msm-site-status-monitoring-grid">
                        <div class="rrze-msm-site-status-monitoring-data">
                            <table class="widefat striped rrze-msm-table">
                                <caption class="screen-reader-text"><?php echo esc_html__('Status and monitoring', 'rrze-multisite-manager'); ?></caption>
                                <thead>
                                    <tr>
                                        <th><?php echo esc_html__('Field', 'rrze-multisite-manager'); ?></th>
                                        <th><?php echo esc_html__('Value', 'rrze-multisite-manager'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($status_sections)) { ?>
                                        <?php foreach ($status_sections as $status_section) { ?>
                                            <tr>
                                                <td><?php echo esc_html(sprintf(
                                                    /* translators: 1: label, 2: value. */
                                                    __('%1$s: %2$s', 'rrze-multisite-manager'),
                                                    (string)$status_section['title'],
                                                    (string)$status_section['date_label']
                                                )); ?></td>
                                                <td><?php echo esc_html((string)$status_section['date_value']); ?></td>
                                            </tr>
                                            <tr>
                                                <td><?php echo esc_html(sprintf(
                                                    /* translators: 1: label, 2: value. */
                                                    __('%1$s: %2$s', 'rrze-multisite-manager'),
                                                    (string)$status_section['title'],
                                                    (string)$status_section['user_label']
                                                )); ?></td>
                                                <td><?php echo esc_html((string)$status_section['user_value']); ?></td>
                                            </tr>
                                            <tr>
                                                <td><?php echo esc_html(sprintf(/* translators: 1: label, 2: value. */ __('%1$s: %2$s', 'rrze-multisite-manager'), (string)$status_section['title'], __('Note', 'rrze-multisite-manager'))); ?></td>
                                                <td>
                                                    <?php if (trim((string)$status_section['note']) !== '') { ?>
                                                        <?php echo nl2br(esc_html((string)$status_section['note'])); ?>
                                                    <?php } else { ?>
                                                        <?php echo esc_html__('No note', 'rrze-multisite-manager'); ?>
                                                    <?php } ?>
                                                </td>
                                            </tr>
                                        <?php } ?>
                                    <?php } ?>
                                    <?php foreach ((array)$site_monitoring_rows as $site_monitoring_row) { ?>
                                        <tr>
                                            <td><?php echo esc_html((string)$site_monitoring_row['label']); ?></td>
                                            <td><?php echo nl2br(esc_html((string)$site_monitoring_row['value'])); ?></td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                            <?php if (!empty($site_monitoring_history) && is_array($site_monitoring_history)) { ?>
                                <h3><?php echo esc_html__('Latest monitoring checks', 'rrze-multisite-manager'); ?></h3>
                                <table class="widefat striped rrze-msm-table">
                                    <caption class="screen-reader-text"><?php echo esc_html__('Latest monitoring checks', 'rrze-multisite-manager'); ?></caption>
                                    <thead>
                                        <tr>
                                            <th><?php echo esc_html__('Timestamp', 'rrze-multisite-manager'); ?></th>
                                            <th><?php echo esc_html__('DNS', 'rrze-multisite-manager'); ?></th>
                                            <th><?php echo esc_html__('HTTP', 'rrze-multisite-manager'); ?></th>
                                            <th><?php echo esc_html__('Previous status', 'rrze-multisite-manager'); ?></th>
                                            <th><?php echo esc_html__('New status', 'rrze-multisite-manager'); ?></th>
                                            <th><?php echo esc_html__('Change', 'rrze-multisite-manager'); ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($site_monitoring_history as $site_monitoring_entry) { ?>
                                            <tr>
                                                <td><?php echo esc_html($this->formatStatusDate((string)($site_monitoring_entry['checked_at'] ?? ''))); ?></td>
                                                <td><?php echo esc_html((string)($site_monitoring_entry['dns_status_label'] ?? '')); ?></td>
                                                <td><?php echo esc_html((string)($site_monitoring_entry['http_status_label'] ?? '')); ?></td>
                                                <td><?php echo esc_html((string)($site_monitoring_entry['previous_status_label'] ?? __('Not set', 'rrze-multisite-manager'))); ?></td>
                                                <td><?php echo esc_html((string)($site_monitoring_entry['status_label'] ?? __('Not set', 'rrze-multisite-manager'))); ?></td>
                                                <td><?php echo esc_html(!empty($site_monitoring_entry['status_changed']) ? __('Yes', 'rrze-multisite-manager') : __('No', 'rrze-multisite-manager')); ?></td>
                                            </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            <?php } ?>
                        </div>
                        <div class="rrze-msm-site-status-monitoring-form">
                            <?php if (!empty($site_monitoring_notice_message)) { ?>
                                <div class="notice notice-success inline">
                                    <p><?php echo esc_html((string)$site_monitoring_notice_message); ?></p>
                                </div>
                            <?php } ?>
                            <h3><?php echo esc_html__('Set operational status manually', 'rrze-multisite-manager'); ?></h3>
                            <p><?php echo esc_html__('Here you only control the MSM operational status and the monitoring note. Core status flags such as archived or blocked remain unaffected.', 'rrze-multisite-manager'); ?></p>
                            <form method="post" action="<?php echo esc_url($site_monitoring_update_action); ?>">
                                <?php wp_nonce_field('rrze_multisite_manager_update_site_monitoring_status_' . (int)$site_id); ?>
                                <input type="hidden" name="site_id" value="<?php echo esc_attr((string)$site_id); ?>">
                                <table class="form-table" role="presentation">
                                    <tbody>
                                        <tr>
                                            <th scope="row">
                                                <label for="rrze-msm-operational-status"><?php echo esc_html__('Operational status', 'rrze-multisite-manager'); ?></label>
                                            </th>
                                            <td>
                                                <select id="rrze-msm-operational-status" name="operational_status">
                                                    <?php foreach ((array)$site_monitoring_operational_options as $site_monitoring_operational_value => $site_monitoring_operational_label) { ?>
                                                        <option value="<?php echo esc_attr((string)$site_monitoring_operational_value); ?>"<?php selected((string)($site_details['operational_status'] ?? ''), (string)$site_monitoring_operational_value); ?>><?php echo esc_html((string)$site_monitoring_operational_label); ?></option>
                                                    <?php } ?>
                                                </select>
                                            </td>
                                        </tr>
                                        <tr>
                                            <th scope="row">
                                                <label for="rrze-msm-monitoring-note"><?php echo esc_html__('Monitoring note', 'rrze-multisite-manager'); ?></label>
                                            </th>
                                            <td>
                                                <textarea id="rrze-msm-monitoring-note" name="monitoring_note" rows="4" class="large-text"><?php echo esc_textarea((string)($site_details['monitoring_note'] ?? '')); ?></textarea>
                                                <p class="description"><?php echo esc_html__('Intended for manual notes such as provisioning phase, known DNS problems, or planned shutdown.', 'rrze-multisite-manager'); ?></p>
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                                <p>
                                    <button type="submit" class="button button-secondary"><?php echo esc_html__('Save operational status', 'rrze-multisite-manager'); ?></button>
                                </p>
                            </form>
                        </div>
                    </div>
                </section>
                <?php } ?>

                <?php if ($site_detail_current_section === 'users') { ?>
                <section class="rrze-msm-widget rrze-msm-widget-span-12">
                    <header class="rrze-msm-widget-header">
                        <h2><?php echo esc_html__('Users', 'rrze-multisite-manager'); ?></h2>
                    </header>
                    <p><a class="button button-secondary" href="<?php echo esc_url($site_users_url); ?>"><?php echo esc_html__('Go to site user management', 'rrze-multisite-manager'); ?></a></p>
                    <?php if (!empty($site_details['users']) && is_array($site_details['users'])) { ?>
                        <table class="widefat striped rrze-msm-table">
                            <caption class="screen-reader-text"><?php echo esc_html__('Users', 'rrze-multisite-manager'); ?></caption>
                            <thead>
                                <tr>
                                    <th><?php echo esc_html__('Username', 'rrze-multisite-manager'); ?></th>
                                    <th><?php echo esc_html__('Name', 'rrze-multisite-manager'); ?></th>
                                    <th><?php echo esc_html__('Email address', 'rrze-multisite-manager'); ?></th>
                                    <th><?php echo esc_html__('Role', 'rrze-multisite-manager'); ?></th>
                                    <th><?php echo esc_html__('User profile', 'rrze-multisite-manager'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($site_details['users'] as $user) { ?>
                                    <tr<?php echo (string)($user['role_key'] ?? '') === 'administrator' ? ' class="rrze-msm-detail-row-admin"' : ''; ?>>
                                        <td><?php echo esc_html((string)$user['username']); ?></td>
                                        <td><?php echo esc_html((string)$user['name']); ?></td>
                                        <td><a href="mailto:<?php echo esc_attr((string)$user['email']); ?>"><?php echo esc_html((string)$user['email']); ?></a></td>
                                        <td><?php echo esc_html((string)$user['role_label']); ?></td>
                                        <td><a class="button button-secondary" href="<?php echo esc_url(add_query_arg(['user_id' => (int)$user['id']], $site_user_edit_base_url)); ?>"><?php echo esc_html__('User profile', 'rrze-multisite-manager'); ?></a></td>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                    <?php } else { ?>
                        <p><?php echo esc_html__('No users were found for this website.', 'rrze-multisite-manager'); ?></p>
                    <?php } ?>
                    <p><a class="button button-secondary" href="<?php echo esc_url($site_users_url); ?>"><?php echo esc_html__('Go to site user management', 'rrze-multisite-manager'); ?></a></p>
                </section>
                <?php } ?>

                <?php if ($site_detail_current_section === 'theme') { ?>
                <section id="rrze-msm-site-theme" class="rrze-msm-widget rrze-msm-widget-span-12">
                    <header class="rrze-msm-widget-header">
                        <h2><?php echo esc_html__('Used theme', 'rrze-multisite-manager'); ?></h2>
                    </header>
                    <?php if (!empty($site_theme_activated)) { ?>
                        <div class="notice notice-success inline"><p><?php echo esc_html__('The theme was activated for this website.', 'rrze-multisite-manager'); ?></p></div>
                    <?php } ?>
                    <div class="rrze-msm-site-theme-card">
                        <div class="rrze-msm-site-theme-screenshot">
                            <?php if (!empty($site_details['theme']['screenshot'])) { ?>
                                <img src="<?php echo esc_url((string)$site_details['theme']['screenshot']); ?>" alt="<?php echo esc_attr((string)($site_details['theme']['name'] ?? '')); ?>">
                            <?php } else { ?>
                                <span class="rrze-msm-site-branding-empty"><?php echo esc_html__('No screenshot available', 'rrze-multisite-manager'); ?></span>
                            <?php } ?>
                        </div>
                        <div class="rrze-msm-site-theme-details">
                            <h3><a href="<?php echo esc_url($this->getThemeDetailsUrl((string)($site_details['theme']['stylesheet'] ?? ''))); ?>"><?php echo esc_html((string)($site_details['theme']['name'] ?? '')); ?></a></h3>
                            <?php if (!empty($site_details['theme']['version'])) { ?>
                                <p><strong><?php echo esc_html__('Version:', 'rrze-multisite-manager'); ?></strong> <?php echo esc_html((string)$site_details['theme']['version']); ?></p>
                            <?php } ?>
                            <?php if (!empty($site_details['theme']['description'])) { ?>
                                <p><?php echo esc_html((string)$site_details['theme']['description']); ?></p>
                            <?php } ?>
                            <div class="rrze-msm-site-theme-links">
                                <a class="button button-secondary" href="<?php echo esc_url($this->getThemeOverviewUrl()); ?>"><?php echo esc_html__('Theme Overview', 'rrze-multisite-manager'); ?></a>
                                <a class="button button-secondary" href="<?php echo esc_url($site_themes_url); ?>"><?php echo esc_html__('Site themes', 'rrze-multisite-manager'); ?></a>
                                <a class="button button-secondary" href="<?php echo esc_url($site_customizer_url); ?>"><?php echo esc_html__('Customizer', 'rrze-multisite-manager'); ?></a>
                                <?php if (!empty($site_editor_url)) { ?>
                                    <a class="button button-secondary" href="<?php echo esc_url($site_editor_url); ?>"><?php echo esc_html__('Site editor', 'rrze-multisite-manager'); ?></a>
                                <?php } ?>
                                <a class="button button-secondary" href="<?php echo esc_url($site_menus_url); ?>"><?php echo esc_html__('Menus', 'rrze-multisite-manager'); ?></a>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="rrze-msm-widget rrze-msm-widget-span-12">
                    <header class="rrze-msm-widget-header">
                        <h2><?php echo esc_html__('Further allowed themes', 'rrze-multisite-manager'); ?></h2>
                        <p><?php echo esc_html__('Themes that are enabled for the network or for this website. Activation applies only to this website.', 'rrze-multisite-manager'); ?></p>
                    </header>
                    <?php $allowedSiteThemes = is_array($site_details['theme']['allowed_themes'] ?? null) ? $site_details['theme']['allowed_themes'] : []; ?>
                    <?php if (empty($allowedSiteThemes)) { ?>
                        <p><?php echo esc_html__('No further themes are allowed for this website.', 'rrze-multisite-manager'); ?></p>
                    <?php } else { ?>
                        <div class="rrze-msm-site-allowed-themes">
                            <?php foreach ($allowedSiteThemes as $allowedSiteTheme) { ?>
                                <?php $allowedThemeStylesheet = (string)($allowedSiteTheme['stylesheet'] ?? ''); ?>
                                <div class="rrze-msm-site-allowed-theme">
                                    <div class="rrze-msm-site-allowed-theme-screenshot">
                                        <?php if (!empty($allowedSiteTheme['screenshot'])) { ?>
                                            <img src="<?php echo esc_url((string)$allowedSiteTheme['screenshot']); ?>" alt="" loading="lazy">
                                        <?php } else { ?>
                                            <span class="rrze-msm-site-branding-empty"><?php echo esc_html__('No screenshot available', 'rrze-multisite-manager'); ?></span>
                                        <?php } ?>
                                    </div>
                                    <h3><a href="<?php echo esc_url($this->getThemeDetailsUrl($allowedThemeStylesheet)); ?>"><?php echo esc_html((string)($allowedSiteTheme['name'] ?? $allowedThemeStylesheet)); ?></a></h3>
                                    <p class="rrze-msm-site-allowed-theme-meta">
                                        <?php if (!empty($allowedSiteTheme['version'])) { ?>
                                            <?php echo esc_html__('Version:', 'rrze-multisite-manager'); ?> <?php echo esc_html((string)$allowedSiteTheme['version']); ?>
                                        <?php } ?>
                                        <?php if (!empty($allowedSiteTheme['parent_name'])) { ?>
                                            <br><?php echo esc_html(sprintf(
                                                /* translators: %s: parent theme name. */
                                                __('Child theme of %s', 'rrze-multisite-manager'),
                                                (string)$allowedSiteTheme['parent_name']
                                            )); ?>
                                        <?php } ?>
                                    </p>
                                    <div class="rrze-msm-site-theme-links">
                                        <?php if (!empty($can_activate_site_themes)) { ?>
                                            <a class="button button-primary" href="<?php echo esc_url($this->getSiteThemeActivateUrl((int)$site_id, $allowedThemeStylesheet)); ?>" aria-label="<?php echo esc_attr(sprintf(
                                                /* translators: %s: theme name. */
                                                __('Activate %s', 'rrze-multisite-manager'),
                                                (string)($allowedSiteTheme['name'] ?? $allowedThemeStylesheet)
                                            )); ?>"><?php echo esc_html__('Activate', 'rrze-multisite-manager'); ?></a>
                                        <?php } ?>
                                        <a class="button button-secondary" href="<?php echo esc_url($this->getSiteThemePreviewUrl((int)$site_id, $allowedThemeStylesheet, !empty($allowedSiteTheme['is_block_theme']))); ?>" aria-label="<?php echo esc_attr(sprintf(
                                            /* translators: %s: theme name. */
                                            __('Live preview of %s', 'rrze-multisite-manager'),
                                            (string)($allowedSiteTheme['name'] ?? $allowedThemeStylesheet)
                                        )); ?>"><?php echo esc_html__('Live Preview', 'rrze-multisite-manager'); ?></a>
                                    </div>
                                </div>
                            <?php } ?>
                        </div>
                    <?php } ?>
                </section>

                <section id="rrze-msm-site-unallowed-themes" class="rrze-msm-widget rrze-msm-widget-span-12">
                    <header class="rrze-msm-widget-header">
                        <h2><?php echo esc_html__('Themes available in the network but not enabled', 'rrze-multisite-manager'); ?></h2>
                        <p><?php echo esc_html__('Installed themes that are neither enabled network-wide nor for this website. Enabling applies only to this website and does not activate the theme.', 'rrze-multisite-manager'); ?></p>
                    </header>
                    <?php if (!empty($site_theme_enabled)) { ?>
                        <div class="notice notice-success inline"><p><?php echo esc_html__('The theme was enabled for this website. It is now listed under "Further allowed themes".', 'rrze-multisite-manager'); ?></p></div>
                    <?php } ?>
                    <?php $unallowedSiteThemes = is_array($site_details['theme']['unallowed_themes'] ?? null) ? $site_details['theme']['unallowed_themes'] : []; ?>
                    <?php if (empty($unallowedSiteThemes)) { ?>
                        <p><?php echo esc_html__('All installed themes are already enabled for this website.', 'rrze-multisite-manager'); ?></p>
                    <?php } else { ?>
                        <div class="rrze-msm-site-allowed-themes">
                            <?php foreach ($unallowedSiteThemes as $unallowedSiteTheme) { ?>
                                <?php $unallowedThemeStylesheet = (string)($unallowedSiteTheme['stylesheet'] ?? ''); ?>
                                <?php $unallowedThemeName = (string)($unallowedSiteTheme['name'] ?? $unallowedThemeStylesheet); ?>
                                <div class="rrze-msm-site-allowed-theme">
                                    <div class="rrze-msm-site-allowed-theme-screenshot">
                                        <?php if (!empty($unallowedSiteTheme['screenshot'])) { ?>
                                            <img src="<?php echo esc_url((string)$unallowedSiteTheme['screenshot']); ?>" alt="" loading="lazy">
                                        <?php } else { ?>
                                            <span class="rrze-msm-site-branding-empty"><?php echo esc_html__('No screenshot available', 'rrze-multisite-manager'); ?></span>
                                        <?php } ?>
                                    </div>
                                    <h3><a href="<?php echo esc_url($this->getThemeDetailsUrl($unallowedThemeStylesheet)); ?>"><?php echo esc_html($unallowedThemeName); ?></a></h3>
                                    <p class="rrze-msm-site-allowed-theme-meta">
                                        <?php if (!empty($unallowedSiteTheme['version'])) { ?>
                                            <?php echo esc_html__('Version:', 'rrze-multisite-manager'); ?> <?php echo esc_html((string)$unallowedSiteTheme['version']); ?>
                                        <?php } ?>
                                        <?php if (!empty($unallowedSiteTheme['parent_name'])) { ?>
                                            <br><?php echo esc_html(sprintf(
                                                /* translators: %s: parent theme name. */
                                                __('Child theme of %s', 'rrze-multisite-manager'),
                                                (string)$unallowedSiteTheme['parent_name']
                                            )); ?>
                                        <?php } ?>
                                    </p>
                                    <?php if (!empty($can_activate_site_themes)) { ?>
                                        <div class="rrze-msm-site-theme-links">
                                            <a class="button button-secondary" href="<?php echo esc_url($this->getSiteThemeEnableUrl((int)$site_id, $unallowedThemeStylesheet)); ?>" aria-label="<?php echo esc_attr(sprintf(
                                                /* translators: %s: theme name. */
                                                __('Enable %s for this website', 'rrze-multisite-manager'),
                                                $unallowedThemeName
                                            )); ?>"><?php echo esc_html__('Enable for this website', 'rrze-multisite-manager'); ?></a>
                                        </div>
                                    <?php } ?>
                                </div>
                            <?php } ?>
                        </div>
                    <?php } ?>
                </section>
                <?php } ?>

                <?php if ($site_detail_current_section === 'plugins') { ?>
                <section id="rrze-msm-site-plugins" class="rrze-msm-widget rrze-msm-widget-span-12">
                    <header class="rrze-msm-widget-header">
                        <h2><?php echo esc_html__('Active plugins', 'rrze-multisite-manager'); ?></h2>
                        <p><?php echo esc_html__('Network-active plugins appear first, followed by locally active plugins.', 'rrze-multisite-manager'); ?></p>
                    </header>
                    <?php if (!empty($site_plugin_deactivated)) { ?>
                        <div class="notice notice-success inline"><p><?php echo esc_html__('The plugin was deactivated for this website.', 'rrze-multisite-manager'); ?></p></div>
                    <?php } ?>
                    <p><a class="button button-secondary" href="<?php echo esc_url($site_plugins_url); ?>"><?php echo esc_html__('Go to site plugin management', 'rrze-multisite-manager'); ?></a></p>
                    <?php if (!empty($site_details['plugins']) && is_array($site_details['plugins'])) { ?>
                        <?php
                            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- PluginUsageWidget::renderTable() escapes all values.
                            echo $site_plugin_widget->renderTable((array)$site_details['plugins'], ['table_id' => 'site-details-plugins', 'default_per_page' => 20, 'sort_key' => 'name', 'sort_direction' => 'asc', 'only_provided_plugins' => true, 'show_bulk_actions' => false, 'show_network_actions' => false, 'show_status_columns' => false, 'show_site_deactivate_action' => true, 'show_active_sites' => true, 'show_active_site_list' => false]); ?>
                    <?php } else { ?>
                        <p><?php echo esc_html__('No active plugins were detected for this website.', 'rrze-multisite-manager'); ?></p>
                    <?php } ?>
                    <p><a class="button button-secondary" href="<?php echo esc_url($site_plugins_url); ?>"><?php echo esc_html__('Go to site plugin management', 'rrze-multisite-manager'); ?></a></p>
                </section>
                <?php } ?>

                <?php if ($site_detail_current_section === 'image-sizes') { ?>
                    <?php $image_sizes = is_array($site_details['image_sizes'] ?? null) ? $site_details['image_sizes'] : []; ?>
                <section class="rrze-msm-widget rrze-msm-widget-span-12">
                    <header class="rrze-msm-widget-header">
                        <h2><?php echo esc_html__('Registered image sizes', 'rrze-multisite-manager'); ?></h2>
                        <?php if (!empty($image_sizes['known']) && !empty($image_sizes['is_live'])) { ?>
                            <p><?php echo esc_html__('The image sizes currently registered by WordPress, the theme and the plugins of this website.', 'rrze-multisite-manager'); ?></p>
                        <?php } elseif (!empty($image_sizes['known'])) { ?>
                            <p>
                                <?php
                                echo esc_html(sprintf(
                                    /* translators: 1: date and time the list was recorded, 2: theme directory name. */
                                    __('The image sizes registered by WordPress, the theme and the plugins of this website, as recorded the last time its admin area was opened (%1$s, theme %2$s).', 'rrze-multisite-manager'),
                                    (int)$image_sizes['captured_at'] > 0 ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int)$image_sizes['captured_at']) : __('unknown', 'rrze-multisite-manager'),
                                    (string)$image_sizes['theme']
                                ));
                                ?>
                            </p>
                        <?php } ?>
                    </header>
                    <?php if (!empty($image_sizes['rows']) && is_array($image_sizes['rows'])) { ?>
                        <table class="widefat striped rrze-msm-table">
                            <caption class="screen-reader-text"><?php echo esc_html__('Registered image sizes', 'rrze-multisite-manager'); ?></caption>
                            <thead>
                                <tr>
                                    <th><?php echo esc_html__('Name', 'rrze-multisite-manager'); ?></th>
                                    <th><?php echo esc_html__('Slug', 'rrze-multisite-manager'); ?></th>
                                    <th class="rrze-msm-col-numeric"><?php echo esc_html__('Width', 'rrze-multisite-manager'); ?></th>
                                    <th class="rrze-msm-col-numeric"><?php echo esc_html__('Height', 'rrze-multisite-manager'); ?></th>
                                    <th><?php echo esc_html__('Crop', 'rrze-multisite-manager'); ?></th>
                                    <th><?php echo esc_html__('Source', 'rrze-multisite-manager'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($image_sizes['rows'] as $image_size) { ?>
                                    <tr>
                                        <td><strong><?php echo esc_html((string)($image_size['label'] ?? '')); ?></strong></td>
                                        <td><code><?php echo esc_html((string)($image_size['slug'] ?? '')); ?></code></td>
                                        <td class="rrze-msm-col-numeric"><?php echo !empty($image_size['has_dimensions']) ? esc_html(number_format_i18n((int)($image_size['width'] ?? 0))) : '–'; ?></td>
                                        <td class="rrze-msm-col-numeric"><?php echo !empty($image_size['has_dimensions']) ? esc_html(number_format_i18n((int)($image_size['height'] ?? 0))) : '–'; ?></td>
                                        <td><?php echo (string)($image_size['crop'] ?? '') !== '' ? esc_html((string)$image_size['crop']) : '–'; ?></td>
                                        <td><?php echo esc_html((string)($image_size['provider_type'] ?? '')); ?></td>
                                    </tr>
                                <?php } ?>
                            </tbody>
                        </table>
                        <?php if (!empty($image_sizes['known']) && empty($image_sizes['is_live']) && empty($image_sizes['rows'][0]['has_dimensions'])) { ?>
                            <p class="description"><?php echo esc_html__('Width, height and crop are recorded the next time the admin area of this website is opened.', 'rrze-multisite-manager'); ?></p>
                        <?php } ?>
                    <?php } else { ?>
                        <?php echo \RRZE\MultisiteManager\Support\WidgetMarkup::notice(__('The image sizes of this website are not known yet. They are recorded the next time the admin area of this website is opened, and again after a theme switch. This page runs in the network admin, where the theme and plugins of the main site are loaded, so it cannot read them itself.', 'rrze-multisite-manager'), 'info'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WidgetMarkup::notice() escapes all values. ?>
                    <?php } ?>
                </section>
                <?php } ?>

                <?php if ($site_detail_current_section === 'content') { ?>
                <section id="rrze-msm-site-content" class="rrze-msm-widget rrze-msm-widget-span-12">
                    <header class="rrze-msm-widget-header">
                        <h2><?php echo esc_html__('Content types', 'rrze-multisite-manager'); ?></h2>
                    </header>
                    <?php if (!empty($site_content_notice_messages)) { ?>
                        <div class="notice notice-success inline">
                            <?php foreach ($site_content_notice_messages as $site_content_notice_message) { ?>
                                <p><?php echo esc_html((string)$site_content_notice_message); ?></p>
                            <?php } ?>
                        </div>
                    <?php } ?>
                    <?php
                    $customPostTypes = is_array($site_details['custom_post_types'] ?? null) ? $site_details['custom_post_types'] : [];
                    $customPages = is_array($site_custom_pages ?? null) ? $site_custom_pages : [];
                    $blockTemplateTypes = is_array($site_details['block_template_types'] ?? null) ? $site_details['block_template_types'] : [];
                    ?>
                    <nav class="rrze-msm-subtabs rrze-msm-underline-tabs" aria-label="<?php echo esc_attr__('Content types', 'rrze-multisite-manager'); ?>">
                        <a class="rrze-msm-subtab<?php echo $site_content_current_tab === 'overview' ? ' is-active' : ''; ?>"<?php echo $site_content_current_tab === 'overview' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg(['site_id' => (int)$site_id, 'section' => 'content', 'content_tab' => 'overview'], $site_details_base_url) . '#rrze-msm-site-content'); ?>"><?php echo esc_html__('Overview', 'rrze-multisite-manager'); ?></a>
                        <a class="rrze-msm-subtab<?php echo $site_content_current_tab === 'custom-post-types' ? ' is-active' : ''; ?>"<?php echo $site_content_current_tab === 'custom-post-types' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg(['site_id' => (int)$site_id, 'section' => 'content', 'content_tab' => 'custom-post-types'], $site_details_base_url) . '#rrze-msm-site-content'); ?>"><?php echo esc_html__('Custom post types', 'rrze-multisite-manager'); ?></a>
                        <?php if (!empty($customPages)) { ?>
                            <a class="rrze-msm-subtab<?php echo $site_content_current_tab === 'custom-pages' ? ' is-active' : ''; ?>"<?php echo $site_content_current_tab === 'custom-pages' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg(['site_id' => (int)$site_id, 'section' => 'content', 'content_tab' => 'custom-pages'], $site_details_base_url) . '#rrze-msm-site-content'); ?>"><?php echo esc_html__('Custom pages', 'rrze-multisite-manager'); ?></a>
                        <?php } ?>
                        <?php if (!empty($blockTemplateTypes)) { ?>
                            <a class="rrze-msm-subtab<?php echo $site_content_current_tab === 'block-templates' ? ' is-active' : ''; ?>"<?php echo $site_content_current_tab === 'block-templates' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg(['site_id' => (int)$site_id, 'section' => 'content', 'content_tab' => 'block-templates'], $site_details_base_url) . '#rrze-msm-site-content'); ?>"><?php echo esc_html__('Block patterns', 'rrze-multisite-manager'); ?></a>
                        <?php } ?>
                    </nav>

                    <?php if ($site_content_current_tab === 'overview') { ?>
                        <?php if (!empty($site_details['content_types']) && is_array($site_details['content_types'])) { ?>
                            <table class="widefat striped rrze-msm-table">
                                <caption class="screen-reader-text"><?php echo esc_html__('Content types', 'rrze-multisite-manager'); ?></caption>
                                <thead>
                                    <tr>
                                        <th><?php echo esc_html__('Post type', 'rrze-multisite-manager'); ?></th>
                                        <th><?php echo esc_html__('Slug', 'rrze-multisite-manager'); ?></th>
                                        <th class="rrze-msm-col-numeric"><?php echo esc_html__('Count', 'rrze-multisite-manager'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($site_details['content_types'] as $content_type) { ?>
                                        <tr<?php echo !empty($content_type['level']) ? ' class="rrze-msm-detail-row-child-type"' : ''; ?>>
                                            <td>
                                                <?php if (!empty($content_type['level'])) { ?>
                                                    <span class="rrze-msm-detail-child-prefix" aria-hidden="true">↳</span>
                                                <?php } ?>
                                                <?php echo esc_html((string)$content_type['label']); ?>
                                            </td>
                                            <td><code><?php echo esc_html((string)$content_type['slug']); ?></code></td>
                                            <td><?php echo esc_html(number_format_i18n((int)$content_type['count'])); ?></td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        <?php } else { ?>
                            <p><?php echo esc_html__('No content was detected for this website.', 'rrze-multisite-manager'); ?></p>
                        <?php } ?>
                    <?php } elseif ($site_content_current_tab === 'custom-post-types') { ?>
                        <?php if (!empty($customPostTypes)) { ?>
                            <table class="widefat striped rrze-msm-table">
                                <caption class="screen-reader-text"><?php echo esc_html__('Custom post types', 'rrze-multisite-manager'); ?></caption>
                                <thead>
                                    <tr>
                                        <th><?php echo esc_html__('Label', 'rrze-multisite-manager'); ?></th>
                                        <th><?php echo esc_html__('Slug', 'rrze-multisite-manager'); ?></th>
                                        <th><?php echo esc_html__('Group', 'rrze-multisite-manager'); ?></th>
                                        <th><?php echo esc_html__('Registered in request', 'rrze-multisite-manager'); ?></th>
                                        <th><?php echo esc_html__('Count', 'rrze-multisite-manager'); ?></th>
                                        <?php if (!empty($can_manage_network_actions)) { ?>
                                            <th class="rrze-msm-col-actions rrze-msm-col-actions-text"><?php echo esc_html__('Action', 'rrze-multisite-manager'); ?></th>
                                        <?php } ?>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($customPostTypes as $custom_post_type) { ?>
                                        <tr>
                                            <td><?php echo esc_html((string)$custom_post_type['label']); ?></td>
                                            <td><code><?php echo esc_html((string)$custom_post_type['slug']); ?></code></td>
                                            <td><?php echo esc_html((string)$custom_post_type['group']); ?></td>
                                            <td><?php echo esc_html(!empty($custom_post_type['registered']) ? __('Yes', 'rrze-multisite-manager') : __('No', 'rrze-multisite-manager')); ?></td>
                                            <td class="rrze-msm-col-numeric"><?php echo esc_html(number_format_i18n((int)$custom_post_type['count'])); ?></td>
                                            <?php if (!empty($can_manage_network_actions)) { ?>
                                                <td class="rrze-msm-col-actions rrze-msm-col-actions-text">
                                                    <button
                                                        type="button"
                                                        class="button button-secondary rrze-msm-button-danger rrze-msm-open-delete-cpt-modal"
                                                        data-post-type="<?php echo esc_attr((string)$custom_post_type['slug']); ?>"
                                                        data-post-type-label="<?php echo esc_attr((string)$custom_post_type['label']); ?>">
                                                        <?php echo esc_html__('Delete', 'rrze-multisite-manager'); ?>
                                                    </button>
                                                </td>
                                            <?php } ?>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                            <?php if (!empty($can_manage_network_actions)) { ?>
                                <div class="rrze-msm-modal" id="rrze-msm-delete-cpt-modal" hidden>
                                    <div class="rrze-msm-modal-backdrop rrze-msm-close-modal"></div>
                                    <div class="rrze-msm-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="rrze-msm-delete-cpt-title">
                                        <h3 id="rrze-msm-delete-cpt-title"><?php echo esc_html__('Delete custom post type', 'rrze-multisite-manager'); ?></h3>
                                        <p class="rrze-msm-modal-text">
                                            <?php echo esc_html__('This permanently deletes all entries of this custom post type. The registration of the type in plugin or theme code remains unaffected.', 'rrze-multisite-manager'); ?>
                                        </p>
                                        <p class="rrze-msm-modal-target">
                                            <strong><?php echo esc_html__('Selected type:', 'rrze-multisite-manager'); ?></strong>
                                            <span id="rrze-msm-delete-cpt-target"></span>
                                        </p>
                                        <form method="post" action="<?php echo esc_url($site_post_type_delete_action); ?>">
                                            <?php wp_nonce_field('rrze_multisite_manager_delete_post_type_entries_' . (int)$site_id); ?>
                                            <input type="hidden" name="site_id" value="<?php echo esc_attr((string)$site_id); ?>">
                                            <input type="hidden" name="section" value="content">
                                            <input type="hidden" name="content_tab" value="custom-post-types">
                                            <input type="hidden" name="post_type" id="rrze-msm-delete-cpt-input" value="">
                                            <input type="hidden" name="confirm_delete" value="1">
                                            <label class="rrze-msm-modal-checkbox">
                                                <input type="checkbox" id="rrze-msm-delete-cpt-confirm">
                                                <span><?php echo esc_html__('Yes, I am sure and want to permanently delete all entries of this custom post type.', 'rrze-multisite-manager'); ?></span>
                                            </label>
                                            <div class="rrze-msm-modal-actions">
                                                <button type="button" class="button button-secondary rrze-msm-close-modal"><?php echo esc_html__('Cancel', 'rrze-multisite-manager'); ?></button>
                                                <button type="submit" class="button button-secondary rrze-msm-button-danger" id="rrze-msm-delete-cpt-submit" disabled><?php echo esc_html__('Permanently delete custom post type and all entries', 'rrze-multisite-manager'); ?></button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            <?php } ?>
                        <?php } else { ?>
                            <p><?php echo esc_html__('No custom post types were detected for this website.', 'rrze-multisite-manager'); ?></p>
                        <?php } ?>
                    <?php } elseif ($site_content_current_tab === 'custom-pages') { ?>
                        <?php if (!empty($customPages)) { ?>
                            <table class="widefat striped rrze-msm-table">
                                <caption class="screen-reader-text"><?php echo esc_html__('Custom pages', 'rrze-multisite-manager'); ?></caption>
                                <thead>
                                    <tr>
                                        <th><?php echo esc_html__('Label', 'rrze-multisite-manager'); ?></th>
                                        <th><?php echo esc_html__('Slug', 'rrze-multisite-manager'); ?></th>
                                        <th><?php echo esc_html__('Registered in request', 'rrze-multisite-manager'); ?></th>
                                        <th class="rrze-msm-col-numeric"><?php echo esc_html__('Count', 'rrze-multisite-manager'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($customPages as $custom_page) { ?>
                                        <tr>
                                            <td><?php echo esc_html((string)$custom_page['label']); ?></td>
                                            <td><code><?php echo esc_html((string)$custom_page['slug']); ?></code></td>
                                            <td><?php echo esc_html(!empty($custom_page['registered']) ? __('Yes', 'rrze-multisite-manager') : __('No', 'rrze-multisite-manager')); ?></td>
                                            <td class="rrze-msm-col-numeric"><?php echo esc_html(number_format_i18n((int)$custom_page['count'])); ?></td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        <?php } ?>
                    <?php } elseif ($site_content_current_tab === 'block-templates') { ?>
                        <?php if (!empty($blockTemplateTypes)) { ?>
                            <table class="widefat striped rrze-msm-table">
                                <caption class="screen-reader-text"><?php echo esc_html__('Block patterns', 'rrze-multisite-manager'); ?></caption>
                                <thead>
                                    <tr>
                                        <th><?php echo esc_html__('Label', 'rrze-multisite-manager'); ?></th>
                                        <th><?php echo esc_html__('Slug', 'rrze-multisite-manager'); ?></th>
                                        <th class="rrze-msm-col-numeric"><?php echo esc_html__('Count', 'rrze-multisite-manager'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($blockTemplateTypes as $block_template_type) { ?>
                                        <tr>
                                            <td><?php echo esc_html((string)$block_template_type['label']); ?></td>
                                            <td><code><?php echo esc_html((string)$block_template_type['slug']); ?></code></td>
                                            <td class="rrze-msm-col-numeric"><?php echo esc_html(number_format_i18n((int)$block_template_type['count'])); ?></td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        <?php } ?>
                    <?php } ?>
                </section>
                <?php } ?>

                <?php if ($site_detail_current_section === 'options') { ?>
                <section id="rrze-msm-site-options" class="rrze-msm-widget rrze-msm-widget-span-12">
                    <header class="rrze-msm-widget-header">
                        <h2><?php echo esc_html__('Website options', 'rrze-multisite-manager'); ?></h2>
                        <p><?php echo esc_html__('The groups are based on the prefix of the option name. This is intentional because WordPress does not provide a clean plugin assignment for options.', 'rrze-multisite-manager'); ?></p>
                    </header>
                    <?php if (!empty($site_options_notice_messages)) { ?>
                        <div class="notice notice-success inline">
                            <?php foreach ($site_options_notice_messages as $site_options_notice_message) { ?>
                                <p><?php echo esc_html((string)$site_options_notice_message); ?></p>
                            <?php } ?>
                        </div>
                    <?php } ?>
                    <?php if (!empty($site_options_error_messages)) { ?>
                        <div class="notice notice-error inline">
                            <?php foreach ($site_options_error_messages as $site_options_error_message) { ?>
                                <p><?php echo esc_html((string)$site_options_error_message); ?></p>
                            <?php } ?>
                        </div>
                    <?php } ?>
                    <?php if (!empty($site_options_groups) && is_array($site_options_groups)) { ?>
                        <nav class="rrze-msm-option-tabs" aria-label="<?php echo esc_attr__('Option groups', 'rrze-multisite-manager'); ?>">
                            <?php foreach ($site_options_groups as $site_options_group) { ?>
                                <a class="rrze-msm-option-tab<?php echo (string)($site_options_group['slug'] ?? '') === (string)$site_options_current_tab ? ' is-active' : ''; ?><?php echo (string)($site_options_group['slug'] ?? '') === 'wordpress-core' ? ' rrze-msm-option-tab-core' : ''; ?><?php echo (string)($site_options_group['slug'] ?? '') === 'fau' ? ' rrze-msm-option-tab-fau' : ''; ?><?php echo (string)($site_options_group['slug'] ?? '') === 'rrze' ? ' rrze-msm-option-tab-rrze' : ''; ?>" href="<?php echo esc_url(add_query_arg(['site_id' => (int)$site_id, 'section' => 'options', 'options_tab' => (string)$site_options_group['slug']], $site_details_base_url) . '#rrze-msm-site-options'); ?>">
                                    <?php echo esc_html((string)$site_options_group['label']); ?>
                                    <span>(<?php echo esc_html(number_format_i18n((int)($site_options_group['count'] ?? 0))); ?>)</span>
                                </a>
                            <?php } ?>
                        </nav>
                        <?php if ($site_options_current_tab !== '') { ?>
                            <?php foreach ($site_options_groups as $site_options_group) { ?>
                                <?php if ((string)($site_options_group['slug'] ?? '') !== (string)$site_options_current_tab) { ?>
                                    <?php continue; ?>
                                <?php } ?>
                                <?php if (!empty($can_manage_network_actions) && (string)($site_options_group['slug'] ?? '') !== 'all' && (string)($site_options_group['slug'] ?? '') !== 'wordpress-core') { ?>
                                    <form method="post" action="<?php echo esc_url($site_option_group_delete_action); ?>" class="rrze-msm-option-delete-form">
                                        <?php wp_nonce_field('rrze_multisite_manager_delete_site_option_group_' . (int)$site_id . '_' . (string)$site_options_group['slug']); ?>
                                        <input type="hidden" name="site_id" value="<?php echo esc_attr((string)$site_id); ?>">
                                        <input type="hidden" name="section" value="options">
                                        <input type="hidden" name="group_key" value="<?php echo esc_attr((string)$site_options_group['slug']); ?>">
                                        <button type="submit" class="button button-secondary rrze-msm-button-danger"><?php echo esc_html__('Delete entire group', 'rrze-multisite-manager'); ?></button>
                                    </form>
                                <?php } ?>
                                <?php if (!empty($site_options_group['is_truncated'])) { ?>
                                    <p class="description"><?php echo esc_html(sprintf(
                                        /* translators: %d: maximum number of options shown. */
                                        __('For performance reasons, a maximum of %d options is shown here.', 'rrze-multisite-manager'),
                                        (int)($site_options_group['limit'] ?? $site_detail_section_limit ?? 250)
                                    )); ?></p>
                                <?php } ?>
                                <table class="widefat striped rrze-msm-table">
                                    <caption class="screen-reader-text"><?php echo esc_html((string)$site_options_group['label']); ?></caption>
                                    <thead>
                                        <tr>
                                            <th><?php echo esc_html__('Name', 'rrze-multisite-manager'); ?></th>
                                            <th><?php echo esc_html__('Value', 'rrze-multisite-manager'); ?></th>
                                            <th><?php echo esc_html__('Autoload', 'rrze-multisite-manager'); ?></th>
                                            <?php if (!empty($can_manage_network_actions) && (string)($site_options_group['slug'] ?? '') !== 'wordpress-core') { ?>
                                                <th class="rrze-msm-col-actions rrze-msm-col-actions-text"><?php echo esc_html__('Action', 'rrze-multisite-manager'); ?></th>
                                            <?php } ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ((array)($site_options_group['options'] ?? []) as $site_option) { ?>
                                            <tr<?php echo !empty($site_option['is_superadmin_only']) ? ' class="rrze-msm-detail-row-superadmin-option"' : ''; ?>>
                                                <td>
                                                    <code><?php echo esc_html((string)$site_option['name']); ?></code>
                                                    <?php if (!empty($site_option['is_superadmin_only'])) { ?>
                                                        <span class="rrze-msm-badge rrze-msm-badge-info"><?php echo esc_html__('Super admin only', 'rrze-multisite-manager'); ?></span>
                                                    <?php } ?>
                                                </td>
                                                <td>
                                                    <details class="rrze-msm-option-value">
                                                        <summary><?php echo esc_html__('Show value', 'rrze-multisite-manager'); ?></summary>
                                                        <?php if (!empty($site_option['is_value_too_large'])) { ?>
                                                            <p class="description"><?php echo esc_html(sprintf(
                                                                /* translators: %s: option value size. */
                                                                __('This option value is %s and is not loaded or displayed here.', 'rrze-multisite-manager'),
                                                                size_format((int)($site_option['value_bytes'] ?? 0), 2)
                                                            )); ?></p>
                                                            <?php if (!empty($can_manage_network_actions) && empty($site_option['is_core'])) { ?>
                                                                <form method="post" action="<?php echo esc_url($site_option_download_action); ?>">
                                                                    <?php wp_nonce_field('rrze_multisite_manager_download_site_option_' . (int)$site_id . '_' . (string)$site_option['name']); ?>
                                                                    <input type="hidden" name="site_id" value="<?php echo esc_attr((string)$site_id); ?>">
                                                                    <input type="hidden" name="option_name" value="<?php echo esc_attr((string)$site_option['name']); ?>">
                                                                    <button type="submit" class="button button-secondary"><?php echo esc_html__('Download content', 'rrze-multisite-manager'); ?></button>
                                                                </form>
                                                            <?php } ?>
                                                        <?php } elseif (!empty($can_manage_network_actions) && empty($site_option['is_core']) && !empty($site_option['is_editable'])) { ?>
                                                            <form method="post" action="<?php echo esc_url($site_option_update_action); ?>" class="rrze-msm-option-edit-form" data-initial-value="<?php echo esc_attr((string)($site_option['editable_value'] ?? '')); ?>">
                                                                <?php wp_nonce_field('rrze_multisite_manager_update_site_option_' . (int)$site_id . '_' . (string)$site_option['name']); ?>
                                                                <input type="hidden" name="site_id" value="<?php echo esc_attr((string)$site_id); ?>">
                                                                <input type="hidden" name="section" value="options">
                                                                <input type="hidden" name="options_tab" value="<?php echo esc_attr((string)$site_options_current_tab); ?>">
                                                                <input type="hidden" name="option_name" value="<?php echo esc_attr((string)$site_option['name']); ?>">
                                                                <label for="<?php echo esc_attr('rrze-msm-option-edit-' . md5((string)$site_option['name'])); ?>">
                                                                    <?php echo esc_html__('Raw option value', 'rrze-multisite-manager'); ?>
                                                                </label>
                                                                <input id="<?php echo esc_attr('rrze-msm-option-edit-' . md5((string)$site_option['name'])); ?>" type="text" name="option_raw_value" value="<?php echo esc_attr((string)($site_option['editable_value'] ?? '')); ?>">
                                                                <p class="description"><?php echo esc_html__('The raw value of the option is edited here directly from the database.', 'rrze-multisite-manager'); ?></p>
                                                                <button type="submit" class="button button-secondary rrze-msm-option-save-button" hidden><?php echo esc_html__('Save change', 'rrze-multisite-manager'); ?></button>
                                                            </form>
                                                        <?php } else { ?>
                                                            <pre><?php echo esc_html((string)$site_option['value']); ?></pre>
                                                            <?php if (empty($site_option['is_core'])) { ?>
                                                                <p class="description"><?php echo esc_html__('This value cannot be edited directly.', 'rrze-multisite-manager'); ?></p>
                                                            <?php } ?>
                                                        <?php } ?>
                                                    </details>
                                                </td>
                                                <td><?php echo esc_html((string)$site_option['autoload']); ?></td>
                                                <?php if (!empty($can_manage_network_actions) && (string)($site_options_group['slug'] ?? '') !== 'wordpress-core') { ?>
                                                    <td class="rrze-msm-col-actions rrze-msm-col-actions-text">
                                                        <?php if (empty($site_option['is_core'])) { ?>
                                                            <form method="post" action="<?php echo esc_url($site_option_delete_action); ?>" class="rrze-msm-option-delete-form">
                                                                <?php wp_nonce_field('rrze_multisite_manager_delete_site_option_' . (int)$site_id . '_' . (string)$site_option['name']); ?>
                                                                <input type="hidden" name="site_id" value="<?php echo esc_attr((string)$site_id); ?>">
                                                                <input type="hidden" name="section" value="options">
                                                                <input type="hidden" name="options_tab" value="<?php echo esc_attr((string)$site_options_current_tab); ?>">
                                                                <input type="hidden" name="option_name" value="<?php echo esc_attr((string)$site_option['name']); ?>">
                                                                <button type="submit" class="button button-secondary rrze-msm-button-danger"><?php echo esc_html__('Delete', 'rrze-multisite-manager'); ?></button>
                                                            </form>
                                                        <?php } ?>
                                                    </td>
                                                <?php } ?>
                                            </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            <?php } ?>
                        <?php } else { ?>
                            <p><?php echo esc_html__('Select a group above to display its related options.', 'rrze-multisite-manager'); ?></p>
                        <?php } ?>
                    <?php } else { ?>
                        <p><?php echo esc_html__('No options were detected for this website.', 'rrze-multisite-manager'); ?></p>
                    <?php } ?>
                </section>
                <?php } ?>

                <?php if ($site_detail_current_section === 'process') { ?>
                <section id="rrze-msm-site-process" class="rrze-msm-widget rrze-msm-widget-span-12">
                    <header class="rrze-msm-widget-header">
                        <h2><?php echo esc_html__('Process data', 'rrze-multisite-manager'); ?></h2>
                    </header>
                    <nav class="rrze-msm-subtabs rrze-msm-underline-tabs" aria-label="<?php echo esc_attr__('Process data', 'rrze-multisite-manager'); ?>">
                        <a class="rrze-msm-subtab<?php echo $site_process_current_tab === 'stats' ? ' is-active' : ''; ?>"<?php echo $site_process_current_tab === 'stats' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg(['site_id' => (int)$site_id, 'section' => 'process', 'process_tab' => 'stats'], $site_details_base_url) . '#rrze-msm-site-process'); ?>"><?php echo esc_html__('Stats', 'rrze-multisite-manager'); ?></a>
                        <a class="rrze-msm-subtab<?php echo $site_process_current_tab === 'transients' ? ' is-active' : ''; ?>"<?php echo $site_process_current_tab === 'transients' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg(['site_id' => (int)$site_id, 'section' => 'process', 'process_tab' => 'transients'], $site_details_base_url) . '#rrze-msm-site-process'); ?>"><?php echo esc_html__('Transients', 'rrze-multisite-manager'); ?></a>
                        <a class="rrze-msm-subtab<?php echo $site_process_current_tab === 'scheduler' ? ' is-active' : ''; ?>"<?php echo $site_process_current_tab === 'scheduler' ? ' aria-current="page"' : ''; ?> href="<?php echo esc_url(add_query_arg(['site_id' => (int)$site_id, 'section' => 'process', 'process_tab' => 'scheduler'], $site_details_base_url) . '#rrze-msm-site-process'); ?>"><?php echo esc_html__('Scheduler', 'rrze-multisite-manager'); ?></a>
                    </nav>
                    <?php if ($site_process_current_tab === 'stats') { ?>
                        <ul class="rrze-msm-inline-stats">
                            <li><strong><?php echo esc_html(number_format_i18n((int)($site_details['process_stats']['transients'] ?? count((array)($site_details['transients'] ?? []))))); ?></strong> <?php echo esc_html__('Transients', 'rrze-multisite-manager'); ?></li>
                            <li><strong><?php echo esc_html(number_format_i18n((int)($site_details['process_stats']['cron_events'] ?? count((array)($site_details['cron_events'] ?? []))))); ?></strong> <?php echo esc_html__('Scheduler entries', 'rrze-multisite-manager'); ?></li>
                        </ul>
                    <?php } elseif ($site_process_current_tab === 'transients') { ?>
                        <?php if (!empty($site_details['transients_truncated'])) { ?>
                            <p class="description"><?php echo esc_html(sprintf(
                                /* translators: %d: maximum number of transients shown. */
                                __('For performance reasons, a maximum of %d transients is shown here.', 'rrze-multisite-manager'),
                                (int)($site_detail_section_limit ?? 250)
                            )); ?></p>
                        <?php } ?>
                        <?php if (!empty($site_details['transients']) && is_array($site_details['transients'])) { ?>
                            <table class="widefat striped rrze-msm-table">
                                <caption class="screen-reader-text"><?php echo esc_html__('Transients', 'rrze-multisite-manager'); ?></caption>
                                <thead>
                                    <tr>
                                        <th><?php echo esc_html__('Name', 'rrze-multisite-manager'); ?></th>
                                        <th><?php echo esc_html__('Expiration time', 'rrze-multisite-manager'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($site_details['transients'] as $transient) { ?>
                                        <tr>
                                            <td><code><?php echo esc_html((string)$transient['name']); ?></code></td>
                                            <td><?php echo esc_html((string)$transient['expires_at']); ?></td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        <?php } else { ?>
                            <p><?php echo esc_html__('No transients were found for this website.', 'rrze-multisite-manager'); ?></p>
                        <?php } ?>
                    <?php } elseif ($site_process_current_tab === 'scheduler') { ?>
                        <?php if (!empty($site_details['cron_events_truncated'])) { ?>
                            <p class="description"><?php echo esc_html(sprintf(
                                /* translators: %d: maximum number of scheduler entries shown. */
                                __('For performance reasons, a maximum of %d scheduler entries are shown here.', 'rrze-multisite-manager'),
                                (int)($site_detail_section_limit ?? 250)
                            )); ?></p>
                        <?php } ?>
                        <?php if (!empty($site_details['cron_events']) && is_array($site_details['cron_events'])) { ?>
                            <table class="widefat striped rrze-msm-table">
                                <caption class="screen-reader-text"><?php echo esc_html__('Scheduler', 'rrze-multisite-manager'); ?></caption>
                                <thead>
                                    <tr>
                                        <th><?php echo esc_html__('Hook', 'rrze-multisite-manager'); ?></th>
                                        <th><?php echo esc_html__('Schedule', 'rrze-multisite-manager'); ?></th>
                                        <th><?php echo esc_html__('Next execution', 'rrze-multisite-manager'); ?></th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($site_details['cron_events'] as $cron_event) { ?>
                                        <tr>
                                            <td><code><?php echo esc_html((string)$cron_event['hook']); ?></code></td>
                                            <td><?php echo esc_html((string)$cron_event['schedule']); ?></td>
                                            <td><?php echo esc_html((string)$cron_event['next_run']); ?></td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        <?php } else { ?>
                            <p><?php echo esc_html__('No scheduler tasks were found for this website.', 'rrze-multisite-manager'); ?></p>
                        <?php } ?>
                    <?php } ?>
                </section>
                <?php } ?>
            </div>
        <?php } ?>
    </div>
    <div class="rrze-msm-modal" id="rrze-msm-site-delete-modal" hidden>
        <div class="rrze-msm-modal-backdrop rrze-msm-close-site-delete-modal"></div>
        <div class="rrze-msm-modal-dialog" role="dialog" aria-modal="true" aria-labelledby="rrze-msm-site-delete-title">
            <h3 id="rrze-msm-site-delete-title"><?php echo esc_html__('Permanently delete site', 'rrze-multisite-manager'); ?></h3>
            <p class="rrze-msm-modal-text"><?php echo esc_html__('This action permanently deletes the site using the normal WordPress network function. You should not do this in the browser for large websites. Keep the browser open until the process is complete.', 'rrze-multisite-manager'); ?></p>
            <p class="rrze-msm-modal-target">
                <strong><?php echo esc_html__('Selected site:', 'rrze-multisite-manager'); ?></strong>
                <span id="rrze-msm-site-delete-target"></span>
            </p>
            <label class="rrze-msm-modal-checkbox">
                <input type="checkbox" id="rrze-msm-site-delete-confirm">
                <span><?php echo esc_html__('Yes, I am sure. This site should be permanently deleted and I will keep the browser open for it.', 'rrze-multisite-manager'); ?></span>
            </label>
            <div class="rrze-msm-modal-actions">
                <button type="button" class="button button-secondary rrze-msm-close-site-delete-modal"><?php echo esc_html__('Cancel', 'rrze-multisite-manager'); ?></button>
                <a href="#" class="button button-secondary rrze-msm-button-danger" id="rrze-msm-site-delete-submit" aria-disabled="true"><?php echo esc_html__('Proceed to permanent deletion', 'rrze-multisite-manager'); ?></a>
            </div>
        </div>
    </div>
</div>
