<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Metrics\RuntimeDiagnosticsService;

defined('ABSPATH') || exit;

/**
 * Database server, answering host, replication and drop-in, and whether the
 * named locks of the worker coordination work. Formerly the section
 * "Database and locking" of the Environment page.
 */
class DatabaseConfigurationWidget extends SystemEnvironmentWidget {
    public function getId(): string {
        return 'database_configuration';
    }

    public function getTitle(): string {
        return __('Database configuration', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Database server, answering host, cluster and drop-in, and the check of the named locks used by the background processes.', 'rrze-multisite-manager');
    }

    protected function collectSections(): array {
        $dropins = [];
        $database = [];

        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $dropins = function_exists('get_dropins') ? get_dropins() : [];
        $database = (new RuntimeDiagnosticsService($this->config))->collectSection('database', is_array($dropins) ? $dropins : []);

        return [
            'sections' => [$database['section']],
            'warnings' => $database['warnings'],
            'links' => [],
        ];
    }
}
