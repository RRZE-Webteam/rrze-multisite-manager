<?php
defined('ABSPATH') || exit;
?>
<section class="rrze-msm-widget <?php echo esc_attr($widget_classes); ?>" id="<?php echo esc_attr(\RRZE\MultisiteManager\Extension\Api::getWidgetAnchor((string)$widget_id)); ?>" data-widget-id="<?php echo esc_attr($widget_id); ?>">
    <?php echo $widget_controls; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderControls() escapes all values. ?>
    <header class="rrze-msm-widget-header">
        <h2><?php echo esc_html($widget_title); ?></h2>
        <?php echo $widget_info; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderInfoPanel() escapes all values. ?>
    </header>
    <?php if ((string)$error_message !== '') { ?>
        <?php echo $this->renderNotice((string)$error_message, 'error'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderNotice() escapes all values. ?>
    <?php } else { ?>
        <?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markup of the subplugin widget; Extension\WidgetInterface::render() escapes its values (doc/extension-api.md). ?>
    <?php } ?>
</section>
