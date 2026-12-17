<?php

namespace RRZE\MultisiteManager\Extension;

defined('ABSPATH') || exit;

/**
 * Tab of a subplugin on the MSM settings page, registered with the filter
 * "rrze_msm_extension_settings_tabs". The MSM draws the tab, the form with
 * nonce and save button, checks the permission (super admin) and the nonce
 * on saving and calls save(). The subplugin stores its settings itself.
 */
interface SettingsTabInterface {
    /** Tab slug, Config::EXTENSION_ID_PATTERN; should start with the plugin prefix. */
    public function getSlug(): string;

    /** Tab title, translated. */
    public function getTitle(): string;

    /**
     * Form fields as HTML, escaped by the subplugin. Field names must be
     * "<slug>[...]"; save() receives that array. "" for a tab without form.
     */
    public function renderFields(): string;

    /**
     * Saves the submitted fields. $input is the unslashed, not yet sanitized
     * array "<slug>[...]" of the request; sanitize every value. Return false
     * if the input was rejected; the MSM then shows an error notice.
     */
    public function save(array $input): bool;

    /**
     * Content below the form as HTML, e.g. lists with own action forms
     * (forms cannot be nested in the settings form). "" for none.
     */
    public function renderAdditional(): string;
}
