<?php

namespace RRZE\MultisiteManager\Filesystem;

defined('ABSPATH') || exit;

/**
 * Checks a path below the uploads directory before something is deleted
 * there (SPEC §19, §75): no symbolic link anywhere between the uploads
 * directory and the target, and the resolved path lies inside the resolved
 * uploads directory. The uploads directory itself may be a link (shared
 * storage); only the components below it are checked.
 *
 * The check runs immediately before deleting; a change between check and
 * deletion (race) is not prevented.
 */
class UploadPathGuard {
    /**
     * @param string $baseDir absolute uploads directory
     * @param string $relativePath path relative to it ('' checks the directory itself)
     */
    public function isSafe(string $baseDir, string $relativePath): bool {
        $realBase = $baseDir !== '' ? realpath($baseDir) : false;
        $relative = trim(wp_normalize_path($relativePath), '/');
        $current = rtrim(wp_normalize_path($baseDir), '/');
        $segment = '';
        $realTarget = false;

        if ($realBase === false) {
            return false;
        }

        if ($relative === '') {
            return true;
        }

        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return false;
            }

            $current .= '/' . $segment;

            if (is_link($current)) {
                return false;
            }
        }

        $realTarget = realpath($current);

        return $realTarget !== false
            && str_starts_with(wp_normalize_path($realTarget), rtrim(wp_normalize_path($realBase), '/') . '/');
    }
}
