<?php
// phpcs:ignoreFile WordPress.Security.EscapeOutput.OutputNotEscaped -- Template outputs trusted internal widget markup.

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
?>
<section class="rrze-msm-widget <?php echo esc_attr($widget_classes); ?>" data-widget-id="<?php echo esc_attr($widget_id); ?>">
    <div class="rrze-msm-widget-controls">
        <button type="button" class="rrze-msm-widget-move rrze-msm-widget-move-up" data-direction="up" aria-label="<?php echo esc_attr__('Move widget up', 'rrze-multisite-manager'); ?>">&#9650;</button>
        <button type="button" class="rrze-msm-widget-move rrze-msm-widget-move-down" data-direction="down" aria-label="<?php echo esc_attr__('Move widget down', 'rrze-multisite-manager'); ?>">&#9660;</button>
    </div>
    <header class="rrze-msm-widget-header">
        <h2><?php echo esc_html($widget_title); ?></h2>
        <p><?php echo esc_html($widget_description); ?></p>
    </header>
    <?php if ($summary_label !== '') { ?>
        <p><strong><?php echo esc_html($summary_label); ?></strong></p>
    <?php } ?>
    <?php if ($mode_note !== '') { ?>
        <p><?php echo esc_html($mode_note); ?></p>
    <?php } ?>
    <?php // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Internal trusted renderer output. ?>
    <?php echo $this->renderPieChart($items, $empty_message, ['center_title' => $center_title ?? '', 'center_value' => $center_value ?? '', 'aggregate_small_items' => false]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Internal trusted renderer output. ?>
    <?php if (!empty($footer_note) && !empty($items)) { ?>
        <p class="rrze-msm-widget-footnote<?php echo !empty($footer_note_is_warning) ? ' rrze-msm-widget-footnote-warning' : ''; ?>"><?php echo esc_html($footer_note); ?></p>
    <?php } ?>
</section>
