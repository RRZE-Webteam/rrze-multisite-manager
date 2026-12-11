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
    <?php if ($chart_html !== '') { ?>
        <?php if ($summary_label !== '') { ?>
            <p class="rrze-msm-trend-chart-meta"><?php echo esc_html($summary_label); ?></p>
        <?php } ?>
        <?php echo $chart_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Presentation\LineChart escapes all values. ?>
    <?php } else { ?>
        <?php echo $this->renderNotice($empty_message, $empty_status ?? 'info'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderNotice() escapes all values. ?>
    <?php } ?>
</section>
