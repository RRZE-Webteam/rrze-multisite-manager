<?php
defined('ABSPATH') || exit;
?>
<section class="rrze-msm-widget <?php echo esc_attr($widget_classes); ?>" data-widget-id="<?php echo esc_attr($widget_id); ?>">
    <?php echo $widget_controls; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderControls() escapes all values. ?>
    <header class="rrze-msm-widget-header">
        <h2><?php echo esc_html($widget_title); ?></h2>
        <?php echo $widget_info; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderInfoPanel() escapes all values. ?>
    </header>
    <?php if (empty($rows)) { ?>
        <?php echo $this->renderNotice((string)$empty_message, (string)$empty_status); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderNotice() escapes all values. ?>
    <?php } else { ?>
        <?php if ((string)$summary !== '') { ?>
            <p><?php echo esc_html((string)$summary); ?></p>
        <?php } ?>
        <div class="rrze-msm-table-wrap">
            <table class="striped rrze-msm-datatable">
                <caption class="screen-reader-text"><?php echo esc_html((string)$widget_title); ?></caption>
                <thead>
                    <tr>
                        <th scope="col"><?php echo esc_html__('Website', 'rrze-multisite-manager'); ?></th>
                        <th scope="col"><?php echo esc_html__('Hook', 'rrze-multisite-manager'); ?></th>
                        <th scope="col"><?php echo esc_html__('Due', 'rrze-multisite-manager'); ?></th>
                        <th scope="col"><?php echo esc_html__('Overdue by', 'rrze-multisite-manager'); ?></th>
                        <th scope="col"><?php echo esc_html__('Recurrence', 'rrze-multisite-manager'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ((array)$rows as $row) { ?>
                        <tr>
                            <td>
                                <?php if ((string)$row['site_url'] !== '') { ?>
                                    <a href="<?php echo esc_url((string)$row['site_url']); ?>"><?php echo esc_html((string)$row['site']); ?></a>
                                <?php } else { ?>
                                    <?php echo esc_html((string)$row['site']); ?>
                                <?php } ?>
                            </td>
                            <td><code><?php echo esc_html((string)$row['hook']); ?></code></td>
                            <td><?php echo esc_html((string)$row['due']); ?></td>
                            <td><?php echo esc_html((string)$row['overdue']); ?></td>
                            <td><?php echo esc_html((string)$row['recurrence']); ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
        <?php if ((int)$hidden_count > 0) { ?>
            <p class="description">
                <?php
                echo esc_html(sprintf(
                    /* translators: %d: number of further overdue events. */
                    _n('%d further overdue event is not listed.', '%d further overdue events are not listed.', (int)$hidden_count, 'rrze-multisite-manager'),
                    (int)$hidden_count
                ));
                ?>
            </p>
        <?php } ?>
    <?php } ?>
</section>
