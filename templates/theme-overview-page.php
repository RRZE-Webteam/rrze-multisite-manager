<?php
defined('ABSPATH') || exit;
?>
<div class="wrap rrze-multisite-manager-admin <?php echo esc_attr($mode_class); ?>">
    <div class="rrze-msm-page-shell">
        <div class="rrze-msm-page-header">
            <div>
                <h1><?php echo esc_html__('Theme Overview', 'rrze-multisite-manager'); ?></h1>
            </div>
            <div class="rrze-msm-header-controls">
                <button type="button" class="button button-secondary rrze-msm-mode-toggle" data-next-mode="<?php echo esc_attr($mode_class === 'rrze-msm-mode-dark' ? 'light' : 'dark'); ?>">
                    <?php echo esc_html($mode_toggle_label); ?>
                </button>
            </div>
        </div>

        <?php if (!empty($metrics_refreshed)) { ?>
            <div class="notice notice-success is-dismissible">
                <p><?php echo esc_html__('The metrics have been rebuilt.', 'rrze-multisite-manager'); ?></p>
            </div>
        <?php } ?>

        <?php
        if (!empty($metrics_notice_html)) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Dashboard::renderMetricsStatusNoticeHtml() escapes its values.
            echo $metrics_notice_html;
        } ?>

        <?php if (!empty($metrics_has_data)) { ?>
            <section class="rrze-msm-widget rrze-msm-widget-span-12">
                <header class="rrze-msm-widget-header">
                    <h2><?php echo esc_html__('Themes', 'rrze-multisite-manager'); ?></h2>
                </header>
                <?php if (empty($themes)) { ?>
                    <p><?php echo esc_html__('No theme data available.', 'rrze-multisite-manager'); ?></p>
                <?php } else { ?>
                    <div class="rrze-msm-theme-card-list">
                        <?php foreach ($themes as $theme) { ?>
                            <?php
                                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderThemeCard() escapes all values.
                                echo $theme_widget->renderThemeCard((array)$theme); ?>
                        <?php } ?>
                    </div>
                <?php } ?>
            </section>
        <?php } ?>
    </div>
</div>
