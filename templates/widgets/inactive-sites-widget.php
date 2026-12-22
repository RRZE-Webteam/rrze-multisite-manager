<?php
defined('ABSPATH') || exit;
?>
<section class="rrze-msm-widget <?php echo esc_attr($widget_classes); ?>" data-widget-id="<?php echo esc_attr($widget_id); ?>">
    <?php echo $widget_controls; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderControls() escapes all values. ?>
    <header class="rrze-msm-widget-header">
        <h2><?php echo esc_html($widget_title); ?></h2>
        <?php echo $widget_info; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderInfoPanel() escapes all values. ?>
    </header>
    <?php
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderSiteTable() escapes all values.
        echo $this->renderSiteTable($sites, ['table_id' => $widget_id, 'caption' => (string)$widget_title, 'default_per_page' => $default_per_page ?? 10, 'sort_key' => 'last-updated', 'sort_direction' => 'asc']); ?>
</section>
