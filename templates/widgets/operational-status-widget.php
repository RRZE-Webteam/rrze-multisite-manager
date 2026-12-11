<?php if ( ! defined( 'ABSPATH' ) ) { exit; } ?>
<section class="rrze-msm-widget <?php echo esc_attr($widget_classes); ?>" data-widget-id="<?php echo esc_attr($widget_id); ?>">
    <?php echo $widget_controls; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderControls() escapes all values. ?>
    <header class="rrze-msm-widget-header">
        <h2><?php echo esc_html($widget_title); ?></h2>
        <p><?php echo esc_html($widget_description); ?></p>
    </header>
    <?php echo $this->renderPieChart($items, $empty_message, ['aggregate_small_items' => false]); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderPieChart() escapes all values. ?>
    <?php if (!empty($status_explanations) && is_array($status_explanations)) { ?>
        <details class="rrze-msm-status-explanations">
            <summary><?php echo esc_html__('Quick explanation', 'rrze-multisite-manager'); ?></summary>
            <ul>
                <?php foreach ($status_explanations as $status_key => $status_explanation) { ?>
                    <li>
                        <span class="rrze-msm-status-explanation-swatch <?php echo esc_attr((string) $status_explanation['css_class']); ?>" aria-hidden="true"></span>
                        <strong><?php echo esc_html((string)($status_explanation['label'] ?? '')); ?>:</strong>
                        <?php echo esc_html((string)($status_explanation['text'] ?? '')); ?>
                    </li>
                <?php } ?>
            </ul>
        </details>
    <?php } ?>
</section>
