<?php

namespace RRZE\MultisiteManager\Metrics;

defined('ABSPATH') || exit;

/**
 * Finds image files of a media library entry that wp_delete_attachment()
 * does not remove because they are not listed in _wp_attachment_metadata:
 * sizes of an earlier theme (<base>-<W>x<H>.<ext>), <base>-scaled and
 * <base>-rotated, additional WebP/AVIF formats and @2x variants. The pattern
 * is exact; whether a match belongs to another entry or is referenced is
 * decided by the caller.
 */
final class AttachmentLeftoverFiles {
    /** Extensions of image files WordPress or image plugins write next to the original. */
    private const IMAGE_EXTENSIONS = 'jpe?g|png|gif|webp|avif|heic|heif|bmp|tiff?';

    /**
     * File name of the original without extension: original_image if the
     * upload was scaled or rotated, otherwise the attached file without a
     * trailing -scaled or -rotated.
     *
     * @param array<string, mixed> $metadata
     */
    public function getBaseName(string $attachedPath, array $metadata): string {
        $file = is_string($metadata['original_image'] ?? null) && $metadata['original_image'] !== ''
            ? basename((string)$metadata['original_image'])
            : basename($attachedPath);
        $base = (string)pathinfo($file, PATHINFO_FILENAME);

        return (string)preg_replace('/-(scaled|rotated)$/', '', $base);
    }

    public function getPattern(string $baseName): string {
        return '/^' . preg_quote($baseName, '/') . '(-\d+x\d+|-scaled|-rotated)?(@2x)?\.(' . self::IMAGE_EXTENSIONS . ')$/i';
    }

    /**
     * Files in $absoluteDir that match the pattern of $baseName, as paths
     * relative to the uploads directory. Directories and links are left to
     * the caller's checks; only regular names are matched here.
     *
     * @return list<string>
     */
    public function findCandidates(string $absoluteDir, string $relativeDir, string $baseName): array {
        $candidates = [];
        $entries = [];
        $entry = '';
        $pattern = '';

        if ($baseName === '' || !is_dir($absoluteDir)) {
            return [];
        }

        $entries = scandir($absoluteDir);
        $pattern = $this->getPattern($baseName);

        foreach (is_array($entries) ? $entries : [] as $entry) {
            if ($entry === '.' || $entry === '..' || !preg_match($pattern, $entry) || is_dir($absoluteDir . '/' . $entry)) {
                continue;
            }

            $candidates[] = ($relativeDir !== '' ? $relativeDir . '/' : '') . $entry;
        }

        sort($candidates);

        return $candidates;
    }

    /**
     * Paths a media library entry owns: the attached file, the original
     * image and every size from its metadata.
     *
     * @param array<string, mixed> $metadata
     * @return array<string, true>
     */
    public function getOwnedPaths(string $attachedPath, array $metadata): array {
        $paths = [];
        $dir = dirname($attachedPath);
        $dir = ($dir === '.' || $dir === '/') ? '' : $dir . '/';
        $size = [];
        $file = '';

        if ($attachedPath !== '') {
            $paths[$attachedPath] = true;
        }

        if (is_string($metadata['original_image'] ?? null) && $metadata['original_image'] !== '') {
            $paths[$dir . basename((string)$metadata['original_image'])] = true;
        }

        foreach ((array)($metadata['sizes'] ?? []) as $size) {
            if (is_array($size) && is_string($size['file'] ?? null) && $size['file'] !== '') {
                $paths[$dir . basename((string)$size['file'])] = true;
            }
        }

        foreach ($this->getSourceFiles($metadata) as $file) {
            $paths[$dir . $file] = true;
        }

        return $paths;
    }

    /**
     * Additional formats some plugins (e.g. Modern Image Formats) list
     * under "sources" => [mime => ['file' => ...]], for the full image and
     * for each size. Used by the analysis index and the deletion check, so
     * both treat these files the same way.
     *
     * @param array<string, mixed> $metadata
     * @return list<string> file names
     */
    public function getSourceFiles(array $metadata): array {
        $files = [];
        $rows = [$metadata];
        $row = [];
        $source = [];

        foreach ((array)($metadata['sizes'] ?? []) as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        foreach ($rows as $row) {
            foreach ((array)($row['sources'] ?? []) as $source) {
                if (is_array($source) && is_string($source['file'] ?? null) && $source['file'] !== '') {
                    $files[] = basename((string)$source['file']);
                }
            }
        }

        return array_values(array_unique($files));
    }
}
