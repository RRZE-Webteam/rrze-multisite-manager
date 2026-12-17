<?php
/**
 * Regression for the "Next run" column of the storage analysis monitoring
 * while a shared batch runs: only the website in progress shows "Running",
 * queued websites show the current run, finished ones "Not yet set".
 * Waiting websites (queued in the batch or due and waiting for Cron) carry
 * a "Waiting" pill instead of "Ok"; phase cells show the end time and
 * name start and end in
 * their tooltip; transient wait
 * messages are hidden while a run is active.
 * Run: php tests/Standalone/storage-monitoring-next-run.php
 */
declare(strict_types=1);

// Standalone CLI code: no direct web access, never inside a WordPress request.
if (!defined('ABSPATH')) {
    if (PHP_SAPI !== 'cli') {
        exit;
    }
} else {
    throw new RuntimeException('Run this test in a separate PHP process, outside WordPress.');
}
define('ABSPATH', __DIR__ . '/');

function __($text, $domain = 'default') {
    return $text;
}

function esc_attr($text) {
    return (string)$text;
}

function esc_html($text) {
    return (string)$text;
}

function number_format_i18n($number) {
    return (string)$number;
}

function get_date_from_gmt($date, $format = 'Y-m-d H:i:s') {
    return gmdate($format, strtotime($date . ' UTC'));
}

spl_autoload_register(function (string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';
    if (str_starts_with($class, $prefix)) {
        $file = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require_once $file;
        }
    }
});

foreach (['MINUTE_IN_SECONDS' => 60, 'HOUR_IN_SECONDS' => 3600, 'DAY_IN_SECONDS' => 86400, 'WEEK_IN_SECONDS' => 604800, 'MONTH_IN_SECONDS' => 2592000, 'YEAR_IN_SECONDS' => 31536000] as $constant => $value) {
    if (!defined($constant)) {
        define($constant, $value);
    }
}
$GLOBALS['test_blog_options'] = [];
$GLOBALS['test_blog_writes'] = 0;

function get_blog_option($siteId, $name, $default = false) {
    return $GLOBALS['test_blog_options'][$siteId][$name] ?? $default;
}

function update_blog_option($siteId, $name, $value) {
    $GLOBALS['test_blog_writes']++;
    $GLOBALS['test_blog_options'][$siteId][$name] = $value;

    return true;
}

final class StatusReaderScheduler extends RRZE\MultisiteManager\StorageAnalysisSchedulerService {
    protected function getNextRecurringScheduledTimestamp(int $siteId): int {
        return 0;
    }
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output, not HTML.
        throw new RuntimeException($message);
    }
}

$settings = (new ReflectionClass(RRZE\MultisiteManager\Settings::class))->newInstanceWithoutConstructor();
$label = new ReflectionMethod($settings, 'getRunningBatchNextRunLabel');

check($label->invoke($settings, ['is_running' => true]) === 'Running', 'The website in progress must show "Running".');
check($label->invoke($settings, ['is_waiting_for_current_batch' => true]) === 'In this batch run', 'A queued website must show the current batch run.');
check($label->invoke($settings, []) === 'Not yet set', 'A website finished in the running batch must show "Not yet set".');

$pill = new ReflectionMethod($settings, 'renderScheduledJobStatusHtml');
$waitingPill = $pill->invoke($settings, ['is_waiting_for_current_batch' => true, 'next_run_timestamp' => time() + 3600, 'last_run' => '2026-12-14 19:00:00']);
check(str_contains($waitingPill, 'rrze-msm-badge-scheduled">Waiting<'), 'A waiting website must show a "Waiting" pill instead of "Ok".');
check(str_contains($pill->invoke($settings, ['next_run_timestamp' => time() + 3600, 'last_run' => '2026-12-14 19:00:00']), 'rrze-msm-badge-positive">Ok<'), 'A finished website keeps its "Ok" pill.');

$note = new ReflectionMethod($settings, 'getStorageMonitoringNote');
check($note->invoke($settings, ['is_running' => true, 'last_error' => 'The central storage-analysis lock is busy.']) === '', 'A transient wait message must not be shown while the run is active.');
check($note->invoke($settings, ['last_error' => 'Simulated failure']) === 'Simulated failure', 'The error of a run that is no longer active must stay visible.');

$duePill = $pill->invoke($settings, ['is_due' => true, 'next_run_timestamp' => time() - 60, 'last_run' => '2026-12-15 09:18:00']);
check(str_contains($duePill, 'rrze-msm-badge-scheduled">Waiting<'), 'A due run waiting for Cron must show a "Waiting" pill instead of "Ok".');
check(str_contains($pill->invoke($settings, ['is_due' => true, 'status_key' => 'error', 'next_run_timestamp' => time() - 60]), '>Error<'), 'An error stays visible on a due run.');

$phaseCell = new ReflectionMethod($settings, 'renderAnalysisPhaseCell');
$cell = $phaseCell->invoke($settings, ['metadata' => ['status' => 'complete', 'started_at' => '2026-12-15 10:46:00', 'finished_at' => '2026-12-15 10:50:00']], 'metadata', true);
check(str_contains($cell, 'title="Started: 15.12.2026 10:46 · Ended: 15.12.2026 10:50"') && str_contains($cell, '</span> 10:50</td>'), 'A completed phase cell shows its end time and names start and end in its tooltip.');
$runningCell = $phaseCell->invoke($settings, ['metadata' => ['status' => 'running', 'started_at' => '2026-12-15 10:46:00', 'finished_at' => '']], 'metadata', true);
check(str_contains($runningCell, 'title="Started: 15.12.2026 10:46"') && str_contains($runningCell, '</span> </td>'), 'A running phase shows no time, its start is in the tooltip.');

// Index progress below the status pill instead of in the phase cell; file count of the last analysis.
$progressNote = new ReflectionMethod($settings, 'getStorageIndexProgressNote');
$indexing = ['phases' => ['base' => ['status' => 'running']], 'base_progress' => ['attachment_index_last_id' => 22543, 'pending_index_buckets' => 194]];
check($progressNote->invoke($settings, $indexing) === 'Attachment ID 22543; 194 index segments pending', 'The index progress is a status note: ' . $progressNote->invoke($settings, $indexing));
check($progressNote->invoke($settings, ['phases' => ['base' => ['status' => 'complete']]] + $indexing) === '', 'A finished file index has no progress note.');
check($progressNote->invoke($settings, array_merge($indexing, ['base_progress' => ['attachment_index_complete' => true, 'attachment_index_last_id' => 5]])) === '', 'A complete attachment index has no progress note.');
$mediaCount = new ReflectionMethod($settings, 'getStorageMonitoringMediaCountLabel');
check($mediaCount->invoke($settings, ['media_count' => 812, 'total_files' => 1683]) === '812' && $mediaCount->invoke($settings, ['media_count' => 0]) === '0' && $mediaCount->invoke($settings, ['media_count' => null]) === '-' && $mediaCount->invoke($settings, []) === '-', 'The media column shows the counted media library entries or "-".');
check(!str_contains($phaseCell->invoke($settings, ['metadata' => ['status' => 'complete', 'started_at' => '2026-12-15 10:46:05', 'finished_at' => '2026-12-15 10:46:40']], 'metadata', true), 'title='), 'A phase that starts and ends in the same minute needs no tooltip.');

// The assignment stores the counted media entries in the run status, keeping the other fields.
$scheduler = (new ReflectionClass(RRZE\MultisiteManager\StorageAnalysisSchedulerService::class))->newInstanceWithoutConstructor();
$save = new ReflectionMethod($scheduler, 'saveAssignmentMediaCount');
$statusOption = (new ReflectionClassConstant(RRZE\MultisiteManager\StorageAnalysisSchedulerService::class, 'OPTION_STATUS'))->getValue();
$GLOBALS['test_blog_options'][42][$statusOption] = ['last_completed_at' => '2026-12-15 12:58:00'];
$save->invoke($scheduler, 42, 812);
check(($GLOBALS['test_blog_options'][42][$statusOption] ?? []) === ['last_completed_at' => '2026-12-15 12:58:00', 'assignment_media_count' => 812], 'The media count is stored in the run status without losing other fields.');
$writes = $GLOBALS['test_blog_writes'];
$save->invoke($scheduler, 42, 812);
check($GLOBALS['test_blog_writes'] === $writes, 'An unchanged media count is not written again.');
// Regression 1.4.15-51: getStatus() rebuilt the status from fixed keys and dropped the count, so the column stayed "-".
$statusReader = (new ReflectionClass(StatusReaderScheduler::class))->newInstanceWithoutConstructor();
check($statusReader->getStatus(42)['assignment_media_count'] === 812, 'getStatus() must pass the stored media count on to the monitoring row.');
check($statusReader->getStatus(43)['assignment_media_count'] === null, 'Without a stored media count getStatus() returns null.');

// Regression 1.4.15-47: the status-key block had slipped into this method and raised "Undefined variable".
set_error_handler(static function (int $severity, string $message): bool {
    // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- CLI test output, not HTML.
    throw new ErrorException($message, 0, $severity);
});
$progress = (new ReflectionMethod($scheduler, 'getScheduleInitializationProgress'))->invoke($scheduler, ['run_id' => 'r', 'site_ids' => [1, 2], 'processed' => 1, 'initialized' => 1], false);
restore_error_handler();
check($progress['processed'] === 1 && $progress['total'] === 2, 'The initialization progress is computed without warnings.');

echo "PASS: monitoring next-run label and waiting pill while a shared batch runs.\n";
