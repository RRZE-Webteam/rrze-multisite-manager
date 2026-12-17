<?php

namespace RRZE\MultisiteManager\Extension;

use RRZE\MultisiteManager\LoggingService;
use RRZE\MultisiteManager\Support\WidgetMarkup;

defined('ABSPATH') || exit;

/**
 * Internal: shows and saves the settings tabs of subplugins
 * (SettingsTabInterface) on the MSM settings page. Permission and nonce are
 * checked here, so a subplugin only renders fields and stores values.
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

    public function render(SettingsTabInterface $tab): void {
        $slug = $tab->getSlug();
        $fields = '';
        $additional = '';

        try {
            $fields = $tab->renderFields();
            $additional = $tab->renderAdditional();
        } catch (\Throwable $error) {
            LoggingService::error('RRZE-MSM: Extension settings tab failed', ['tab' => $slug, 'message' => $error->getMessage()]);
            echo WidgetMarkup::notice(__('This settings tab could not be displayed. Details are in the error log.', 'rrze-multisite-manager'), 'error'); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- WidgetMarkup::notice() escapes all values.
            return;
        }

        echo '<div class="rrze-msm-extension-settings" data-extension-tab="' . esc_attr($slug) . '">';

        if ($fields !== '') {
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" autocomplete="off">';
            echo '<input type="hidden" name="action" value="' . esc_attr(self::SAVE_ACTION) . '">';
            echo '<input type="hidden" name="extension_tab" value="' . esc_attr($slug) . '">';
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
            $saved = $tab->save($input);
        } catch (\Throwable $error) {
            LoggingService::error('RRZE-MSM: Extension settings could not be saved', ['tab' => $slug, 'message' => $error->getMessage()]);
            $saved = false;
        }

        wp_safe_redirect(add_query_arg(
            [
                'page' => $this->settingsSlug,
                'tab' => $slug,
                $saved ? 'updated' : 'extension-settings-error' => 1,
            ],
            admin_url('admin.php')
        ));
        exit;
    }
}
