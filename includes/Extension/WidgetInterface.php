<?php

namespace RRZE\MultisiteManager\Extension;

defined('ABSPATH') || exit;

/**
 * Dashboard widget of a subplugin, registered with the filter
 * "rrze_msm_extension_widgets". The MSM draws frame, title, info panel and
 * width controls; the widget supplies only its content.
 */
interface WidgetInterface {
    /** Unique ID, Config::EXTENSION_ID_PATTERN; should start with the plugin prefix. */
    public function getId(): string;

    /** Title, translated. */
    public function getTitle(): string;

    /** Description in the info panel, translated; "" for none. */
    public function getDescription(): string;

    /**
     * Widths the widget can be shown in, widest first: "full", "half",
     * "third", "quarter". Unknown values are ignored.
     *
     * @return array<int, string>
     */
    public function getAvailableWidths(): array;

    /** Width without a choice of the view or the user. */
    public function getDefaultWidth(): string;

    /**
     * Content of the widget as HTML. The widget escapes every value itself;
     * the MSM inserts the markup unchanged.
     */
    public function render(): string;
}
