<?php

namespace RRZE\MultisiteManager\Metrics;

defined('ABSPATH') || exit;

/**
 * Image sizes registered on a website, stored per website.
 *
 * Which sizes exist depends on the theme and plugins loaded in the current
 * request. A collective storage analysis runs from the Cron of the main site
 * and only switches to the website with switch_to_blog(), which does not load
 * that website's theme. In that context the live list belongs to the main
 * site, so the analysis uses the list the website stored in its own context
 * (admin request or its own Cron). Without such a list the sizes are unknown.
 * The same applies to the tab "Image sizes" of the website details, which is
 * rendered in the network admin. Since 1.4.15-44 the stored record also holds
 * width, height and crop per size ("sizes"); older records hold only "slugs".
 */
class RegisteredImageSizeStore {
    protected const OPTION = 'rrze_msm_registered_image_sizes';

    /** Hooked to admin_init: stores the list of the website whose admin is open. */
    public function captureCurrentSite(): void {
        if (!$this->isOwnRequestContext() || wp_doing_ajax()) {
            return;
        }

        $this->save($this->getLiveSizes());
    }

    /**
     * Registered sizes of the current website with width, height and crop,
     * plus when and under which theme they were recorded; null if unknown.
     * Records stored before 1.4.15-44 have no dimensions (empty arrays).
     *
     * @return array{sizes: array<string, array<string, mixed>>, captured_at: int, theme: string, is_live: bool}|null
     */
    public function getSizesForCurrentSite(): ?array {
        $sizes = [];
        $stored = [];
        $slug = '';

        if ($this->isOwnRequestContext()) {
            $sizes = $this->getLiveSizes();
            $this->save($sizes);

            return $sizes === [] ? null : ['sizes' => $sizes, 'captured_at' => time(), 'theme' => (string)get_option('stylesheet', ''), 'is_live' => true];
        }

        $stored = $this->getValidStoredRecord();
        if ($stored === null) {
            return null;
        }

        foreach ((array)$stored['slugs'] as $slug) {
            $sizes[(string)$slug] = is_array($stored['sizes'][(string)$slug] ?? null) ? $stored['sizes'][(string)$slug] : [];
        }

        return ['sizes' => $sizes, 'captured_at' => (int)($stored['captured_at'] ?? 0), 'theme' => (string)$stored['theme'], 'is_live' => false];
    }

    /**
     * Registered size slugs of the current website, or null if unknown.
     *
     * @return array<string, true>|null
     */
    public function getSlugsForCurrentSite(): ?array {
        $sizes = [];
        $stored = [];

        if ($this->isOwnRequestContext()) {
            $sizes = $this->getLiveSizes();
            $this->save($sizes);

            return $sizes === [] ? null : array_fill_keys(array_keys($sizes), true);
        }

        $stored = $this->getValidStoredRecord();

        return $stored === null ? null : array_fill_keys(array_map('strval', $stored['slugs']), true);
    }

    /**
     * Stored record, or null if there is none or the theme changed since: a
     * theme switch makes the list stale until the next own-context request.
     *
     * @return array<string, mixed>|null
     */
    protected function getValidStoredRecord(): ?array {
        $stored = get_option(self::OPTION, []);

        if (!is_array($stored) || !is_array($stored['slugs'] ?? null) || $stored['slugs'] === []
            || (string)($stored['theme'] ?? '') !== (string)get_option('stylesheet', '')) {
            return null;
        }

        return $stored;
    }

    /**
     * True if the request was started for the current website, so its theme
     * and plugins are loaded. switch_to_blog() to the same website counts as
     * its own context.
     */
    public function isOwnRequestContext(): bool {
        $stack = isset($GLOBALS['_wp_switched_stack']) && is_array($GLOBALS['_wp_switched_stack']) ? array_values($GLOBALS['_wp_switched_stack']) : [];

        return $stack === [] || (int)$stack[0] === get_current_blog_id();
    }

    /** @return array<string, array{width: int, height: int, crop: mixed}> Sorted by slug. */
    protected function getLiveSizes(): array {
        $registered = function_exists('wp_get_registered_image_subsizes') ? wp_get_registered_image_subsizes() : [];
        $sizes = [];
        $slug = '';
        $data = [];

        if (empty($registered) && function_exists('get_intermediate_image_sizes')) {
            $registered = array_fill_keys((array)get_intermediate_image_sizes(), []);
        }

        foreach ((array)$registered as $slug => $data) {
            if (is_string($slug) && $slug !== '') {
                $data = is_array($data) ? $data : [];
                $sizes[$slug] = [
                    'width' => (int)($data['width'] ?? 0),
                    'height' => (int)($data['height'] ?? 0),
                    'crop' => $data['crop'] ?? false,
                ];
            }
        }

        ksort($sizes);

        return $sizes;
    }

    /**
     * Writes only when the sizes or the theme changed, or when a record from
     * before 1.4.15-44 still lacks the dimensions.
     *
     * @param array<string, array<string, mixed>> $sizes
     */
    protected function save(array $sizes): void {
        $stored = get_option(self::OPTION, []);
        $theme = (string)get_option('stylesheet', '');

        if ($sizes === [] || (is_array($stored) && ($stored['sizes'] ?? null) === $sizes && (string)($stored['theme'] ?? '') === $theme)) {
            return;
        }

        // Small list, read on every admin request of the website: autoloaded.
        update_option(self::OPTION, ['slugs' => array_keys($sizes), 'sizes' => $sizes, 'theme' => $theme, 'captured_at' => time()], true);
    }
}
