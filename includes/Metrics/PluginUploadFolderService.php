<?php

namespace RRZE\MultisiteManager\Metrics;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\LoggingService;

defined('ABSPATH') || exit;

/**
 * Folders that plugins create in the uploads directory of a website for
 * their own files (e.g. uploads/ws-form). The network setting assigns each
 * such first-level folder to one plugin directory (Config::getStoragePluginUploadFolders()).
 *
 * The storage analysis result is adjusted when it is shown: files in these
 * folders are removed from the lists of unused files and their counters, and
 * the folders are listed with their plugin instead. This works for results of
 * earlier runs, too. A folder may be deleted only while no edition of its plugin is
 * active on the website (site or network activation) or not installed.
 *
 * Protected folders (Config::STORAGE_PROTECTED_UPLOAD_FOLDERS, e.g.
 * uploads/_protected of rrze-ac) are different: they hold media library
 * attachments. They are only marked, and a warning is added while files are
 * there but their plugin is not active; nothing is filtered or deletable.
 */
class PluginUploadFolderService {
    protected Config $config;
    /** @var array<string, string>|null */
    protected ?array $folderMap = null;

    public function __construct(Config $config) {
        $this->config = $config;
    }

    /** @return array<string, string> folder => plugin directory (slug) */
    public function getFolderMap(): array {
        if ($this->folderMap === null) {
            $this->folderMap = $this->config->getStoragePluginUploadFolders();
        }

        return $this->folderMap;
    }

    /** First-level folder of a path relative to the uploads directory if it is a plugin folder. */
    public function getPluginFolder(string $relativePath): string {
        $path = ltrim(str_replace('\\', '/', $relativePath), '/');
        $first = str_contains($path, '/') ? (string)strstr($path, '/', true) : '';

        return ($first !== '' && isset($this->getFolderMap()[$first])) ? $first : '';
    }

    public function isPluginFolderPath(string $relativePath): bool {
        return $this->getPluginFolder($relativePath) !== '';
    }

    /**
     * Removes files in plugin folders from the lists of unused files and
     * lowers the counters of the cleanup section by the size of the folders;
     * adds "plugin_upload_folders" and marks plugin folders in the folder
     * table. Folders that no longer exist (deleted meanwhile) are left out.
     *
     * @param array<string, mixed> $analysis
     * @return array<string, mixed>
     */
    public function applyToAnalysis(int $siteId, array $analysis): array {
        $analysis = $this->applyProtectedFolders($siteId, $analysis);
        $map = $this->getFolderMap();
        $directories = is_array($analysis['top_level_directories'] ?? null) ? $analysis['top_level_directories'] : [];
        $state = $siteId > 0 ? $this->getFolderStates($siteId, $map) : [];
        $folderRows = [];
        $keptDirectories = [];
        $directory = [];
        $folder = '';
        $removedFiles = 0;
        $removedBytes = 0;
        $key = '';

        if ($map === [] || $analysis === []) {
            return $analysis;
        }

        foreach ($directories as $directory) {
            $folder = is_array($directory) ? (string)($directory['path'] ?? '') : '';

            if ($folder === '' || !isset($map[$folder])) {
                $keptDirectories[] = $directory;
                continue;
            }

            if (empty($state[$folder]['exists'])) {
                // Deleted after the analysis: no longer part of the result.
                continue;
            }

            $directory['plugin_label'] = (string)$state[$folder]['plugin_label'];
            $keptDirectories[] = $directory;
            $removedFiles += max(0, (int)($directory['file_count'] ?? 0));
            $removedBytes += max(0, (int)($directory['size_bytes'] ?? 0));
            $folderRows[] = [
                'folder' => $folder,
                'plugin_label' => (string)$state[$folder]['plugin_label'],
                'plugin_status' => (string)$state[$folder]['status'],
                'file_count' => max(0, (int)($directory['file_count'] ?? 0)),
                'size_bytes' => max(0, (int)($directory['size_bytes'] ?? 0)),
                'size_label' => size_format(max(0, (int)($directory['size_bytes'] ?? 0))),
                'deletable' => (string)$state[$folder]['status'] !== 'active',
            ];
        }

        $analysis['top_level_directories'] = $keptDirectories;
        $analysis['plugin_upload_folders'] = $folderRows;

        foreach (['largest_orphan_files', 'orphan_files_found_in_content', 'orphan_files_without_content_matches'] as $key) {
            if (is_array($analysis[$key] ?? null)) {
                $analysis[$key] = array_values(array_filter($analysis[$key], [$this, 'isOutsidePluginFolder']));
            }
        }

        // Files in plugin folders have no media library entry, so the scan
        // counted them as possibly orphaned. Lower the counters by the folder
        // totals; results that already exclude them are not lowered below 0.
        if ($removedFiles > 0 || $removedBytes > 0) {
            foreach ([['orphan_file_count', $removedFiles], ['combined_flagged_file_count', $removedFiles], ['orphan_total_bytes', $removedBytes], ['combined_flagged_total_bytes', $removedBytes]] as [$key, $amount]) {
                if (isset($analysis[$key])) {
                    $analysis[$key] = max(0, (int)$analysis[$key] - $amount);
                }
            }

            if (isset($analysis['combined_flagged_total_bytes'])) {
                $analysis['combined_flagged_total_label'] = size_format((int)$analysis['combined_flagged_total_bytes']);
            }

            if (isset($analysis['orphan_total_bytes'])) {
                $analysis['orphan_total_label'] = size_format((int)$analysis['orphan_total_bytes']);
            }
        }

        return $analysis;
    }

    /**
     * Marks protected folders in the folder table (protected_label), lists
     * them in "protected_upload_folders" with the state of their plugin and
     * adds a warning to "warnings" for each folder that contains files
     * while its plugin is not active on the website: the access protection
     * then may no longer apply. Counters and file lists stay unchanged,
     * because the files are media library attachments.
     *
     * @param array<string, mixed> $analysis
     * @return array<string, mixed>
     */
    public function applyProtectedFolders(int $siteId, array $analysis): array {
        $map = Config::STORAGE_PROTECTED_UPLOAD_FOLDERS;
        $directories = is_array($analysis['top_level_directories'] ?? null) ? $analysis['top_level_directories'] : [];
        $state = [];
        $rows = [];
        $index = 0;
        $directory = [];
        $folder = '';
        $fileCount = 0;

        if ($analysis === [] || $siteId <= 0 || $map === []) {
            return $analysis;
        }

        $state = $this->getFolderStates($siteId, $map);

        foreach ($directories as $index => $directory) {
            $folder = is_array($directory) ? (string)($directory['path'] ?? '') : '';

            if ($folder === '' || !isset($map[$folder]) || empty($state[$folder]['exists'])) {
                continue;
            }

            $fileCount = max(0, (int)($directory['file_count'] ?? 0));
            $directories[$index]['protected_label'] = (string)$state[$folder]['plugin_label'];
            $rows[] = [
                'folder' => $folder,
                'plugin_label' => (string)$state[$folder]['plugin_label'],
                'plugin_status' => (string)$state[$folder]['status'],
                'file_count' => $fileCount,
                'unprotected' => $fileCount > 0 && (string)$state[$folder]['status'] !== 'active',
            ];

            if ($fileCount > 0 && (string)$state[$folder]['status'] !== 'active') {
                $analysis['warnings'] = is_array($analysis['warnings'] ?? null) ? $analysis['warnings'] : [];
                $analysis['warnings'][] = [
                    'type' => 'warning',
                    'code' => 'protected_folder_plugin_inactive',
                    'message' => sprintf(
                        (string)$state[$folder]['status'] === 'missing'
                            /* translators: 1: folder name, 2: number of files, 3: plugin name. */
                            ? _n('The folder %1$s contains %2$s file protected by %3$s, but this plugin is not installed. The access protection may no longer apply; check whether the file can be opened without signing in.', 'The folder %1$s contains %2$s files protected by %3$s, but this plugin is not installed. The access protection may no longer apply; check whether the files can be opened without signing in.', $fileCount, 'rrze-multisite-manager')
                            /* translators: 1: folder name, 2: number of files, 3: plugin name. */
                            : _n('The folder %1$s contains %2$s file protected by %3$s, but this plugin is not active on this website. The access protection may no longer apply; check whether the file can be opened without signing in.', 'The folder %1$s contains %2$s files protected by %3$s, but this plugin is not active on this website. The access protection may no longer apply; check whether the files can be opened without signing in.', $fileCount, 'rrze-multisite-manager'),
                        $folder,
                        number_format_i18n($fileCount),
                        (string)$state[$folder]['plugin_label']
                    ),
                ];
            }
        }

        $analysis['top_level_directories'] = $directories;
        $analysis['protected_upload_folders'] = $rows;

        return $analysis;
    }

    /** @param mixed $row */
    public function isOutsidePluginFolder($row): bool {
        return !is_array($row) || !$this->isPluginFolderPath((string)($row['path'] ?? ''));
    }

    /**
     * Deletes a plugin folder with all files of a website, at most for the
     * configured time budget per request. Refused if the folder is not
     * assigned to a plugin, if one of its plugins is active on the website or
     * if the path leaves the uploads directory. Symbolic links are removed,
     * never followed.
     *
     * @return array{deleted: bool, complete: bool, files: int, bytes: int, message: string}
     */
    public function deleteFolder(int $siteId, string $folder): array {
        $result = ['deleted' => false, 'complete' => false, 'files' => 0, 'bytes' => 0, 'message' => ''];
        $state = [];

        if ($siteId <= 0 || !isset($this->getFolderMap()[$folder])) {
            $result['message'] = __('This folder is not assigned to a plugin.', 'rrze-multisite-manager');
            return $result;
        }

        $state = $this->getFolderStates($siteId, [$folder => (string)$this->getFolderMap()[$folder]]);

        if (empty($state[$folder]['exists'])) {
            $result['message'] = __('The folder no longer exists.', 'rrze-multisite-manager');
            return $result;
        }

        if ((string)$state[$folder]['status'] === 'active') {
            $result['message'] = __('The folder can only be deleted while its plugin is not active on this website.', 'rrze-multisite-manager');
            return $result;
        }

        $result = $this->deleteDirectory((string)$state[$folder]['path'], (string)$state[$folder]['base'], (float)Config::STORAGE_PLUGIN_UPLOAD_FOLDER_DELETE_SECONDS);

        LoggingService::info($this->config, 'RRZE-MSM: Plugin-Ordner im Upload-Verzeichnis gelöscht', [
            'site_id' => $siteId,
            'folder' => $folder,
            'complete' => $result['complete'],
            'files' => $result['files'],
            'bytes' => $result['bytes'],
        ]);

        return $result;
    }

    /**
     * Existence, path and plugin state of the given folders on a website.
     * status: "active" (an edition of the plugin of the folder is active on
     * the website or in the network), "inactive" (installed, not active) or
     * "missing" (no edition installed; deleting is allowed as well).
     *
     * @param array<string, string> $folders folder => plugin directory
     * @return array<string, array{exists: bool, path: string, base: string, status: string, plugin_label: string}>
     */
    protected function getFolderStates(int $siteId, array $folders): array {
        $states = [];
        $folder = '';
        $pluginSlug = '';
        $base = '';
        $uploads = [];
        $switched = false;
        $installed = [];

        $switched = function_exists('get_current_blog_id') && $siteId !== get_current_blog_id();

        if ($switched) {
            switch_to_blog($siteId);
        }

        try {
            $uploads = wp_get_upload_dir();
            $base = is_array($uploads) ? rtrim(wp_normalize_path((string)($uploads['basedir'] ?? '')), '/') : '';
            $installed = $this->getInstalledPlugins();

            foreach ($folders as $folder => $pluginSlug) {
                $states[(string)$folder] = $this->describeFolder((string)$folder, $base, $installed, (string)$pluginSlug);
            }
        } finally {
            if ($switched) {
                restore_current_blog();
            }
        }

        return $states;
    }

    /**
     * @param array<string, array{name: string, files: array<int, string>}> $installed
     * @return array{exists: bool, path: string, base: string, status: string, plugin_label: string}
     */
    protected function describeFolder(string $folder, string $base, array $installed, string $pluginSlug): array {
        $path = $base !== '' ? $base . '/' . $folder : '';
        $names = [];
        $status = 'missing';
        $slug = '';
        $file = '';

        foreach (array_keys($installed) as $slug) {
            if (!$this->matchesPluginSlug((string)$slug, $pluginSlug)) {
                continue;
            }

            $names[] = $installed[$slug]['name'];
            $status = $status === 'active' ? 'active' : 'inactive';

            foreach ($installed[$slug]['files'] as $file) {
                if (is_plugin_active($file)) {
                    $status = 'active';
                }
            }
        }

        return [
            'exists' => $path !== '' && is_dir($path) && !is_link($path),
            'path' => $path,
            'base' => $base,
            'status' => $status,
            'plugin_label' => $names !== []
                ? implode(', ', array_unique($names))
                : $pluginSlug,
        ];
    }

    /**
     * An installed plugin directory belongs to the assigned plugin if it is
     * the same or an edition of it: "ws-form" matches "ws-form" and
     * "ws-form-pro", "wpforms" matches "wpforms-lite". So a folder is
     * never deletable while any edition of its plugin is active.
     */
    public function matchesPluginSlug(string $installedSlug, string $assignedSlug): bool {
        return $assignedSlug !== '' && ($installedSlug === $assignedSlug || str_starts_with($installedSlug, $assignedSlug . '-'));
    }

    /** @return array<string, array{name: string, files: array<int, string>}> plugin directory => name and plugin files */
    protected function getInstalledPlugins(): array {
        $installed = [];
        $pluginFile = '';
        $pluginData = [];
        $slug = '';

        if (!function_exists('get_plugins') || !function_exists('is_plugin_active')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        foreach ((array)get_plugins() as $pluginFile => $pluginData) {
            $slug = str_contains((string)$pluginFile, '/') ? (string)strstr((string)$pluginFile, '/', true) : (string)$pluginFile;

            if (!isset($installed[$slug])) {
                $installed[$slug] = ['name' => (string)($pluginData['Name'] ?? $slug), 'files' => []];
            }

            $installed[$slug]['files'][] = (string)$pluginFile;
        }

        return $installed;
    }

    /**
     * Deletes $directory below $base, deepest entries first, until the time
     * budget is used up. Symbolic links are unlinked, not followed.
     *
     * @return array{deleted: bool, complete: bool, files: int, bytes: int, message: string}
     */
    protected function deleteDirectory(string $directory, string $base, float $budgetSeconds): array {
        $result = ['deleted' => false, 'complete' => false, 'files' => 0, 'bytes' => 0, 'message' => ''];
        $realBase = $base !== '' ? realpath($base) : false;
        $realDirectory = $directory !== '' ? realpath($directory) : false;
        $startedAt = microtime(true);
        $iterator = null;
        $entry = null;
        $path = '';
        $size = 0;

        if ($realBase === false || $realDirectory === false || !str_starts_with(wp_normalize_path($realDirectory), rtrim(wp_normalize_path($realBase), '/') . '/') || is_link($directory)) {
            $result['message'] = __('The folder path is invalid.', 'rrze-multisite-manager');
            return $result;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($realDirectory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $entry) {
            if ((microtime(true) - $startedAt) >= $budgetSeconds) {
                $result['deleted'] = $result['files'] > 0;
                $result['message'] = __('The folder is large; part of it was deleted. Run the deletion again to continue.', 'rrze-multisite-manager');
                return $result;
            }

            $path = (string)$entry->getPathname();

            if ($entry->isDir() && !$entry->isLink()) {
                @rmdir($path); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged -- background deletion inside a checked upload folder; WP_Filesystem may need credentials, a failure is counted below.
                continue;
            }

            // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- the file can disappear between listing and stat call; a failed call counts as 0.
            $size = $entry->isLink() ? 0 : (int)@filesize($path);

            if (@unlink($path)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged -- deletion inside a checked upload folder; the result counts deleted files.
                $result['files']++;
                $result['bytes'] += max(0, $size);
            }
        }

        $result['complete'] = @rmdir($realDirectory) || !is_dir($realDirectory); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.PHP.NoSilencedErrors.Discouraged -- background deletion inside a checked upload folder; WP_Filesystem may need credentials, a failure is counted below.
        $result['deleted'] = $result['complete'] || $result['files'] > 0;

        if (!$result['complete']) {
            $result['message'] = __('Some files in the folder could not be deleted.', 'rrze-multisite-manager');
        }

        return $result;
    }
}
