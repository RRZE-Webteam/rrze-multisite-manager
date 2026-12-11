<?php
if (!defined('ABSPATH')) { exit; }

$tableId = sanitize_key((string)$widget_id);
$defaultPerPage = max(1, absint($default_per_page ?? 10));
$siteTable = $this->renderStatusSiteTable($sites, ['table_id' => $tableId, 'default_per_page' => $defaultPerPage, 'status_type' => 'deleted', 'sort_key' => 'last-updated', 'sort_direction' => 'desc']);
?>
<section class="rrze-msm-widget <?php echo esc_attr($widget_classes); ?>" data-widget-id="<?php echo esc_attr($widget_id); ?>">
    <?php echo $widget_controls; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderControls() escapes all values. ?>
    <header class="rrze-msm-widget-header">
        <h2><?php echo esc_html($widget_title); ?></h2>
        <?php echo $widget_info; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderInfoPanel() escapes all values. ?>
    </header>
    <?php echo wp_kses($siteTable, $this->getWidgetTableAllowedHtml()); ?>
</section>
