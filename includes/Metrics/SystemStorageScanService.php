<?php

namespace RRZE\MultisiteManager\Metrics;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\LoggingService;
use RRZE\MultisiteManager\Support\AtomicLock;
use RRZE\MultisiteManager\Support\WorkerBudget;

defined('ABSPATH') || exit;

/**
 * Measures the storage taken by the WordPress installation itself, split into
 * core, plugins, themes, logs and other wp-content files. Upload directories
 * are skipped: their size is the sum of the per-website values that the
 * dashboard metric run records anyway (SiteSpaceUsageService).
 *
 * The scan starts after each completed dashboard metric run and walks the
 * directories in steps of at most STEP_SECONDS. The list of directories still
 * to visit is stored, so an interrupted step continues where it stopped.
 * Symbolic links are not followed.
 */
class SystemStorageScanService {
    public const HOOK = 'rrze_msm_scan_system_storage';
    public const STATE_OPTION = 'rrze_msm_system_storage_scan_state';
    public const RESULT_OPTION = 'rrze_msm_system_storage_usage';
    public const CATEGORIES = ['core', 'plugins', 'themes', 'logs', 'content_other'];
    protected const LOCK_KEY = 'system_storage_scan';
    protected const FORMAT_VERSION = 1;
    // Timing values are in Config::SYSTEM_STORAGE_SCAN.

    protected ?Config $config;

    public function __construct(?Config $config = null) {
        $this->config = $config;
    }

    public function register(): void {
        add_action(self::HOOK, [$this, 'handleScheduledScan']);
    }

    /**
     * Queues a scan unless one is already queued. Called after a completed
     * dashboard metric run, in the context of the central network site.
     */
    public function requestScan(): void {
        $next = wp_next_scheduled(self::HOOK);

        if ($next) {
            $this->logInfo('RRZE-MSM: Systemspeicher-Messung bereits eingeplant', ['scheduled_at' => gmdate('c', (int)$next)]);
            return;
        }

        $scheduled = wp_schedule_single_event(time() + (int)Config::SYSTEM_STORAGE_SCAN['start_delay_seconds'], self::HOOK);
        $this->logInfo('RRZE-MSM: Systemspeicher-Messung eingeplant', [
            'success' => $scheduled !== false,
            'scheduled_at' => gmdate('c', time() + (int)Config::SYSTEM_STORAGE_SCAN['start_delay_seconds']),
            'site_id' => get_current_blog_id(),
        ]);
    }

    /**
     * Queues the first measurement when there is neither a result nor a
     * running or queued scan, e.g. after an update during a metric run that
     * had already started. Only schedules a Cron event; it does not scan.
     */
    public function ensureFirstScan(): void {
        $result = get_site_option(self::RESULT_OPTION, []);

        if ((is_array($result) && $result !== []) || get_site_option(self::STATE_OPTION, []) !== [] || wp_next_scheduled(self::HOOK)) {
            return;
        }

        $this->logInfo('RRZE-MSM: Systemspeicher-Messung ohne Ergebnis, erste Messung wird eingeplant');
        $this->requestScan();
    }

    public function handleScheduledScan(): void {
        $budget = new WorkerBudget();
        $token = '';

        if (!$budget->acquire()) {
            $this->logInfo('RRZE-MSM: Systemspeicher-Messung wartet auf freien Worker', ['retry_in_seconds' => (int)Config::SYSTEM_STORAGE_SCAN['busy_retry_seconds']]);
            $this->scheduleContinuation((int)Config::SYSTEM_STORAGE_SCAN['busy_retry_seconds']);
            return;
        }

        try {
            $token = AtomicLock::acquire(self::LOCK_KEY);

            if ($token === '') {
                // Another request is scanning; it schedules its own continuation.
                $this->logInfo('RRZE-MSM: Systemspeicher-Messung übersprungen, läuft bereits');
                return;
            }

            $stored = get_site_option(self::STATE_OPTION, []);
            $isContinuation = $this->isUsableState(is_array($stored) ? $stored : []);
            $state = $isContinuation ? $stored : $this->createInitialState($this->getLayout());

            if (!$isContinuation) {
                $this->logInfo('RRZE-MSM: Systemspeicher-Messung gestartet', [
                    'roots' => array_column((array)($state['layout']['roots'] ?? []), 0),
                    'skip' => (array)($state['layout']['skip'] ?? []),
                    'discarded_state' => is_array($stored) && $stored !== [],
                ]);
            }

            $stepStartedAt = microtime(true);
            $state = $this->step($state, (float)Config::SYSTEM_STORAGE_SCAN['step_seconds']);
            $stepContext = [
                'step_seconds' => round(microtime(true) - $stepStartedAt, 2),
                'active_seconds' => round((float)($state['active_seconds'] ?? 0.0), 2),
                'files' => (int)($state['file_count'] ?? 0),
                'remaining_directories' => count((array)($state['stack'] ?? [])),
            ];

            if (!empty($state['complete'])) {
                $result = $this->buildResult($state);
                update_site_option(self::RESULT_OPTION, $result);
                delete_site_option(self::STATE_OPTION);
                $this->logInfo('RRZE-MSM: Systemspeicher-Messung vollständig beendet', array_merge($stepContext, [
                    'success' => true,
                    'elapsed_seconds' => max(0, (int)$result['generated_at'] - (int)$result['started_at']),
                    'unreadable' => (int)$result['unreadable_count'],
                    'totals_bytes' => (array)$result['totals'],
                ]));
                return;
            }

            update_site_option(self::STATE_OPTION, $state);
            $this->scheduleContinuation((int)Config::SYSTEM_STORAGE_SCAN['continuation_delay_seconds']);
            $this->logInfo('RRZE-MSM: Systemspeicher-Messung Schritt beendet', $stepContext);
        } catch (\Throwable $exception) {
            // No continuation: a repeating error would otherwise loop every
            // few seconds. The next metric run requests a new measurement.
            LoggingService::error('RRZE-MSM: Fehler bei der Systemspeicher-Messung', ['message' => $exception->getMessage()]);
        } finally {
            if ($token !== '') {
                AtomicLock::release(self::LOCK_KEY, $token);
            }

            $budget->release();
        }
    }

    /**
     * The last complete measurement plus the size and free space of the
     * storage volume that holds the WordPress installation. Shaping this into
     * chart rows is the job of SystemStorageUsageWidget.
     *
     * @return array<string, mixed>
     */
    public function getUsage(): array {
        $result = get_site_option(self::RESULT_OPTION, []);
        $result = is_array($result) && (int)($result['format'] ?? 0) === self::FORMAT_VERSION ? $result : [];
        $rootPath = $this->getInstallationPath();
        $uploadsPath = $this->getUploadsBasePath();
        $volume = self::getVolumeCapacity($rootPath);

        return [
            'result' => $result,
            'is_running' => get_site_option(self::STATE_OPTION, []) !== [],
            'volume_total_bytes' => $volume['total'],
            'volume_free_bytes' => $volume['free'],
            'uploads_on_same_volume' => $this->isSameVolume($rootPath, $uploadsPath),
        ];
    }

    /**
     * Size and free space of the file system that holds $path, or null where
     * PHP cannot determine them (function disabled, open_basedir, remote file
     * systems that do not report a size). A path that does not exist yet is
     * resolved to its nearest existing parent, which is on the same volume.
     *
     * @return array{total: ?int, free: ?int}
     */
    public static function getVolumeCapacity(string $path): array {
        $path = self::resolveExistingPath($path);
        $total = false;
        $free = false;

        if ($path === '') {
            return ['total' => null, 'free' => null];
        }

        if (function_exists('disk_total_space')) {
            // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir or hosting policy may refuse the call with a warning; the value is then shown as unavailable.
            $total = @disk_total_space($path);
        }

        if (function_exists('disk_free_space')) {
            // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- open_basedir or hosting policy may refuse the call with a warning; the value is then shown as unavailable.
            $free = @disk_free_space($path);
        }

        return [
            'total' => is_numeric($total) && (float)$total > 0 ? (int)$total : null,
            'free' => is_numeric($free) && (float)$free >= 0 ? (int)$free : null,
        ];
    }

    /**
     * Directories to scan and how they are classified. Every directory takes
     * the category of its parent unless it is listed in "categories"; listed
     * "skip" directories (uploads) are not entered.
     *
     * @return array{roots: array<int, array{0: string, 1: string}>, categories: array<string, string>, skip: array<int, string>, log_files: array<int, string>, debug_log: string}
     */
    protected function getLayout(): array {
        $contentDir = defined('WP_CONTENT_DIR') ? self::normalizePath((string)WP_CONTENT_DIR) : '';
        $categories = [];
        $skip = [];
        $roots = [];
        $patterns = Config::SYSTEM_STORAGE_LOG_PATTERNS;

        if ($contentDir !== '') {
            $categories[$contentDir] = 'content_other';

            foreach ((array)($patterns['directories'] ?? []) as $directory) {
                $categories[self::normalizePath($contentDir . '/' . ltrim((string)$directory, '/'))] = 'logs';
            }

            $skip[] = self::normalizePath($contentDir . '/blogs.dir');
        }

        if (defined('WP_PLUGIN_DIR')) {
            $categories[self::normalizePath((string)WP_PLUGIN_DIR)] = 'plugins';
        }

        if (defined('WPMU_PLUGIN_DIR')) {
            $categories[self::normalizePath((string)WPMU_PLUGIN_DIR)] = 'content_other';
        }

        foreach ($this->getThemeDirectories() as $themeDirectory) {
            $categories[$themeDirectory] = 'themes';
        }

        $uploadsPath = $this->getUploadsBasePath();

        if ($uploadsPath !== '') {
            $skip[] = $uploadsPath;
        }

        $roots[] = [$this->getInstallationPath(), 'core'];

        // Directories outside the installation directory (e.g. a relocated
        // wp-content) become roots of their own.
        foreach ($categories as $path => $category) {
            if (!$this->isInsideAny($path, array_column($roots, 0)) && !$this->isInsideAny($path, array_keys($categories), $path)) {
                $roots[] = [$path, $category];
            }
        }

        return [
            'roots' => $roots,
            'categories' => $categories,
            'skip' => array_values(array_unique(array_filter($skip))),
            'log_files' => array_values(array_map('strval', (array)($patterns['files'] ?? []))),
            'debug_log' => $this->getDebugLogPath(),
        ];
    }

    /** @param array<string, mixed> $layout @return array<string, mixed> */
    protected function createInitialState(array $layout): array {
        $stack = [];

        foreach ((array)($layout['roots'] ?? []) as $root) {
            // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- system paths may lie outside open_basedir or vanish during the scan; failures are counted as unreadable or treated as unavailable.
            if (is_array($root) && (string)($root[0] ?? '') !== '' && @is_dir((string)$root[0])) {
                $stack[] = [(string)$root[0], (string)($root[1] ?? 'core')];
            }
        }

        return [
            'format' => self::FORMAT_VERSION,
            'started_at' => time(),
            'active_seconds' => 0.0,
            'layout' => $layout,
            'stack' => $stack,
            'totals' => array_fill_keys(self::CATEGORIES, 0),
            'file_count' => 0,
            'unreadable_count' => 0,
            'complete' => false,
        ];
    }

    /** @param array<string, mixed> $state */
    protected function isUsableState(array $state): bool {
        return (int)($state['format'] ?? 0) === self::FORMAT_VERSION
            && is_array($state['stack'] ?? null)
            && is_array($state['layout'] ?? null)
            && (time() - (int)($state['started_at'] ?? 0)) < (int)Config::SYSTEM_STORAGE_SCAN['stale_state_seconds'];
    }

    /**
     * Visits directories until the stack is empty or the time budget is used
     * up. The check runs after each directory, so one very large directory
     * can exceed the budget by the time it takes to list it.
     *
     * @param array<string, mixed> $state
     * @return array<string, mixed>
     */
    public function step(array $state, float $budgetSeconds): array {
        $startedAt = microtime(true);
        $layout = (array)($state['layout'] ?? []);
        $categories = (array)($layout['categories'] ?? []);
        $skip = array_flip((array)($layout['skip'] ?? []));
        $logFiles = (array)($layout['log_files'] ?? []);
        $stack = (array)($state['stack'] ?? []);
        $totals = array_merge(array_fill_keys(self::CATEGORIES, 0), (array)($state['totals'] ?? []));
        $fileCount = (int)($state['file_count'] ?? 0);
        $unreadable = (int)($state['unreadable_count'] ?? 0);

        while ($stack !== [] && (microtime(true) - $startedAt) < $budgetSeconds) {
            [$directory, $category] = array_pop($stack);
            // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- system paths may lie outside open_basedir or vanish during the scan; failures are counted as unreadable or treated as unavailable.
            $entries = @scandir((string)$directory);

            if ($entries === false) {
                $unreadable++;
                continue;
            }

            foreach ($entries as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }

                $path = $directory . '/' . $entry;

                // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- system paths may lie outside open_basedir or vanish during the scan; failures are counted as unreadable or treated as unavailable.
                if (@is_link($path)) {
                    continue;
                }

                // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- system paths may lie outside open_basedir or vanish during the scan; failures are counted as unreadable or treated as unavailable.
                if (@is_dir($path)) {
                    if (!isset($skip[$path])) {
                        $stack[] = [$path, (string)($categories[$path] ?? $category)];
                    }

                    continue;
                }

                // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- system paths may lie outside open_basedir or vanish during the scan; failures are counted as unreadable or treated as unavailable.
                $size = @filesize($path);

                if ($size === false) {
                    $unreadable++;
                    continue;
                }

                $fileCategory = ($category !== 'logs' && $this->isLogFile((string)$entry, $logFiles)) ? 'logs' : (string)$category;
                $totals[$fileCategory] = (int)($totals[$fileCategory] ?? 0) + max(0, (int)$size);
                $fileCount++;
            }
        }

        $state['stack'] = $stack;
        $state['totals'] = $totals;
        $state['file_count'] = $fileCount;
        $state['unreadable_count'] = $unreadable;
        $state['active_seconds'] = (float)($state['active_seconds'] ?? 0.0) + (microtime(true) - $startedAt);
        $state['complete'] = $stack === [];

        if ($state['complete']) {
            $state['totals']['logs'] += $this->getExternalDebugLogSize($layout);
        }

        return $state;
    }

    /** @param array<string, mixed> $state @return array<string, mixed> */
    protected function buildResult(array $state): array {
        return [
            'format' => self::FORMAT_VERSION,
            'generated_at' => time(),
            'started_at' => (int)($state['started_at'] ?? 0),
            'active_seconds' => round((float)($state['active_seconds'] ?? 0.0), 1),
            'totals' => array_map('intval', array_merge(array_fill_keys(self::CATEGORIES, 0), (array)($state['totals'] ?? []))),
            'file_count' => (int)($state['file_count'] ?? 0),
            'unreadable_count' => (int)($state['unreadable_count'] ?? 0),
        ];
    }

    /** @param array<int, string> $patterns */
    protected function isLogFile(string $name, array $patterns): bool {
        $name = strtolower($name);

        foreach ($patterns as $pattern) {
            if (fnmatch(strtolower($pattern), $name)) {
                return true;
            }
        }

        return false;
    }

    /**
     * WP_DEBUG_LOG may point to a file outside the scanned directories; it
     * is added separately. A file inside them was already counted.
     *
     * @param array<string, mixed> $layout
     */
    protected function getExternalDebugLogSize(array $layout): int {
        $path = (string)($layout['debug_log'] ?? '');
        $scanned = array_column((array)($layout['roots'] ?? []), 0);
        $size = false;

        if ($path === '' || ($this->isInsideAny($path, $scanned) && !$this->isInsideAny($path, (array)($layout['skip'] ?? [])))) {
            return 0;
        }

        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- system paths may lie outside open_basedir or vanish during the scan; failures are counted as unreadable or treated as unavailable.
        if (@is_file($path) && !@is_link($path)) {
            // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- system paths may lie outside open_basedir or vanish during the scan; failures are counted as unreadable or treated as unavailable.
            $size = @filesize($path);
        }

        return $size === false ? 0 : max(0, (int)$size);
    }

    protected function getDebugLogPath(): string {
        if (!defined('WP_DEBUG_LOG') || !WP_DEBUG_LOG) {
            return '';
        }

        if (is_string(WP_DEBUG_LOG) && !in_array(strtolower(WP_DEBUG_LOG), ['true', '1'], true)) {
            return self::normalizePath(WP_DEBUG_LOG);
        }

        return defined('WP_CONTENT_DIR') ? self::normalizePath(WP_CONTENT_DIR . '/debug.log') : '';
    }

    /** @return array<int, string> */
    protected function getThemeDirectories(): array {
        global $wp_theme_directories;
        $directories = [];

        foreach ((array)$wp_theme_directories as $directory) {
            if (is_string($directory) && $directory !== '') {
                $directories[] = self::normalizePath($directory);
            }
        }

        if ($directories === [] && function_exists('get_theme_root')) {
            $directories[] = self::normalizePath((string)get_theme_root());
        }

        return array_values(array_unique(array_filter($directories)));
    }

    /** Base upload directory of the network (main site); websites lie below it. */
    protected function getUploadsBasePath(): string {
        $uploads = [];

        if (function_exists('switch_to_blog') && function_exists('get_main_site_id') && is_multisite()) {
            $mainSiteId = (int)get_main_site_id();
            $switched = $mainSiteId > 0 && $mainSiteId !== get_current_blog_id();

            if ($switched) {
                switch_to_blog($mainSiteId);
            }

            try {
                $uploads = wp_upload_dir(null, false);
            } finally {
                if ($switched) {
                    restore_current_blog();
                }
            }
        } elseif (function_exists('wp_upload_dir')) {
            $uploads = wp_upload_dir(null, false);
        }

        return is_array($uploads) ? self::normalizePath((string)($uploads['basedir'] ?? '')) : '';
    }

    protected function getInstallationPath(): string {
        return self::normalizePath(ABSPATH);
    }

    protected function isSameVolume(string $left, string $right): ?bool {
        $left = self::resolveExistingPath($left);
        $right = self::resolveExistingPath($right);

        if ($left === '' || $right === '') {
            return null;
        }

        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- system paths may lie outside open_basedir or vanish during the scan; failures are counted as unreadable or treated as unavailable.
        $leftStat = @stat($left);
        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- system paths may lie outside open_basedir or vanish during the scan; failures are counted as unreadable or treated as unavailable.
        $rightStat = @stat($right);

        if (!is_array($leftStat) || !is_array($rightStat)) {
            return null;
        }

        return (int)$leftStat['dev'] === (int)$rightStat['dev'];
    }

    /** @param array<int, string> $parents */
    protected function isInsideAny(string $path, array $parents, string $except = ''): bool {
        foreach ($parents as $parent) {
            $parent = (string)$parent;

            if ($parent === '' || $parent === $except) {
                continue;
            }

            if ($path === $parent || str_starts_with($path, rtrim($parent, '/') . '/')) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $context */
    protected function logInfo(string $message, array $context = []): void {
        if ($this->config !== null) {
            LoggingService::info($this->config, $message, $context);
        }
    }

    protected function scheduleContinuation(int $delay): void {
        if (wp_next_scheduled(self::HOOK)) {
            return;
        }

        wp_schedule_single_event(time() + max(5, $delay), self::HOOK);
    }

    protected static function resolveExistingPath(string $path): string {
        $path = self::normalizePath($path);

        // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- system paths may lie outside open_basedir or vanish during the scan; failures are counted as unreadable or treated as unavailable.
        while ($path !== '' && !@is_dir($path)) {
            $parent = dirname($path);

            if ($parent === $path) {
                return '';
            }

            $path = $parent;
        }

        return $path;
    }

    protected static function normalizePath(string $path): string {
        $path = str_replace('\\', '/', trim($path));

        return $path === '/' ? '/' : rtrim($path, '/');
    }
}
