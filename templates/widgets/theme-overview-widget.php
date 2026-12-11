<?php if ( ! defined( 'ABSPATH' ) ) { exit; } ?>
<section class="rrze-msm-widget <?php echo esc_attr($widget_classes); ?>" data-widget-id="<?php echo esc_attr($widget_id); ?>">
    <?php echo $widget_controls; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderControls() escapes all values. ?>
    <header class="rrze-msm-widget-header">
        <h2><?php echo esc_html($widget_title); ?></h2>
        <?php echo $widget_info; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderInfoPanel() escapes all values. ?>
    </header>
    <?php if (empty($themes)) { ?>
        <?php echo $this->renderNotice(__('No theme data available.', 'rrze-multisite-manager')); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderNotice() escapes all values. ?>
    <?php } else { ?>
        <div class="rrze-msm-theme-card-list">
            <?php foreach ($themes as $theme) { ?>
                <?php echo wp_kses_post($this->renderThemeCard((array)$theme)); ?>
            <?php } ?>
        </div>
    <?php } ?>
</section>
