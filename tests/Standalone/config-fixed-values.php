<?php
/**
 * Arbeitsanweisung 11: numeric limits, time limits and step sizes live in
 * Config.php. Outside Config, a class constant may hold a number only if it
 * is a format, schema or cache version, refers to a Config constant, or is
 * listed below as a structural count.
 * Run: php tests/Standalone/config-fixed-values.php
 */
declare(strict_types=1);

// Standalone CLI code: no direct web access, never inside a WordPress request.
if (!defined('ABSPATH')) {
    if (PHP_SAPI !== 'cli') {
        exit;
    }
} else {
    exit(1);
}

// Structural counts that follow from the code, not tunable values.
$allowed = [
    'includes/ProcessActivity/ProcessCapacity.php:BATCH_COUNT', // small, medium and large batch
];
$root = dirname(__DIR__, 2);
$found = [];
$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/includes', FilesystemIterator::SKIP_DOTS));

foreach ($files as $file) {
    $path = substr((string)$file, strlen($root) + 1);

    if (!str_ends_with($path, '.php') || $path === 'includes/Config.php') {
        continue;
    }

    preg_match_all('/^\s*(?:(?:public|protected|private)\s+)?const\s+([A-Z0-9_]+)\s*=\s*([^;]+);/m', (string)file_get_contents((string)$file), $matches, PREG_SET_ORDER);

    foreach ($matches as $match) {
        $name = $match[1];
        $value = trim($match[2]);

        // Numbers, arithmetic of numbers or WordPress time constants, and lists of numbers.
        if (preg_match('/^-?[0-9]/', $value) !== 1
            && preg_match('/^\[\s*-?[0-9][0-9.,\s-]*\]$/', $value) !== 1
            && preg_match('/_IN_SECONDS\b/', $value) !== 1
        ) {
            continue;
        }

        if (preg_match('/(VERSION|FORMAT)/', $name) === 1 || in_array($path . ':' . $name, $allowed, true)) {
            continue;
        }

        $found[] = $path . ':' . $name . ' = ' . $value;
    }
}

if ($found !== []) {
    fwrite(STDERR, "FAIL: numeric class constants outside Config.php:\n  " . implode("\n  ", $found) . PHP_EOL);
    exit(1);
}

echo "PASS: no numeric limits outside Config.php\n";
