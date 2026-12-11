<?php
// phpcs:ignoreFile WordPress.Security.EscapeOutput.OutputNotEscaped -- Template outputs trusted internal widget markup.

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<section class="rrze-msm-widget <?php echo esc_attr($widget_classes); ?>" data-widget-id="<?php echo esc_attr($widget_id); ?>">
    <?php echo $widget_controls; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderControls() escapes all values. ?>
    <header class="rrze-msm-widget-header">
        <h2><?php echo esc_html($widget_title); ?></h2>
        <?php echo $widget_info; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderInfoPanel() escapes all values. ?>
    </header>
    <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Internal trusted renderer output. ?>
    <?php echo $this->renderPieChart($items, $empty_message, ['aggregate_small_items' => false, 'center_title' => $center_title, 'center_value' => $center_value]); ?>
</section>
