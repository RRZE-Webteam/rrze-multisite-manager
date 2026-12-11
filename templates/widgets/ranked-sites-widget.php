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
        <?php echo $this->renderNotice((string)$empty_message, 'info'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderNotice() escapes all values. ?>
    <?php } else { ?>
        <div class="rrze-msm-ranked-bars-wrap">
        <ol class="rrze-msm-ranked-bars" aria-label="<?php echo esc_attr($widget_title); ?>">
            <?php foreach ((array)$rows as $row) { ?>
                <li>
                    <span class="rrze-msm-ranked-bars-name">
                        <?php if ((string)($row['url'] ?? '') !== '') { ?>
                            <a href="<?php echo esc_url((string)$row['url']); ?>"><?php echo esc_html((string)$row['label']); ?></a>
                        <?php } else { ?>
                            <?php echo esc_html((string)$row['label']); ?>
                        <?php } ?>
                    </span>
                    <span class="rrze-msm-ranked-bars-lane">
                        <span class="rrze-msm-ranked-bars-bar rrze-msm-trend-series" style="<?php echo esc_attr('--rrze-msm-bar-share:' . (float)$row['share'] . ';--rrze-msm-series:' . (string)$row['color'] . ';--rrze-msm-series-dark:' . (string)$row['color_dark']); ?>" aria-hidden="true"></span>
                        <span class="rrze-msm-ranked-bars-value"><?php echo esc_html((string)$row['value_label']); ?></span>
                    </span>
                </li>
            <?php } ?>
        </ol>
        </div>
    <?php } ?>
</section>
