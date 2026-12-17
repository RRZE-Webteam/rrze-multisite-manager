<?php

namespace RRZE\MultisiteManager\Support;

defined('ABSPATH') || exit;

/**
 * Media type of a media library file as used by the storage analysis
 * (attachment_stats media_types): images, audio, video, spreadsheets or
 * documents.
 */
class MediaCategory {
    public static function fromMimeType(string $mimeType): string {
        $mimeType = strtolower(trim($mimeType));

        if (str_starts_with($mimeType, 'image/')) {
            return 'images';
        }

        if (str_starts_with($mimeType, 'audio/')) {
            return 'audio';
        }

        if (str_starts_with($mimeType, 'video/')) {
            return 'video';
        }

        if (
            $mimeType === 'text/csv'
            || str_contains($mimeType, 'spreadsheet')
            || str_contains($mimeType, 'excel')
            || str_contains($mimeType, 'opendocument.spreadsheet')
        ) {
            return 'spreadsheets';
        }

        return 'documents';
    }
}
