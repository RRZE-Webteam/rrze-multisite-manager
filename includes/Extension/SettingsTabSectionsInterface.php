<?php

namespace RRZE\MultisiteManager\Extension;

defined('ABSPATH') || exit;

/**
 * Optional addition to SettingsTabInterface (interface 1.1.0): a settings tab
 * of a subplugin with sections, drawn by the MSM as sub tabs like those of
 * the monitoring settings. The MSM chooses the section from the request
 * (query parameter Config::EXTENSION_SECTION_PARAM, on saving the hidden
 * field of the same name) and calls setSection() before renderFields(),
 * renderAdditional() and save().
 */
interface SettingsTabSectionsInterface {
    /**
     * Sections in display order: slug => title (translated). Slugs follow
     * Config::EXTENSION_ID_PATTERN. The first section is shown when the
     * request names none or an unknown one.
     *
     * @return array<string, string>
     */
    public function getSections(): array;

    /** Section the following calls refer to; always one of getSections(). */
    public function setSection(string $section): void;
}
