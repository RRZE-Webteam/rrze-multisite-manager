<?php

namespace RRZE\MultisiteManager\Presentation;

defined('ABSPATH') || exit;

/**
 * Status icon of the design system component StatusIndicator (form "Icon +
 * Text", icons of @wordpress/icons, 20px): ok = circle with tick, warning =
 * circle with "!", critical = triangle with "!", info = circle with "i",
 * unknown = circle with "?". The word is never left out: it is read by
 * screen readers and shown as tooltip when the icon stands alone (in
 * tables). Colour by status, or by $color (one of the same keys) where a
 * widget needs a different emphasis. Since 1.4.27-2 (interface 1.11.0).
 */
final class StatusIcon {
    /** SVG paths per status, from rrze-design-system/components/StatusIndicator. */
    private const PATHS = [
        'ok' => '<path d="M12 19.25C16.0041 19.25 19.25 16.0041 19.25 12C19.25 7.99594 16.0041 4.75 12 4.75C7.99594 4.75 4.75 7.99594 4.75 12C4.75 16.0041 7.99594 19.25 12 19.25Z" stroke-linejoin="round"/><path d="M9 12L11 14L15 10"/>',
        'warning' => '<path d="M12 8L12 13M12 14.5L12 16M4.75 12C4.75 7.99593 7.99594 4.75 12 4.75C16.0041 4.75 19.25 7.99594 19.25 12C19.25 16.0041 16.0041 19.25 12 19.25C7.99594 19.25 4.75 16.0041 4.75 12Z" stroke-linejoin="round"/>',
        'critical' => '<path d="M12 9L12 14M12 15.5V17M11.1284 5.04947L3.83827 18.0097C3.46331 18.6763 3.94502 19.5 4.70985 19.5H19.2902C20.055 19.5 20.5367 18.6763 20.1617 18.0097L12.8716 5.04947C12.4893 4.36982 11.5107 4.36982 11.1284 5.04947Z"/>',
        'info' => '<path d="M12 16V11M12 9.5V8M19.25 12C19.25 16.0041 16.0041 19.25 12 19.25C7.99594 19.25 4.75 16.0041 4.75 12C4.75 7.99594 7.99594 4.75 12 4.75C16.0041 4.75 19.25 7.99594 19.25 12Z" stroke-linejoin="round"/>',
        'unknown' => '<path d="M9.75 10.25C9.75 9.00736 10.7574 8 12 8C13.2426 8 14.25 9.00736 14.25 10.25C14.25 11.4083 13.3748 12.3621 12.2496 12.4863C12.1124 12.5015 12 12.6119 12 12.75V14M12 15V16.5"/><path d="M19.25 12C19.25 16.0041 16.0041 19.25 12 19.25C7.99594 19.25 4.75 16.0041 4.75 12C4.75 7.99594 7.99594 4.75 12 4.75C16.0041 4.75 19.25 7.99594 19.25 12Z" stroke-linejoin="round"/>',
    ];

    public static function isStatus(string $status): bool {
        return isset(self::PATHS[$status]);
    }

    /** Icon with the word for screen readers and as tooltip; "" for an unknown status. */
    public static function render(string $status, string $label, string $color = ''): string {
        if (!self::isStatus($status)) {
            return '';
        }

        $color = self::isStatus($color) ? $color : $status;

        return '<span class="rrze-msm-status-icon is-' . esc_attr($color) . '" title="' . esc_attr($label) . '">'
            . '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true" focusable="false">' . self::PATHS[$status] . '</svg>'
            . '<span class="screen-reader-text">' . esc_html($label) . '</span></span>';
    }
}
