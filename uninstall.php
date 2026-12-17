<?php

/**
 * Removes the central plugin data only when WordPress deletes the plugin;
 * normal deactivation keeps it. What is removed and what is deliberately
 * kept is described in includes/Uninstaller.php and doc/runtime-state.md.
 */

defined('WP_UNINSTALL_PLUGIN') || exit;

require_once __DIR__ . '/includes/Config.php';
require_once __DIR__ . '/includes/LoggingService.php';
require_once __DIR__ . '/includes/Uninstaller.php';

global $wpdb;

(new RRZE\MultisiteManager\Uninstaller($wpdb))->run();
