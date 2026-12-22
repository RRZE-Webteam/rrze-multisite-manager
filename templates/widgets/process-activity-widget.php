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
        <p><?php echo esc_html((string)$summary); ?></p>
        <div class="rrze-msm-table-wrap">
            <table class="striped rrze-msm-datatable">
                <caption class="screen-reader-text"><?php echo esc_html((string)$widget_title); ?></caption>
                <thead>
                    <tr>
                        <th scope="col"><?php echo esc_html__('Process', 'rrze-multisite-manager'); ?></th>
                        <th scope="col"><?php echo esc_html__('Schedule', 'rrze-multisite-manager'); ?></th>
                        <th scope="col"><?php echo esc_html_x('For', 'column of the process widgets: website or network a process works for', 'rrze-multisite-manager'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ((array)$rows as $row) { ?>
                        <tr>
                            <td>
                                <?php if ((string)($row['kind_url'] ?? '') !== '') { ?>
                                    <a href="<?php echo esc_url((string)$row['kind_url']); ?>"><?php echo esc_html((string)$row['kind']); ?></a>
                                <?php } else { ?>
                                    <?php echo esc_html((string)$row['kind']); ?>
                                <?php } ?>
                            </td>
                            <td><?php echo esc_html((string)$row['detail'] !== '' ? (string)$row['detail'] : '–'); ?></td>
                            <td>
                                <?php if ((string)$row['target_url'] !== '') { ?>
                                    <a href="<?php echo esc_url((string)$row['target_url']); ?>"><?php echo esc_html((string)$row['target']); ?></a>
                                <?php } else { ?>
                                    <?php echo esc_html((string)$row['target']); ?>
                                <?php } ?>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
        <?php if ((int)$hidden_count > 0) { ?>
            <p class="description">
                <?php
                echo esc_html(sprintf(
                    /* translators: %d: number of further processes that are not listed. */
                    _n('%d further process is not listed.', '%d further processes are not listed.', (int)$hidden_count, 'rrze-multisite-manager'),
                    (int)$hidden_count
                ));
                ?>
            </p>
        <?php } ?>
    <?php } ?>
    <?php if (!empty($capacity)) { ?>
        <h3 class="rrze-msm-process-capacity-title" id="<?php echo esc_attr($widget_id); ?>-capacity"><?php echo esc_html__('Limits of concurrent processes', 'rrze-multisite-manager'); ?></h3>
        <div class="rrze-msm-table-wrap">
            <table class="striped rrze-msm-datatable" aria-labelledby="<?php echo esc_attr($widget_id); ?>-capacity">
                <thead>
                    <tr>
                        <th scope="col"><?php echo esc_html__('Process', 'rrze-multisite-manager'); ?></th>
                        <th scope="col"><?php echo esc_html_x('Running', 'column: number of running processes', 'rrze-multisite-manager'); ?></th>
                        <th scope="col"><?php echo esc_html__('Maximum', 'rrze-multisite-manager'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ((array)$capacity as $limit) { ?>
                        <tr>
                            <td><?php echo esc_html((string)$limit['label']); ?></td>
                            <td><?php echo esc_html(number_format_i18n((int)$limit['running'])); ?></td>
                            <td><?php echo esc_html((string)$limit['limit']); ?></td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>
</section>
