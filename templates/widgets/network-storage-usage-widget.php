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
    <?php if ($summary_label !== '') { ?>
        <p><strong><?php echo esc_html($summary_label); ?></strong></p>
    <?php } ?>
    <?php echo $this->renderNotice($mode_note, $mode_note_status ?? 'info'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderNotice() escapes all values. ?>
    <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Internal trusted renderer output. ?>
    <?php echo $this->renderPieChart($items, $empty_message, ['center_title' => $center_title ?? '', 'center_value' => $center_value ?? '', 'aggregate_small_items' => false]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Internal trusted renderer output. ?>
    <?php if (!empty($footer_note) && !empty($items) && !empty($footer_note_is_warning)) { ?>
        <?php echo $this->renderNotice((string)$footer_note, 'warning'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderNotice() escapes all values. ?>
    <?php } elseif (!empty($footer_note) && !empty($items)) { ?>
        <p class="rrze-msm-widget-footnote"><?php echo esc_html($footer_note); ?></p>
    <?php } ?>
</section>
