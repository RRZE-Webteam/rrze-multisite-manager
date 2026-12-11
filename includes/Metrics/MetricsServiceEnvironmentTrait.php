<?php

namespace RRZE\MultisiteManager\Metrics;

use RRZE\MultisiteManager\Support\SiteHealthLinks;

defined('ABSPATH') || exit;

trait MetricsServiceEnvironmentTrait {
    public function getEnvironmentOverview(): array {
        $dashboardData = $this->getDashboardData();
        $summary = is_array($dashboardData['summary'] ?? null) ? $dashboardData['summary'] : [];
        $pluginUsage = is_array($dashboardData['plugin_usage'] ?? null) ? $dashboardData['plugin_usage'] : [];
        $themes = is_array($dashboardData['themes'] ?? null) ? $dashboardData['themes'] : [];
        $networkStorage = is_array($dashboardData['network_storage_usage'] ?? null) ? $dashboardData['network_storage_usage'] : [];
        $pluginUpdates = get_site_transient('update_plugins');
        $themeUpdates = get_site_transient('update_themes');
        $coreUpdates = get_site_transient('update_core');
        $coreUpgradeCount = 0;
        $availablePluginUpdates = is_object($pluginUpdates) && is_array($pluginUpdates->response ?? null) ? count($pluginUpdates->response) : 0;
        $availableThemeUpdates = is_object($themeUpdates) && is_array($themeUpdates->response ?? null) ? count($themeUpdates->response) : 0;
        $installedPlugins = [];
        $muPlugins = [];
        $dropins = [];
        $siteUserCount = function_exists('get_user_count') ? (int)get_user_count() : 0;
        $enabledThemeCount = count(array_filter($themes, [self::class, 'isNetworkEnabledTheme']));
        $unusedThemeCount = count(array_filter($themes, [self::class, 'isUnusedTheme']));
        $sections = [];
        $warnings = [];
        $update = null;
        $index = 0;
        $section = [];
        $inactivePlugins = is_array($pluginUsage['inactive_plugins'] ?? null) ? $pluginUsage['inactive_plugins'] : [];

        require_once ABSPATH . 'wp-admin/includes/plugin.php';

        $installedPlugins = get_plugins();
        $muPlugins = function_exists('get_mu_plugins') ? get_mu_plugins() : [];
        $dropins = function_exists('get_dropins') ? get_dropins() : [];

        if (is_object($coreUpdates) && !empty($coreUpdates->updates) && is_array($coreUpdates->updates)) {
            foreach ($coreUpdates->updates as $update) {
                if (is_object($update) && (($update->response ?? '') === 'upgrade')) {
                    $coreUpgradeCount++;
                }
            }
        }

        // Overview and network configuration: shown by the widget
        // "Multisite configuration", on the page only in the export.
        $sections = array_merge($sections, $this->getConfigurationSections());

        $sections[] = [
            // Not rendered on the page: available updates are named in the
            // issues list and on the network Updates screen. Kept in the export.
            'title' => __('Update and maintenance status', 'rrze-multisite-manager'),
            'export_only' => true,
            'rows' => [
                ['label' => __('Core updates available', 'rrze-multisite-manager'), 'value' => (string)$coreUpgradeCount, 'numeric' => true],
                ['label' => __('Plugin updates available', 'rrze-multisite-manager'), 'value' => (string)$availablePluginUpdates, 'numeric' => true],
                ['label' => __('Theme updates available', 'rrze-multisite-manager'), 'value' => (string)$availableThemeUpdates, 'numeric' => true],
                ['label' => __('Automatic updates globally disabled', 'rrze-multisite-manager'), 'value' => defined('AUTOMATIC_UPDATER_DISABLED') && AUTOMATIC_UPDATER_DISABLED ? __('Yes', 'rrze-multisite-manager') : __('No', 'rrze-multisite-manager')],
            ],
        ];

        // The next two sections repeat what the dashboard widgets show
        // (summary, plugin key figures, inactive plugins and themes, website
        // status, network storage) and the Site Health sections for MU plugins
        // and drop-ins. They are not rendered on the page (export_only) but
        // stay in the JSON export, which operational measurements compare.
        $sections[] = [
            'title' => __('Plugin and theme inventory', 'rrze-multisite-manager'),
            'export_only' => true,
            'rows' => [
                ['label' => __('Installed plugins', 'rrze-multisite-manager'), 'value' => (string)count($installedPlugins), 'numeric' => true],
                ['label' => __('Network-active plugins', 'rrze-multisite-manager'), 'value' => (string)((int)($pluginUsage['summary']['network_active_plugins'] ?? 0)), 'numeric' => true],
                ['label' => __('Inactive plugins', 'rrze-multisite-manager'), 'value' => (string)count($inactivePlugins), 'numeric' => true],
                ['label' => __('MU plugins', 'rrze-multisite-manager'), 'value' => (string)count($muPlugins), 'numeric' => true],
                ['label' => __('Drop-ins', 'rrze-multisite-manager'), 'value' => (string)count($dropins), 'numeric' => true],
                ['label' => __('Installed themes', 'rrze-multisite-manager'), 'value' => (string)count($themes), 'numeric' => true],
                ['label' => __('Themes enabled network-wide', 'rrze-multisite-manager'), 'value' => (string)$enabledThemeCount, 'numeric' => true],
                ['label' => __('Inactive themes', 'rrze-multisite-manager'), 'value' => (string)$unusedThemeCount, 'numeric' => true],
            ],
        ];

        $sections[] = [
            'title' => __('Network metrics', 'rrze-multisite-manager'),
            'export_only' => true,
            'rows' => [
                ['label' => __('Total websites', 'rrze-multisite-manager'), 'value' => (string)((int)($summary['total_sites'] ?? 0)), 'numeric' => true],
                ['label' => __('Active websites', 'rrze-multisite-manager'), 'value' => (string)((int)($summary['active_sites'] ?? 0)), 'numeric' => true],
                ['label' => __('Archived websites', 'rrze-multisite-manager'), 'value' => (string)((int)($summary['archived_sites'] ?? 0)), 'numeric' => true],
                ['label' => __('Blocked websites', 'rrze-multisite-manager'), 'value' => (string)((int)($summary['spam_sites'] ?? 0)), 'numeric' => true],
                ['label' => __('Websites marked for deletion', 'rrze-multisite-manager'), 'value' => (string)((int)($summary['deleted_sites'] ?? 0)), 'numeric' => true],
                ['label' => __('Total users', 'rrze-multisite-manager'), 'value' => (string)$siteUserCount, 'numeric' => true],
                ['label' => __('Used network storage', 'rrze-multisite-manager'), 'value' => (string)($networkStorage['total_used_label'] ?? '')],
                ['label' => __('Maximum network storage', 'rrze-multisite-manager'), 'value' => !empty($networkStorage['has_unlimited_site']) ? __('Not meaningfully calculable (unlimited sites present)', 'rrze-multisite-manager') : (string)($networkStorage['capacity_label'] ?? $networkStorage['total_max_label'] ?? '')],
            ],
        ];

        // Quota and volume behind the maximum; payloads of older versions
        // lack these values, so the rows only appear when they are known.
        if ((string)($networkStorage['site_quota_label'] ?? '') !== '') {
            $sections[count($sections) - 1]['rows'][] = ['label' => __('Storage quota per website', 'rrze-multisite-manager'), 'value' => (string)$networkStorage['site_quota_label']];
        }

        if ((string)($networkStorage['total_max_label'] ?? '') !== '') {
            $sections[count($sections) - 1]['rows'][] = ['label' => __('Sum of website storage quotas', 'rrze-multisite-manager'), 'value' => (string)$networkStorage['total_max_label']];
        }

        if ((string)($networkStorage['volume_total_label'] ?? '') !== '') {
            $sections[count($sections) - 1]['rows'][] = [
                'label' => __('Storage volume of the upload directories', 'rrze-multisite-manager'),
                'value' => (string)($networkStorage['volume_free_label'] ?? '') !== ''
                    ? sprintf(/* translators: 1: size of the storage volume, 2: free space on it. */ __('%1$s, of which %2$s free', 'rrze-multisite-manager'), (string)$networkStorage['volume_total_label'], (string)$networkStorage['volume_free_label'])
                    : (string)$networkStorage['volume_total_label'],
            ];
        }

        // Operational diagnostics for locks, background runtime and Cron. They
        // answer questions that cannot be measured from outside production.
        $diagnostics = (new RuntimeDiagnosticsService())->collect(is_array($dropins) ? $dropins : []);
        $sections = array_merge($sections, $diagnostics['sections']);
        $warnings = array_merge($warnings, $diagnostics['warnings']);
        // Sections shown by the system environment widgets (multisite
        // configuration, database, PHP-FPM pool) and the main-site Cron, which
        // the multisite configuration widget shows, stay in the export only.
        foreach ($sections as $index => $section) {
            if (in_array((string)($section['key'] ?? ''), ['overview', 'network_configuration', 'database', 'fpm', 'cron'], true)) {
                $sections[$index]['export_only'] = true;
            }
        }

        // Not listed as issues (user decision 11.12.2026): configuration values
        // shown by the system environment widgets (DISABLE_WP_CRON, storage
        // quota, file editing), debug mode and notable website statuses (shown
        // by the dashboard widgets).

        if ($coreUpgradeCount > 0 || $availablePluginUpdates > 0 || $availableThemeUpdates > 0) {
            $warnings[] = sprintf(
                /* translators: 1: core update count, 2: plugin update count, 3: theme update count. */
                __('Updates are available: core %1$d, plugins %2$d, themes %3$d.', 'rrze-multisite-manager'),
                $coreUpgradeCount,
                $availablePluginUpdates,
                $availableThemeUpdates
            );
        }

        if (!empty($networkStorage['percent']) && (int)$networkStorage['percent'] >= 90) {
            $warnings[] = sprintf(
                /* translators: %d: network storage usage percentage. */
                __('The calculable network storage is already %d%% used.', 'rrze-multisite-manager'),
                (int)$networkStorage['percent']
            );
        }

        return [
            'warnings' => $warnings,
            'sections' => $sections,
            'summary' => [
                'plugin_updates' => $availablePluginUpdates,
                'theme_updates' => $availableThemeUpdates,
                'core_updates' => $coreUpgradeCount,
                'total_sites' => (int)($summary['total_sites'] ?? 0),
            ],
        ];
    }

    /**
     * Overview and network configuration of the multisite (section keys
     * overview and network_configuration). Values that Site Health already
     * lists (server, PHP limits, paths, constants, locale) are not repeated;
     * the overview links to the matching Site Health sections instead.
     * Database size and upload directory stay because Site Health omits them
     * in multisite. Used by the export and by the widget "Multisite
     * configuration"; needs no dashboard data.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getConfigurationSections(): array {
        global $wp_version;

        $network = get_network();
        $uploadDir = wp_get_upload_dir();
        $registrationMode = (string)get_site_option('registration', 'none');
        $defaultSiteQuota = (int)get_site_option('blog_upload_space', 100);
        $maximumUploadSizeKb = max(0, (int)get_site_option('fileupload_maxk', 0));
        $networkMenuItems = get_site_option('menu_items', ['plugins' => true]);
        $pluginActivationAllowed = is_array($networkMenuItems) && !empty($networkMenuItems['plugins']);
        $databaseSizeBytes = $this->getDatabaseSizeBytes();
        $sections = [];

        $sections[] = [
            'key' => 'overview',
            'title' => __('Overview', 'rrze-multisite-manager'),
            'rows' => [
                ['label' => __('Network name', 'rrze-multisite-manager'), 'value' => $network instanceof \WP_Network ? (string)$network->site_name : ''],
                ['label' => __('Network URL', 'rrze-multisite-manager'), 'value' => network_home_url('/')],
                ['label' => __('Network ID', 'rrze-multisite-manager'), 'value' => (string)get_current_network_id()],
                ['label' => __('WordPress version', 'rrze-multisite-manager'), 'value' => (string)$wp_version],
                ['label' => __('PHP version', 'rrze-multisite-manager'), 'value' => PHP_VERSION],
                [
                    'label' => __('Database size (data and indexes)', 'rrze-multisite-manager'),
                    'value' => $databaseSizeBytes !== null
                        ? size_format($databaseSizeBytes, 2)
                        : __('Not available', 'rrze-multisite-manager'),
                ],
                ['label' => __('Upload base directory', 'rrze-multisite-manager'), 'value' => (string)($uploadDir['basedir'] ?? ''), 'code' => true],
            ],
            'site_health_links' => SiteHealthLinks::getLinks([
                'wp-core' => __('WordPress', 'rrze-multisite-manager'),
                'wp-server' => __('Server and PHP limits', 'rrze-multisite-manager'),
                'wp-database' => __('Database', 'rrze-multisite-manager'),
                'wp-constants' => __('WordPress constants and paths', 'rrze-multisite-manager'),
                'wp-media' => __('Media handling', 'rrze-multisite-manager'),
                'wp-filesystem' => __('Filesystem permissions', 'rrze-multisite-manager'),
                'wp-mu-plugins' => __('MU plugins', 'rrze-multisite-manager'),
                'wp-dropins' => __('Drop-ins', 'rrze-multisite-manager'),
            ]),
        ];

        $sections[] = [
            'key' => 'network_configuration',
            'title' => __('Network configuration', 'rrze-multisite-manager'),
            'rows' => [
                ['label' => __('Installation type', 'rrze-multisite-manager'), 'value' => is_subdomain_install() ? __('Subdomain', 'rrze-multisite-manager') : __('Subdirectory', 'rrze-multisite-manager')],
                ['label' => __('Registration', 'rrze-multisite-manager'), 'value' => $this->getRegistrationModeLabel($registrationMode)],
                [
                    'label' => __('Storage quota per website', 'rrze-multisite-manager'),
                    'value' => $defaultSiteQuota > 0
                        ? sprintf(
                            /* translators: %d: default site quota in megabytes. */
                            __('%d MB', 'rrze-multisite-manager'),
                            $defaultSiteQuota
                        )
                        : __('Not set', 'rrze-multisite-manager'),
                ],
                [
                    'label' => __('Maximum upload file size', 'rrze-multisite-manager'),
                    'value' => $maximumUploadSizeKb > 0
                        ? size_format($maximumUploadSizeKb * KB_IN_BYTES, 2)
                        : __('Not set', 'rrze-multisite-manager'),
                ],
                ['label' => __('Upload check disabled', 'rrze-multisite-manager'), 'value' => !empty(get_site_option('upload_space_check_disabled')) ? __('Yes', 'rrze-multisite-manager') : __('No', 'rrze-multisite-manager')],
                ['label' => __('Plugin activation allowed', 'rrze-multisite-manager'), 'value' => $pluginActivationAllowed ? __('Yes', 'rrze-multisite-manager') : __('No', 'rrze-multisite-manager')],
                ['label' => __('Adding new users allowed', 'rrze-multisite-manager'), 'value' => !empty(get_site_option('add_new_users')) ? __('Yes', 'rrze-multisite-manager') : __('No', 'rrze-multisite-manager')],
                ['label' => __('Forced admin SSL', 'rrze-multisite-manager'), 'value' => force_ssl_admin() ? __('Yes', 'rrze-multisite-manager') : __('No', 'rrze-multisite-manager')],
                ['label' => __('File editing disabled in backend', 'rrze-multisite-manager'), 'value' => defined('DISALLOW_FILE_EDIT') && DISALLOW_FILE_EDIT ? __('Yes', 'rrze-multisite-manager') : __('No', 'rrze-multisite-manager')],
                ['label' => __('File modifications disabled', 'rrze-multisite-manager'), 'value' => defined('DISALLOW_FILE_MODS') && DISALLOW_FILE_MODS ? __('Yes', 'rrze-multisite-manager') : __('No', 'rrze-multisite-manager')],
            ],
        ];

        return $sections;
    }

    protected function getDatabaseSizeBytes(): ?int {
        return \RRZE\MultisiteManager\Support\DatabaseSize::totalBytes();
    }

    protected function getRegistrationModeLabel(string $registrationMode): string {
        $labels = [
            'none' => __('No registration', 'rrze-multisite-manager'),
            'user' => __('User accounts only', 'rrze-multisite-manager'),
            'blog' => __('Websites only', 'rrze-multisite-manager'),
            'all' => __('User accounts and websites', 'rrze-multisite-manager'),
        ];

        return $labels[$registrationMode] ?? $registrationMode;
    }

    protected static function isNetworkEnabledTheme(array $theme): bool {
        return !empty($theme['network_enabled']);
    }
}
