<?php
/**
 * Regression: the dashboard (Dashboard::getWidgets) and the view management
 * (Settings) each build their own widget list. A widget missing in the
 * settings list cannot be assigned to a view (10.12.2026: the trend charts
 * were registered in the dashboard only). Compares the widget ids of both
 * lists in the source code.
 * Run: php tests/Standalone/widget-registries.php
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

function rrzeMsmWidgetIds(string $file): array {
    $source = (string)file_get_contents(dirname(__DIR__, 2) . '/' . $file);
    $ids = [];

    preg_match_all("/'([a-z_]+)'\s*=>\s*new\s+[A-Za-z]+Widget\s*\(/", $source, $matches);
    $ids = array_values(array_unique($matches[1]));
    sort($ids);

    return $ids;
}

$dashboard = rrzeMsmWidgetIds('includes/Dashboard.php');
$settings = rrzeMsmWidgetIds('includes/Settings.php');

if (count($dashboard) < 20 || $dashboard !== $settings) {
    fwrite(STDERR, 'FAIL: widget lists differ. Only dashboard: ' . implode(', ', array_diff($dashboard, $settings)) . '; only settings: ' . implode(', ', array_diff($settings, $dashboard)) . PHP_EOL);
    exit(1);
}

foreach (['website_status_history', 'storage_history'] as $id) {
    if (!in_array($id, $settings, true)) {
        fwrite(STDERR, "FAIL: $id missing in the view management.\n");
        exit(1);
    }
}

echo 'PASS: dashboard and view management list the same ' . count($dashboard) . " widgets.\n";
