<?php

namespace RRZE\MultisiteManager\Metrics;

defined('ABSPATH') || exit;

/**
 * Creates a safe, filtered iterator for a site's uploads directory.
 */
class StorageUploadScannerService {

    public function isExcludedRelativePath(string $relativePath, array $excludedTopLevelDirectories): bool {
        $normalizedRelativePath = trim(str_replace('\\', '/', $relativePath), '/');

        if ($normalizedRelativePath === '' || empty($excludedTopLevelDirectories)) {
            return false;
        }

        $firstSegment = strtok($normalizedRelativePath, '/');

        return is_string($firstSegment)
            && $firstSegment !== ''
            && in_array($firstSegment, $excludedTopLevelDirectories, true);
    }
}
