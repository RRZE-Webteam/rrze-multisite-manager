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
    <?php if (empty($items)) { ?>
        <?php echo $this->renderNotice(__('All installed plugins are used in the network.', 'rrze-multisite-manager'), 'success'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderNotice() escapes all values. ?>
    <?php } else { ?>
        <div class="rrze-msm-table-wrap" tabindex="0" role="region" aria-label="<?php echo esc_attr($widget_title); ?>">
            <table class="widefat striped rrze-msm-table">
                <thead>
                    <tr>
                        <th><?php echo esc_html__('Name', 'rrze-multisite-manager'); ?></th>
                        <th class="rrze-msm-col-numeric"><?php echo esc_html__('Version', 'rrze-multisite-manager'); ?></th>
                        <th><?php echo esc_html__('Short description', 'rrze-multisite-manager'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item) { ?>
                        <tr>
                            <td>
                                <?php if ((string)($item['details_url'] ?? '') !== '') { ?>
                                    <a href="<?php echo esc_url((string)$item['details_url']); ?>"><?php echo esc_html((string)($item['name'] ?? '')); ?></a>
                                <?php } else { ?>
                                    <?php echo esc_html((string)($item['name'] ?? '')); ?>
                                <?php } ?>
                            </td>
                            <td class="rrze-msm-col-numeric"><?php echo esc_html((string)($item['version'] ?? '')); ?></td>
                            <td><?php echo esc_html((string)($item['description'] ?? '')); ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>
</section>
