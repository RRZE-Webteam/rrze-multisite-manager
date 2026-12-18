<?php

namespace RRZE\MultisiteManager\Extension;

use RRZE\MultisiteManager\Config;
use RRZE\MultisiteManager\LoggingService;
use RRZE\MultisiteManager\Support\WidgetMarkup;

defined('ABSPATH') || exit;

/**
 * Internal: shows and saves the settings tabs of subplugins
 * (SettingsTabInterface) on the MSM settings page, with their sections as
 * sub tabs (SettingsTabSectionsInterface). Permission and nonce are checked
 * here, so a subplugin only renders fields and stores values.
 */
final class SettingsTabHandler {
    /** admin-post action of the settings form of extension tabs. */
    public const SAVE_ACTION = 'rrze_msm_extension_settings';
    /** Prefix of the nonce action; the tab slug is appended. */
    private const NONCE_PREFIX = 'rrze_msm_extension_settings_';

    private string $settingsSlug;

    public function __construct(string $settingsSlug) {
        $this->settingsSlug = $settingsSlug;
    }

    /** Address of a settings tab, optionally of one of its sections. Not escaped. */
    public static function url(string $settingsSlug, string $tab, string $section = ''): string {
        $args = ['page' => $settingsSlug, 'tab' => $tab];

        if ($section !== '') {
            $args[Config::EXTENSION_SECTION_PARAM] = $section;
        }

        return add_query_arg($args, admin_url('admin.php'));
    }

    public function render(SettingsTabInterface $tab): void {
        $slug = $tab->getSlug();
        $fields = '';
        $additional = '';
        $sections = [];
        $section = '';

        try {
            $sections = self::getSections($tab);
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only choice of the displayed section, checked against the sections of the tab.
            $section = self::chooseSection($sections, isset($_GET[Config::EXTENSION_SECTION_PARAM]) ? (string)wp_unslash($_GET[Config::EXTENSION_SECTION_PARAM]) : '');

            if ($section !== '') {
                $tab->setSection($section);
            }

            $fields = $tab->renderFields();
            $additional = $tab->renderAdditional();
        } catch (\Throwable $error) {
            LoggingService::error('RRZE-MSM: Extension settings tab failed', ['tab' => $slug, 'message' => $error->getMessage()]);
            echo WidgetMarkup::notice(__('This settings tab could not be displayed. Details are in the error log.', 'rrze-multisite-manager'), 'error'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WidgetMarkup::notice() escapes all values.
            return;
        }

        echo '<div class="rrze-msm-extension-settings" data-extension-tab="' . esc_attr($slug) . '">';
        $this->renderSectionNavigation($tab, $sections, $section);

        if ($fields !== '') {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" autocomplete="off">';
            echo '<input type="hidden" name="action" value="' . esc_attr(self::SAVE_ACTION) . '">';
            echo '<input type="hidden" name="extension_tab" value="' . esc_attr($slug) . '">';

            if ($section !== '') {
                echo '<input type="hidden" name="' . esc_attr(Config::EXTENSION_SECTION_PARAM) . '" value="' . esc_attr($section) . '">';
            }
            wp_nonce_field(self::NONCE_PREFIX . $slug);
            echo $fields; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fields of the subplugin; SettingsTabInterface::renderFields() escapes its values (doc/extension-api.md).
            submit_button();
            echo '</form>';
        }

        echo $additional; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Content of the subplugin; SettingsTabInterface::renderAdditional() escapes its values (doc/extension-api.md).
        echo '</div>';
    }

    /** admin-post handler of the settings form. */
    public function save(): void {
        $slug = isset($_POST['extension_tab']) ? sanitize_key((string)wp_unslash($_POST['extension_tab'])) : '';
        $tabs = Registry::getSettingsTabs();
        $tab = $tabs[$slug] ?? null;
        $input = [];
        $saved = false;
        $section = '';

        if (!is_super_admin()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        if (!$tab instanceof SettingsTabInterface) {
            wp_die(esc_html__('This settings tab does not exist.', 'rrze-multisite-manager'));
        }

        check_admin_referer(self::NONCE_PREFIX . $slug);

        // Sanitized by the subplugin in SettingsTabInterface::save(), as documented.
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
        $input = isset($_POST[$slug]) && is_array($_POST[$slug]) ? (array)wp_unslash($_POST[$slug]) : [];

        try {
            // Checked against the sections of the tab; the nonce was checked above.
            $section = self::chooseSection(self::getSections($tab), isset($_POST[Config::EXTENSION_SECTION_PARAM]) ? (string)wp_unslash($_POST[Config::EXTENSION_SECTION_PARAM]) : '');

            if ($section !== '') {
                $tab->setSection($section);
            }

            $saved = $tab->save($input);
        } catch (\Throwable $error) {
            LoggingService::error('RRZE-MSM: Extension settings could not be saved', ['tab' => $slug, 'message' => $error->getMessage()]);
            $saved = false;
        }

        wp_safe_redirect(add_query_arg([$saved ? 'updated' : 'extension-settings-error' => 1], self::url($this->settingsSlug, $slug, $section)));
        exit;
    }

    /**
     * Valid sections of a tab: slug => title; [] for a tab without sections
     * or with invalid ones (then logged and shown without sub tabs).
     *
     * @return array<string, string>
     */
    public static function getSections(SettingsTabInterface $tab): array {
        $sections = [];
        $key = '';
        $label = '';

        if (!$tab instanceof SettingsTabSectionsInterface) {
            return [];
        }

        foreach ($tab->getSections() as $key => $label) {
            if (!is_string($key) || preg_match(Config::EXTENSION_ID_PATTERN, $key) !== 1 || !is_string($label) || trim($label) === '') {
                LoggingService::warning('RRZE-MSM: Extension entry ignored', ['type' => 'settings section', 'id' => $tab->getSlug(), 'reason' => 'invalid section slug or title']);
                return [];
            }

            $sections[$key] = $label;
        }

        return $sections;
    }

    /** The requested section if the tab has it, else its first; "" without sections. */
    public static function chooseSection(array $sections, string $requested): string {
        $requested = sanitize_key($requested);

        if ($sections === []) {
            return '';
        }

        return isset($sections[$requested]) ? $requested : (string)array_key_first($sections);
    }

    /** Sub tabs, same markup as the sections of the monitoring settings. */
    private function renderSectionNavigation(SettingsTabInterface $tab, array $sections, string $current): void {
        $key = '';
        $label = '';

        if (count($sections) < 2) {
            return;
        }

        echo '<nav class="rrze-msm-subtabs rrze-msm-underline-tabs" aria-label="' . esc_attr(sprintf(
            /* translators: %s: title of the settings tab. */
            __('Sections of %s', 'rrze-multisite-manager'),
            $tab->getTitle()
        )) . '">';

        foreach ($sections as $key => $label) {
            echo '<a class="rrze-msm-subtab' . ($key === $current ? ' is-active' : '') . '"'
                . ($key === $current ? ' aria-current="page"' : '')
                . ' href="' . esc_url(self::url($this->settingsSlug, $tab->getSlug(), $key)) . '">'
                . esc_html($label) . '</a>';
        }

        echo '</nav>';
    }
}
