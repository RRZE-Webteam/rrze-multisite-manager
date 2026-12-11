<?php
// phpcs:ignoreFile WordPress.Security.EscapeOutput.OutputNotEscaped -- Template escapes every dynamic cell value.

defined('ABSPATH') || exit;
?>
<section class="rrze-msm-widget <?php echo esc_attr($widget_classes); ?>" data-widget-id="<?php echo esc_attr($widget_id); ?>">
    <?php echo $widget_controls; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderControls() escapes all values. ?>
    <header class="rrze-msm-widget-header">
        <h2><?php echo esc_html($widget_title); ?></h2>
        <?php echo $widget_info; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderInfoPanel() escapes all values. ?>
    </header>
    <div class="rrze-msm-table-wrap" tabindex="0" role="region" aria-label="<?php echo esc_attr($widget_title); ?>">
        <table class="widefat striped rrze-msm-table">
            <thead>
                <tr>
                    <th><?php echo esc_html__('Title', 'rrze-multisite-manager'); ?></th>
                    <th class="rrze-msm-col-numeric"><?php echo esc_html__('Websites', 'rrze-multisite-manager'); ?></th>
                    <th><?php echo esc_html__('Latest runtimes', 'rrze-multisite-manager'); ?></th>
                    <th class="rrze-msm-col-numeric"><?php echo esc_html__('Average runtime per website', 'rrze-multisite-manager'); ?></th>
                    <th class="rrze-msm-col-numeric"><?php echo esc_html__('Fastest runtime', 'rrze-multisite-manager'); ?></th>
                    <th class="rrze-msm-col-numeric"><?php echo esc_html__('Slowest runtime', 'rrze-multisite-manager'); ?></th>
                    <th><?php echo esc_html__('Last execution', 'rrze-multisite-manager'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($rows as $row) { ?>
                    <tr>
                        <th scope="row"><?php echo esc_html((string)$row['title']); ?></th>
                        <td class="rrze-msm-col-numeric"><?php echo esc_html((string)$row['site_count']); ?></td>
                        <td><?php echo esc_html((string)$row['latest_durations']); ?></td>
                        <td class="rrze-msm-col-numeric"><?php echo esc_html((string)$row['average_duration']); ?></td>
                        <td class="rrze-msm-col-numeric"><?php echo esc_html((string)$row['fastest_duration']); ?></td>
                        <td class="rrze-msm-col-numeric"><?php echo esc_html((string)$row['slowest_duration']); ?></td>
                        <td><?php echo esc_html((string)$row['last_execution']); ?></td>
                    </tr>
                <?php } ?>
            </tbody>
        </table>
    </div>
</section>
