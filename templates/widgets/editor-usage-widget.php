<?php
defined('ABSPATH') || exit;
// phpcs:ignoreFile WordPress.Security.EscapeOutput.OutputNotEscaped -- Template outputs trusted internal widget markup.
?>
<section class="rrze-msm-widget <?php echo esc_attr($widget_classes); ?>" data-widget-id="<?php echo esc_attr($widget_id); ?>">
    <?php echo $widget_controls; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderControls() escapes all values. ?>
    <header class="rrze-msm-widget-header">
        <h2><?php echo esc_html($widget_title); ?></h2>
        <?php echo $widget_info; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderInfoPanel() escapes all values. ?>
    </header>
    <?php if (!empty($network_block_editor_enabled)) { ?>
        <?php echo $this->renderNotice(
            __('The Block Editor is active on all websites because it is configured as the network default editor in RRZE Settings.', 'rrze-multisite-manager'),
            'info',
            ['url' => $rrze_settings_writing_url, 'label' => __('Open RRZE Settings: Writing', 'rrze-multisite-manager')]
        ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderNotice() escapes all values. ?>
    <?php } else { ?>
        <?php echo $this->renderPieChart($items, $empty_message, ['aggregate_small_items' => false, 'website_counts' => true]); ?>
    <?php } ?>
</section>
