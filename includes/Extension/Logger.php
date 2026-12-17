<?php

namespace RRZE\MultisiteManager\Extension;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\LoggingService;

defined('ABSPATH') || exit;

/**
 * Logging of a subplugin through the MSM (rrze-log actions). Every entry gets
 * the context field "plugin" with the slug given to Api::getLogger(); info()
 * and debug() follow the logging options of the MSM.
 */
final class Logger {
    private Config $config;
    private string $pluginSlug;

    public function __construct(Config $config, string $pluginSlug) {
        $this->config = $config;
        $this->pluginSlug = sanitize_key($pluginSlug) !== '' ? sanitize_key($pluginSlug) : 'unknown';
    }

    public function getPluginSlug(): string {
        return $this->pluginSlug;
    }

    /** Only if info logging is enabled in the MSM settings. */
    public function info(string $message, array $context = []): void {
        LoggingService::info($this->config, $message, $this->withOrigin($context));
    }

    /** Only if info logging and fine-grained debugging are enabled. */
    public function debug(string $message, array $context = []): void {
        LoggingService::debug($this->config, $message, $this->withOrigin($context));
    }

    public function warning(string $message, array $context = []): void {
        LoggingService::warning($message, $this->withOrigin($context));
    }

    public function error(string $message, array $context = []): void {
        LoggingService::error($message, $this->withOrigin($context));
    }

    /** Always to the info channel, independent of the logging options. */
    public function audit(string $message, array $context = []): void {
        LoggingService::audit($message, $this->withOrigin($context));
    }

    private function withOrigin(array $context): array {
        $context['plugin'] = $this->pluginSlug;

        return $context;
    }
}
