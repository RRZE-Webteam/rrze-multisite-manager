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
        <ul class="rrze-msm-segmented-legend" aria-label="<?php echo esc_attr__('Legend', 'rrze-multisite-manager'); ?>">
            <?php foreach ((array)$legend as $entry) { ?>
                <li><span class="rrze-msm-segmented-key rrze-msm-trend-series" style="<?php echo esc_attr('--rrze-msm-series:' . (string)$entry['color'] . ';--rrze-msm-series-dark:' . (string)$entry['color_dark']); ?>" aria-hidden="true"></span><?php echo esc_html((string)$entry['label']); ?></li>
            <?php } ?>
        </ul>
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
                        <span class="rrze-msm-segmented-bar" style="<?php echo esc_attr('--rrze-msm-bar-share:' . (float)$row['share']); ?>" role="img" aria-label="<?php echo esc_attr((string)$row['aria_label']); ?>">
                            <?php foreach ((array)$row['parts'] as $part) { ?>
                                <span class="rrze-msm-segmented-part rrze-msm-trend-series" style="<?php echo esc_attr('flex:' . (int)$part['value'] . ' 1 0;--rrze-msm-series:' . (string)$part['color'] . ';--rrze-msm-series-dark:' . (string)$part['color_dark']); ?>" title="<?php echo esc_attr((string)$part['title']); ?>"></span>
                            <?php } ?>
                        </span>
                        <span class="rrze-msm-ranked-bars-value"><?php echo esc_html((string)$row['value_label']); ?></span>
                    </span>
                </li>
            <?php } ?>
        </ol>
        </div>
    <?php } ?>
</section>
