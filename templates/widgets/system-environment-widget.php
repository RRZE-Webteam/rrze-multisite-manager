<?php
defined('ABSPATH') || exit;
?>
<section class="rrze-msm-widget <?php echo esc_attr($widget_classes); ?>" data-widget-id="<?php echo esc_attr($widget_id); ?>">
    <?php echo $widget_controls; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderControls() escapes all values. ?>
    <header class="rrze-msm-widget-header">
        <h2><?php echo esc_html($widget_title); ?></h2>
        <?php echo $widget_info; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderInfoPanel() escapes all values. ?>
        <?php foreach ((array)$link_groups as $linkGroup) { ?>
            <?php if (!empty($linkGroup['links']) && is_array($linkGroup['links'])) { ?>
                <p class="rrze-msm-environment-site-health">
                    <?php echo esc_html((string)($linkGroup['label'] ?? '')); ?>
                    <?php foreach (array_values($linkGroup['links']) as $linkIndex => $siteHealthLink) { ?>
                        <?php echo $linkIndex > 0 ? ' &middot; ' : ' '; ?><a href="<?php echo esc_url((string)($siteHealthLink['url'] ?? '')); ?>"><?php echo esc_html((string)($siteHealthLink['label'] ?? '')); ?></a>
                    <?php } ?>
                </p>
            <?php } ?>
        <?php } ?>
    </header>
    <?php foreach ((array)$warnings as $warning) { ?>
        <?php echo $this->renderNotice((string)$warning, 'warning'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderNotice() escapes all values. ?>
    <?php } ?>
    <?php if (empty($rows)) { ?>
        <?php echo $this->renderNotice((string)$empty_message, 'info'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Widgets::renderNotice() escapes all values. ?>
    <?php } else { ?>
        <div class="rrze-msm-environment-table-wrap">
            <table class="striped rrze-msm-datatable">
                <caption class="screen-reader-text"><?php echo esc_html((string)$widget_title); ?></caption>
                <tbody>
                    <?php foreach ((array)$rows as $row) { ?>
                        <tr>
                            <th scope="row"><?php echo esc_html((string)($row['label'] ?? '')); ?></th>
                            <td>
                                <?php if (!empty($row['code'])) { ?>
                                    <code><?php echo esc_html((string)($row['value'] ?? '')); ?></code>
                                <?php } else { ?>
                                    <?php echo esc_html((string)($row['value'] ?? '')); ?>
                                <?php } ?>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    <?php } ?>
</section>
