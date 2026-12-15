<?php

namespace RRZE\MultisiteManager\Metrics;

defined('ABSPATH') || exit;

/**
 * Media library entries the current website uses as site icon or logo.
 * WordPress stores them as a bare attachment ID in an option or theme mod,
 * so the URL and ID patterns of the reference check cannot see them. Used by
 * the storage analysis and by the check immediately before deletion.
 *
 * A cropped site icon or logo is a separate attachment whose parent
 * (post_parent, shown as "Uploaded to" in the media library) is the original
 * image. The original is neither linked nor marked as icon or logo, but it is
 * the source of the crop, so it counts as used as well, along the whole chain
 * of parents (a crop of a crop).
 */
class SiteIdentityImageService {
    /** @return array<int, true> Attachment IDs used as site icon or logo. */
    public function getAttachmentIds(): array {
        $ids = [];
        $id = 0;

        // site_icon: site icon (Customizer, Settings → General).
        // site_logo: logo of block themes. custom_logo: logo of classic themes.
        foreach ([get_option('site_icon', 0), get_option('site_logo', 0), function_exists('get_theme_mod') ? get_theme_mod('custom_logo', 0) : 0] as $id) {
            if (is_numeric($id) && (int)$id > 0) {
                $ids[(int)$id] = true;
            }
        }

        foreach (array_keys($ids) as $id) {
            $this->addParentAttachments((int)$id, $ids);
        }

        return $ids;
    }

    /**
     * Adds the attachments a cropped image was made from. Stops at a parent
     * that is no attachment (a post the image was uploaded to) or that is
     * already known, which also ends a cyclic chain.
     *
     * @param array<int, true> $ids
     */
    protected function addParentAttachments(int $id, array &$ids): void {
        $parentId = (int)wp_get_post_parent_id($id);

        while ($parentId > 0 && !isset($ids[$parentId]) && get_post_type($parentId) === 'attachment') {
            $ids[$parentId] = true;
            $parentId = (int)wp_get_post_parent_id($parentId);
        }
    }

    public function isUsed(int $attachmentId): bool {
        return $attachmentId > 0 && isset($this->getAttachmentIds()[$attachmentId]);
    }
}
