<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

use RRZE\MultisiteManager\Support\WidgetMarkup;

defined('ABSPATH') || exit;

/**
 * Folders of plugins in the uploads directory with their status. A folder
 * can only be deleted (with confirmation) once its plugin is no longer
 * active on the website; PluginUploadFolderService checks this again.
 */
class PluginFolderTable {
    protected PageContext $context;

    public function __construct(PageContext $context) {
        $this->context = $context;
    }

    public function render(): string {
        $folders = (array)($this->context->getAnalysis()['plugin_upload_folders'] ?? []);
        $rows = '';
        $folder = [];

        foreach ($folders as $folder) {
            if (is_array($folder)) {
                $rows .= $this->renderRow($folder);
            }
        }

        if ($rows === '') {
            return '';
        }

        return '<table class="widefat striped rrze-msm-table rrze-msm-plugin-folder-table"><caption class="screen-reader-text">' . esc_html__('Folders managed by plugins', 'rrze-multisite-manager') . '</caption><thead><tr>'
            . '<th scope="col">' . esc_html__('Folder', 'rrze-multisite-manager') . '</th>'
            . '<th scope="col">' . esc_html__('Plugin', 'rrze-multisite-manager') . '</th>'
            . '<th scope="col">' . esc_html__('Status', 'rrze-multisite-manager') . '</th>'
            . '<th scope="col" class="rrze-msm-col-numeric">' . esc_html__('Files', 'rrze-multisite-manager') . '</th>'
            . '<th scope="col" class="rrze-msm-col-numeric">' . esc_html__('Size', 'rrze-multisite-manager') . '</th>'
            . '<th scope="col">' . esc_html__('Action', 'rrze-multisite-manager') . '</th>'
            . '</tr></thead><tbody>' . $rows . '</tbody></table>';
    }

    /** Result of the last folder deletion (after the redirect). */
    public function renderNotice(): string {
        $notice = (array)$this->context->get('plugin_folder_notice', []);

        if (empty($notice)) {
            return '';
        }

        if (!empty($notice['complete'])) {
            return WidgetMarkup::notice(sprintf(
                /* translators: 1: folder name, 2: number of files, 3: storage size. */
                __('Folder %1$s deleted: %2$s files, %3$s. The storage values update with the next analysis.', 'rrze-multisite-manager'),
                (string)($notice['folder'] ?? ''),
                number_format_i18n((int)($notice['files'] ?? 0)),
                size_format((int)($notice['bytes'] ?? 0))
            ), 'success');
        }

        return WidgetMarkup::notice(sprintf(
            /* translators: 1: folder name, 2: message, 3: number of deleted files. */
            __('Folder %1$s: %2$s (%3$s files deleted)', 'rrze-multisite-manager'),
            (string)($notice['folder'] ?? ''),
            (string)($notice['message'] ?? ''),
            number_format_i18n((int)($notice['files'] ?? 0))
        ), !empty($notice['deleted']) ? 'warning' : 'error');
    }

    protected function renderRow(array $folder): string {
        $name = (string)($folder['folder'] ?? '');
        $status = (string)($folder['plugin_status'] ?? '');
        $statusLabels = [
            'active' => __('Active on this website', 'rrze-multisite-manager'),
            'inactive' => __('Not active on this website', 'rrze-multisite-manager'),
        ];

        return '<tr>'
            . '<td><code>' . esc_html($name) . '</code></td>'
            . '<td>' . esc_html((string)($folder['plugin_label'] ?? '')) . '</td>'
            . '<td>' . esc_html($statusLabels[$status] ?? __('Not installed', 'rrze-multisite-manager')) . '</td>'
            . '<td class="rrze-msm-col-numeric">' . esc_html(number_format_i18n((int)($folder['file_count'] ?? 0))) . '</td>'
            . '<td class="rrze-msm-col-numeric">' . esc_html((string)($folder['size_label'] ?? '')) . '</td>'
            . '<td>' . $this->renderAction($folder, $name, $status) . '</td>'
            . '</tr>';
    }

    protected function renderAction(array $folder, string $name, string $status): string {
        $siteId = $this->context->getSiteId();
        $action = (string)$this->context->get('plugin_folder_delete_action', '');

        if (!empty($folder['deletable']) && !empty($this->context->get('can_delete_storage_files')) && $action !== '') {
            return '<details class="rrze-msm-plugin-folder-delete">'
                . '<summary>' . esc_html__('Delete folder …', 'rrze-multisite-manager') . '</summary>'
                . '<form method="post" action="' . esc_url($action) . '">'
                . '<input type="hidden" name="action" value="rrze_multisite_manager_delete_plugin_folder">'
                . '<input type="hidden" name="site_id" value="' . esc_attr((string)$siteId) . '">'
                . '<input type="hidden" name="folder" value="' . esc_attr($name) . '">'
                . '<input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce('rrze_multisite_manager_delete_plugin_folder_' . $siteId . '_' . $name)) . '">'
                . '<p><label><input type="checkbox" name="confirm_delete" value="1" required> '
                . esc_html(sprintf(
                    /* translators: 1: folder name, 2: number of files. */
                    __('Permanently delete the folder %1$s with all %2$s files. This cannot be undone.', 'rrze-multisite-manager'),
                    $name,
                    number_format_i18n((int)($folder['file_count'] ?? 0))
                ))
                . '</label></p>'
                . '<p><button type="submit" class="button button-link-delete">' . esc_html__('Delete folder permanently', 'rrze-multisite-manager') . '</button></p>'
                . '</form></details>';
        }

        return $status === 'active' ? esc_html__('Not deletable while the plugin is active', 'rrze-multisite-manager') : '';
    }
}
