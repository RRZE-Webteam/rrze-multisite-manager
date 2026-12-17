<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

use RRZE\MultisiteManager\Config;

defined('ABSPATH') || exit;

/**
 * All permission checks of the local analysis pages (storage analysis and
 * shortcodes/blocks) in one place.
 *
 * Rights follow the object, not the role: files without a media library
 * entry have no owner and stay with administrators; media library entries
 * may be deleted by whoever may delete that attachment (delete_post).
 *
 * Editors (upload_files and edit_others_posts) get access while the network
 * setting "Editor access" is on (Config::isLocalAnalysisEditorAccessEnabled(),
 * default on since 15.12.2026). They see only the media library categories,
 * delete only attachments with delete_post and read the shortcode/block
 * analysis without actions. Authors get no access.
 */
class Permissions {
    /** Cleanup categories that only administrators of the website see. */
    protected const ADMIN_CATEGORIES = ['deletable', 'candidates', 'in-use', 'plugin-folders'];
    /** Cleanup categories that only super admins see (diagnosis). */
    protected const SUPER_ADMIN_CATEGORIES = ['used'];
    /**
     * Starting an analysis now. Granted by Dashboard::filterUserHasCap() to
     * super admins and the role "websupport"; other roles can receive it
     * with a role editor (SPEC: capabilities, not role names).
     */
    public const REQUEST_ANALYSIS_CAPABILITY = 'rrze_multisite_manager_request_analysis';

    protected Config $config;

    public function __construct(Config $config) {
        $this->config = $config;
    }

    public function isSuperAdmin(): bool {
        return is_super_admin();
    }

    /** Access to the central manager (network menu of the main site). */
    public function canAccessManager(): bool {
        return current_user_can((string)($this->config->getMenuSettings()['capability'] ?? 'rrze_multisite_manager_access'));
    }

    /** Administrator of the given website, checked on that website. */
    public function isLocalAdministrator(int $siteId): bool {
        return $siteId > 0
            && $siteId === get_current_blog_id()
            && current_user_can('manage_options');
    }

    public function isEditorAccessEnabled(): bool {
        return $this->config->isLocalAnalysisEditorAccessEnabled();
    }

    /** Editor of the given website while editor access is enabled. */
    public function isLocalEditor(int $siteId): bool {
        return $this->isEditorAccessEnabled()
            && $siteId > 0
            && $siteId === get_current_blog_id()
            && current_user_can('upload_files')
            && current_user_can('edit_others_posts');
    }

    /** Capability of the Tools menu entries on the websites. */
    public function getLocalMenuCapability(): string {
        return $this->isEditorAccessEnabled() ? 'upload_files' : 'manage_options';
    }

    public function canViewStorageAnalysis(int $siteId): bool {
        if ($this->canAccessManager()) {
            return true;
        }

        return ($this->isLocalAdministrator($siteId) && current_user_can('upload_files'))
            || $this->isLocalEditor($siteId);
    }

    public function canViewShortcodeBlockAnalysis(int $siteId): bool {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->isLocalAdministrator($siteId) || $this->isLocalEditor($siteId);
    }

    /** Deleting files without a media library entry and plugin folders. */
    public function canDeleteFiles(int $siteId): bool {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return $this->isLocalAdministrator($siteId) && current_user_can('upload_files');
    }

    /**
     * Deleting media library entries at all: whoever may delete files, and
     * editors. Each entry is checked again with canDeleteAttachment() and in
     * MetricsImplementationService (delete_post).
     */
    public function canDeleteAttachments(int $siteId): bool {
        return $this->canDeleteFiles($siteId) || $this->isLocalEditor($siteId);
    }

    /** Deleting one media library entry (checked on the current website). */
    public function canDeleteAttachment(int $attachmentId): bool {
        return $attachmentId > 0 && current_user_can('delete_post', $attachmentId);
    }

    /**
     * Whether the user sees a cleanup category: deletable, media-unused,
     * variants, in-use, plugin-folders, used.
     */
    public function canSeeCategory(string $category, int $siteId): bool {
        if (in_array($category, self::SUPER_ADMIN_CATEGORIES, true)) {
            return $this->isSuperAdmin();
        }

        if (in_array($category, self::ADMIN_CATEGORIES, true)) {
            return $this->isSuperAdmin() || $this->canAccessManager() || $this->isLocalAdministrator($siteId);
        }

        return $this->canViewStorageAnalysis($siteId);
    }

    /** Starting an analysis now (see REQUEST_ANALYSIS_CAPABILITY). */
    public function canRequestAnalysis(): bool {
        return current_user_can(self::REQUEST_ANALYSIS_CAPABILITY);
    }

    /** Upload paths, internal comparisons and the attachment ID lookup. */
    public function canSeeDiagnosis(): bool {
        return $this->isSuperAdmin();
    }
}
