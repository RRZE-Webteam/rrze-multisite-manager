<?php

namespace RRZE\MultisiteManager\Extension;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\ViewManager;

defined('ABSPATH') || exit;

/**
 * Dashboard views as stored data, for subplugins that transfer them between
 * networks (since interface 1.3.0): export() gives the saved views,
 * replace() stores views of another network instead of the own ones and
 * keeps the previous state once, restoreBackup() brings it back.
 *
 * Only the saved choice is transferred: views that were never saved follow
 * the defaults of the receiving MSM. Widget IDs are kept even if the widget
 * is not available on the receiving side; the dashboard skips them as long
 * as the widget is missing (ViewManager::getViews()).
 */
final class Views {
    /**
     * Saved views, keyed by slug: label, system (MSM view), extension (view of
     * a subplugin), widgets (IDs in order), widths (widget ID => width).
     *
     * @return array<string, array{label: string, system: bool, extension: bool, widgets: list<string>, widths: array<string, string>}>
     */
    public function export(): array {
        return self::sanitize(get_site_option(ViewManager::OPTION_KEY, []));
    }

    /**
     * Stores $views (format of export(), checked again) instead of the own
     * views; the previous saved views are kept as backup (one level, the
     * older backup is replaced). Returns false if nothing could be stored.
     */
    public function replace(array $views): bool {
        $stored = [];
        $slug = '';
        $view = [];
        $definitions = self::extensionDefinitions();
        $previous = get_site_option(ViewManager::OPTION_KEY, []);
        $backup = ['views' => is_array($previous) ? $previous : [], 'saved_at' => time()];

        foreach (self::sanitize($views) as $slug => $view) {
            $stored[$slug] = [
                'label' => $view['label'],
                'widgets' => $view['widgets'],
                'widths' => $view['widths'],
                'system' => $view['system'],
            ];

            // Widgets of the local subplugin definition count as known, so
            // ViewManager does not add again what the other network removed.
            if ($view['extension']) {
                $stored[$slug]['extension'] = true;
                $stored[$slug]['known_widgets'] = $definitions[$slug] ?? $view['widgets'];
            }
        }

        if (!self::write(Config::EXTENSION_VIEWS_BACKUP_OPTION, $backup)) {
            return false;
        }

        return self::write(ViewManager::OPTION_KEY, $stored);
    }

    /** Time the backup was taken, 0 if there is none. */
    public function getBackupTime(): int {
        $backup = get_site_option(Config::EXTENSION_VIEWS_BACKUP_OPTION, []);

        return is_array($backup) && is_array($backup['views'] ?? null) ? (int)($backup['saved_at'] ?? 0) : 0;
    }

    /** Stores the views of the backup again and removes the backup. */
    public function restoreBackup(): bool {
        $backup = get_site_option(Config::EXTENSION_VIEWS_BACKUP_OPTION, []);

        if (!is_array($backup) || !is_array($backup['views'] ?? null) || !self::write(ViewManager::OPTION_KEY, $backup['views'])) {
            return false;
        }

        delete_site_option(Config::EXTENSION_VIEWS_BACKUP_OPTION);

        return true;
    }

    /** @return array<string, array{label: string, system: bool, extension: bool, widgets: list<string>, widths: array<string, string>}> */
    private static function sanitize(mixed $views): array {
        $sanitized = [];
        $slug = '';
        $view = null;

        if (!is_array($views)) {
            return [];
        }

        foreach ($views as $slug => $view) {
            $slug = sanitize_key((string)$slug);

            if ($slug === '' || !is_array($view) || isset($sanitized[$slug])) {
                continue;
            }

            $sanitized[$slug] = [
                'label' => sanitize_text_field((string)($view['label'] ?? '')),
                'system' => !empty($view['system']),
                'extension' => !empty($view['extension']),
                'widgets' => self::widgetIds($view['widgets'] ?? []),
                'widths' => self::widths($view['widths'] ?? []),
            ];

            if (count($sanitized) >= Config::EXTENSION_VIEWS_MAX) {
                break;
            }
        }

        return $sanitized;
    }

    /** @return list<string> */
    private static function widgetIds(mixed $widgetIds): array {
        $ids = [];
        $widgetId = '';

        foreach (is_array($widgetIds) ? $widgetIds : [] as $widgetId) {
            $widgetId = is_string($widgetId) ? sanitize_key($widgetId) : '';

            if ($widgetId !== '' && !in_array($widgetId, $ids, true)) {
                $ids[] = $widgetId;
            }

            if (count($ids) >= Config::EXTENSION_VIEW_WIDGETS_MAX) {
                break;
            }
        }

        return $ids;
    }

    /** @return array<string, string> */
    private static function widths(mixed $widths): array {
        $sanitized = [];
        $widgetId = '';
        $width = null;

        foreach (is_array($widths) ? $widths : [] as $widgetId => $width) {
            $widgetId = sanitize_key((string)$widgetId);

            if ($widgetId !== '' && is_string($width) && isset(Config::WIDGET_WIDTHS[$width]) && count($sanitized) < Config::EXTENSION_VIEW_WIDGETS_MAX) {
                $sanitized[$widgetId] = $width;
            }
        }

        return $sanitized;
    }

    /** Widget lists of the views of active subplugins, keyed by slug. */
    private static function extensionDefinitions(): array {
        $definitions = [];
        $view = [];

        foreach (Registry::getViews([]) as $view) {
            $definitions[$view['slug']] = self::widgetIds($view['widgets']);
        }

        return $definitions;
    }

    private static function write(string $option, array $value): bool {
        return update_site_option($option, $value) || get_site_option($option, null) === $value;
    }
}
