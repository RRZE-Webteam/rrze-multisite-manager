<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

defined('ABSPATH') || exit;

/**
 * Cleanup categories of the storage analysis page in display order, with
 * the wording used by the overview, the filter links and the headings.
 * Badges describe the state of the files, never an action (the link or
 * heading already says what to do); the colour follows the risk. Badges
 * carry visible text, so the category never depends on colour alone.
 */
class CleanupCategories {
    public const ORDER = ['deletable', 'candidates', 'media-unused', 'variants', 'in-use', 'plugin-folders', 'used'];

    /**
     * @return array{filter: string, title: string, overview: string, description: string, badge: string, badge_type: string}
     */
    public static function get(string $category): array {
        $definitions = self::all();

        return $definitions[$category] ?? $definitions['deletable'];
    }

    /** @return array<string, array{filter: string, title: string, overview: string, description: string, badge: string, badge_type: string}> */
    public static function all(): array {
        return [
            'deletable' => [
                'filter' => __('No use found', 'rrze-multisite-manager'),
                'title' => __('No use found – review and delete if appropriate', 'rrze-multisite-manager'),
                'overview' => __('Files without media library entry and without detected use', 'rrze-multisite-manager'),
                'description' => __('These files have no media library entry, and the analysis found no use on this website.', 'rrze-multisite-manager'),
                'badge' => __('No use found', 'rrze-multisite-manager'),
                'badge_type' => 'danger',
            ],
            'candidates' => [
                'filter' => __('Not checked yet', 'rrze-multisite-manager'),
                'title' => __('Files without media library entry, not checked yet', 'rrze-multisite-manager'),
                'overview' => '',
                'description' => __('So far, only candidates have been collected. Start the reference check so that the use of these files is actually verified.', 'rrze-multisite-manager'),
                'badge' => __('Not checked yet', 'rrze-multisite-manager'),
                'badge_type' => 'warning',
            ],
            'media-unused' => [
                'filter' => __('Media library without use', 'rrze-multisite-manager'),
                'title' => __('Media library files without detected use', 'rrze-multisite-manager'),
                'overview' => __('Media library files without detected use', 'rrze-multisite-manager'),
                'description' => __('These files are in the media library, but the analysis found no use on this website. Review these files in the media library before deleting them; other sources may still use them.', 'rrze-multisite-manager'),
                'badge' => __('Use unclear', 'rrze-multisite-manager'),
                'badge_type' => 'warning',
            ],
            'variants' => [
                'filter' => __('Unused image sizes', 'rrze-multisite-manager'),
                'title' => __('Image sizes no longer used by the theme or plugins', 'rrze-multisite-manager'),
                'overview' => __('Image sizes no longer used', 'rrze-multisite-manager'),
                'description' => __('These image variants belong to image sizes that WordPress, the theme and the plugins no longer use. They are listed for information only.', 'rrze-multisite-manager'),
                'badge' => __('No use found', 'rrze-multisite-manager'),
                'badge_type' => 'neutral',
            ],
            'in-use' => [
                'filter' => __('Still in use', 'rrze-multisite-manager'),
                'title' => __('Still in use – do not delete', 'rrze-multisite-manager'),
                'overview' => '',
                'description' => __('These files have no media library entry, but the website still uses them.', 'rrze-multisite-manager'),
                'badge' => __('In use', 'rrze-multisite-manager'),
                'badge_type' => 'info',
            ],
            'plugin-folders' => [
                'filter' => __('Plugin folders', 'rrze-multisite-manager'),
                'title' => __('Folders managed by plugins', 'rrze-multisite-manager'),
                'overview' => __('Folders of inactive plugins', 'rrze-multisite-manager'),
                'description' => __('These folders belong to plugins that store their own files in the uploads directory. Their files are not listed as unused. A folder can be deleted with all its files once its plugin is no longer active on this website.', 'rrze-multisite-manager'),
                'badge' => __('Plugin inactive', 'rrze-multisite-manager'),
                'badge_type' => 'warning',
            ],
            'used' => [
                'filter' => __('Used media files', 'rrze-multisite-manager'),
                'title' => __('Registered in the media library and found through references', 'rrze-multisite-manager'),
                'overview' => '',
                'description' => __('These media library files were detected through references in content, blocks, templates, widgets, or inspected meta fields. These files were not inserted normally through the editor, but are referenced either through URLs, block attributes, widget options, or additional fields managed by themes or plugins. Even if the media library reports no connection, these files are still referenced by the website.', 'rrze-multisite-manager'),
                'badge' => __('Diagnosis', 'rrze-multisite-manager'),
                'badge_type' => 'neutral',
            ],
        ];
    }

    /** Badge markup with visible text. */
    public static function renderBadge(string $category): string {
        $definition = self::get($category);

        return '<span class="rrze-msm-badge rrze-msm-badge-' . esc_attr($definition['badge_type']) . '">' . esc_html($definition['badge']) . '</span>';
    }
}
