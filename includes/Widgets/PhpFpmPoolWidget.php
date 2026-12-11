<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Metrics\RuntimeDiagnosticsService;

defined('ABSPATH') || exit;

/**
 * State of the PHP-FPM pool that serves this admin request: processes,
 * process limit, listen queue and slow requests. The external Cron script
 * runs in the CLI and is not part of this pool. Formerly the section
 * "PHP-FPM pool of the web server" of the Environment page.
 */
class PhpFpmPoolWidget extends SystemEnvironmentWidget {
    public function getId(): string {
        return 'php_fpm_pool';
    }

    public function getTitle(): string {
        return __('PHP-FPM pool', 'rrze-multisite-manager');
    }

    public function getDescription(): string {
        return __('Pool of the web server node that answers this request. Behind a load balancer, each reload may show another node.', 'rrze-multisite-manager');
    }

    protected function collectSections(): array {
        $fpm = (new RuntimeDiagnosticsService($this->config))->collectSection('fpm');

        return [
            'sections' => [$fpm['section']],
            'warnings' => $fpm['warnings'],
            'links' => [],
        ];
    }
}
