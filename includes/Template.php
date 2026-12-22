<?php

namespace RRZE\MultisiteManager;

defined('ABSPATH') || exit;

class Template {
    protected string $templateDir;
    protected Config $config;

    public function __construct(Config $config, string $templateDir) {
        $this->config = $config;
        $this->templateDir = rtrim($templateDir, '/') . '/';
    }

    public function render(string $templateName, array $templateData = [], ?object $context = null): string {
        $templatePath = $this->templateDir . $templateName . '.php';

        if (!file_exists($templatePath)) {
            LoggingService::error('MultisiteManager\\Template (render): Template file does not exist: ' . $templatePath);
            return '';
        }

        $renderer = function (string $templatePath, array $templateData): void {
            extract($templateData, EXTR_SKIP); // phpcs:ignore WordPress.PHP.DontExtract.extract_extract -- template variables; EXTR_SKIP keeps $templatePath and $this.
            include $templatePath;
        };

        if ($context !== null) {
            $renderer = $renderer->bindTo($context, get_class($context));
        }

        ob_start();
        $renderer($templatePath, $templateData);

        return (string)ob_get_clean();
    }

    /**
     * Prints a template. Templates escape every value where they print it;
     * they are checked by PHPCS without a file-wide exception, and markup
     * built elsewhere is released there line by line with its source.
     */
    public function output(string $templateName, array $templateData = [], ?object $context = null): void {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Output of a template; templates escape at output (see above).
        echo $this->render($templateName, $templateData, $context);
    }
}
