<?php
/**
 * Regression for the "Duration" column of the network process table.
 * While a run is active, the duration of the last completed run is shown and
 * marked as such; finished runs show their own duration.
 * Run: php tests/Standalone/process-duration.php
 */
declare(strict_types=1);

if (!defined('ABSPATH')) {
    if (PHP_SAPI !== 'cli') {
        exit;
    }
}

if (defined('ABSPATH')) {
    throw new RuntimeException('Run this test in a separate PHP process, outside WordPress.');
}
define('ABSPATH', __DIR__ . '/');
define('MINUTE_IN_SECONDS', 60);

spl_autoload_register('rrzeMsmProcessDurationAutoload');

function rrzeMsmProcessDurationAutoload(string $class): void {
    $prefix = 'RRZE\\MultisiteManager\\';

    if (str_starts_with($class, $prefix)) {
        $path = dirname(__DIR__, 2) . '/includes/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

        if (is_file($path)) {
            require_once $path;
        }
    }
}

function __($text, $domain = '') {
    return $text;
}

function _n($single, $plural, $number, $domain = '') {
    return $number === 1 ? $single : $plural;
}

function check(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, 'FAIL: ' . $message . "\n");
        exit(1);
    }
}

$settings = (new ReflectionClass(RRZE\MultisiteManager\Settings::class))->newInstanceWithoutConstructor();
$format = new ReflectionMethod($settings, 'formatNetworkProcessDuration');

check($format->invoke($settings, ['is_running' => true, 'last_duration_seconds' => 1500], false) === '25 min. (last run)', 'A running process must show the last completed duration.');
check($format->invoke($settings, ['is_running' => true, 'last_duration_seconds' => 0], false) === '-', 'Without a completed run, a running process shows "-".');
check($format->invoke($settings, ['is_running' => false, 'last_duration_seconds' => 1500], true) === '25 min.', 'A finished process shows its own duration without the marker.');
check($format->invoke($settings, ['is_running' => false, 'last_duration_seconds' => 1500], false) === '-', 'A process that never finished shows "-".');
check($format->invoke($settings, ['is_running' => true, 'last_duration_seconds' => 42], false) === '42 sec. (last run)', 'Short durations are shown in seconds.');

echo "PASS: process duration shows the last completed run while a run is active.\n";
