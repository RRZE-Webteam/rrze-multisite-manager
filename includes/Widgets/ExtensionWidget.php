<?php

namespace RRZE\MultisiteManager\Widgets;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\Extension\WidgetInterface;
use RRZE\MultisiteManager\LoggingService;
use RRZE\MultisiteManager\Plugin;

defined('ABSPATH') || exit;

/**
 * Shows a widget of a subplugin (Extension\WidgetInterface) in the MSM
 * frame. Errors of the subplugin end in a notice in the widget, not in a
 * broken dashboard.
 */
class ExtensionWidget extends Widgets {
    protected WidgetInterface $extension;

    public function __construct(Plugin $plugin, Config $config, WidgetInterface $extension) {
        parent::__construct($plugin, $config);
        $this->extension = $extension;
    }

    public function getId(): string {
        return $this->extension->getId();
    }

    public function getTitle(): string {
        return $this->extension->getTitle();
    }

    public function getDescription(): string {
        return $this->extension->getDescription();
    }

    public function getAvailableWidths(): array {
        $widths = [];
        $width = '';

        foreach ($this->extension->getAvailableWidths() as $width) {
            if (is_string($width) && isset(Config::WIDGET_WIDTHS[$width]) && !in_array($width, $widths, true)) {
                $widths[] = $width;
            }
        }

        return $widths !== [] ? $widths : ['full'];
    }

    public function getDefaultWidth(): string {
        return $this->extension->getDefaultWidth();
    }

    protected function getTemplateName(): string {
        return 'extension-widget';
    }

    protected function getTemplateData(array $dashboardData): array {
        $content = '';

        try {
            $content = $this->extension->render();
        } catch (\Throwable $error) {
            LoggingService::error('RRZE-MSM: Extension widget failed', [
                'widget' => $this->getId(),
                'message' => $error->getMessage(),
            ]);

            return [
                'content' => '',
                'error_message' => __('This widget could not be displayed. Details are in the error log.', 'rrze-multisite-manager'),
            ];
        }

        return [
            'content' => $content,
            'error_message' => '',
        ];
    }
}
