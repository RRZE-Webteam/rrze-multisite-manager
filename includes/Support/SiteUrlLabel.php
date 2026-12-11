<?php

namespace RRZE\MultisiteManager\Support;

defined('ABSPATH') || exit;

/**
 * Short name of a website from its URL, used where charts name websites
 * (network storage ring, ranked bar widgets): the URL without scheme and
 * trailing slash, e.g. "www.example.org/institute". Long URLs keep the host
 * and the last path segment with an ellipsis in between.
 */
class SiteUrlLabel {
    /** URL label, or $name if no URL is known. */
    public static function format(string $url, string $name, int $maxLength): string {
        $label = untrailingslashit((string)preg_replace('#^https?://#i', '', trim($url)));

        return $label !== '' ? self::shorten($label, $maxLength) : $name;
    }

    /**
     * Shortens a URL label (without scheme) to at most $maxLength characters
     * while keeping what identifies the website: the host and the last path
     * segment, with the middle replaced by an ellipsis, e.g.
     * "www.example.org/…/institute". A last segment or host that is too long
     * itself is cut in the middle.
     */
    public static function shorten(string $label, int $maxLength): string {
        $ellipsis = '…';
        $slash = mb_strpos($label, '/');
        $host = $slash === false ? $label : mb_substr($label, 0, $slash);
        $path = $slash === false ? '' : mb_substr($label, $slash + 1);
        $segments = [];
        $last = '';
        $room = 0;

        if ($maxLength < 10 || mb_strlen($label) <= $maxLength) {
            return $label;
        }

        if ($path === '' || mb_strlen($host) + 4 > $maxLength) {
            return self::shortenMiddle($label, $maxLength);
        }

        $segments = explode('/', $path);
        $last = (string)end($segments);

        // With a single path segment there is nothing to leave out between
        // host and segment; the segment itself is shortened.
        $prefix = count($segments) > 1 ? $host . '/' . $ellipsis . '/' : $host . '/';
        $room = $maxLength - mb_strlen($prefix);

        return $prefix . (mb_strlen($last) <= $room ? $last : self::shortenMiddle($last, $room));
    }

    /** Keeps the start and the end of $text with an ellipsis in between. */
    public static function shortenMiddle(string $text, int $maxLength): string {
        $head = 0;

        if (mb_strlen($text) <= $maxLength) {
            return $text;
        }

        if ($maxLength <= 1) {
            return '…';
        }

        $head = (int)ceil(($maxLength - 1) / 2);

        return mb_substr($text, 0, $head) . '…' . mb_substr($text, -($maxLength - 1 - $head));
    }
}
