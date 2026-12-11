<?php

/**
 * Plugin Name:     RRZE Multisite Manager
 * Plugin URI:      https://github.com/RRZE-Webteam/rrze-multisite-manager
 * Description:     Multisite management for WordPress 
 * Version:         1.4.14
 * Requires at least: 6.9.4
 * Requires PHP:      8.3
 * Author:          RRZE-Webteam
 * Author URI:      https://www.wp.rrze.fau.de
 * License:         GNU General Public License v3
 * License URI:     http://www.gnu.org/licenses/gpl-3.0.html
 * Domain Path:     /languages
 * Text Domain:     rrze-multisite-manager
 * Network:         true
 */

namespace RRZE\MultisiteManager;

defined('ABSPATH') || exit;

use RRZE\MultisiteManager\Main;
use RRZE\MultisiteManager\Plugin;
use RRZE\MultisiteManager\Metrics\StorageAnalysisService;

spl_autoload_register(__NAMESPACE__ . '\autoload');

function autoload(string $class): void {
    $prefix = __NAMESPACE__;
    $baseDir = __DIR__ . '/includes/';
    $len = strlen($prefix);

    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }

    $relativeClass = substr($class, $len);
    $relativeClass = ltrim($relativeClass, '\\');
    $file = $baseDir . str_replace('\\', '/', $relativeClass) . '.php';

    if (file_exists($file)) {
        require $file;
    }
}

add_action('init', __NAMESPACE__ . '\loadTextdomain', 0);
add_action('init', __NAMESPACE__ . '\loaded', 5);
add_action('admin_init', __NAMESPACE__ . '\loadTextdomain', 0);
add_filter('load_textdomain_mofile', __NAMESPACE__ . '\preferBundledTextdomainMofile', 10, 2);
register_activation_hook(__FILE__, __NAMESPACE__ . '\activate');
register_deactivation_hook(__FILE__, __NAMESPACE__ . '\deactivate');

function loadTextdomain(): void {
    $domain = 'rrze-multisite-manager';

    // Anonymous frontend requests on the network's websites never render
    // plugin strings. Skip eager loading there; the mofile filter below still
    // selects the bundled catalog if a string is translated just in time.
    if (!is_admin() && !wp_doing_cron() && !wp_doing_ajax() && !(defined('WP_CLI') && WP_CLI) && !is_user_logged_in()) {
        return;
    }
    $bundledMofile = plugin_dir_path(__FILE__) . 'languages/' . $domain . '-' . determine_locale() . '.mo';

    if (is_readable($bundledMofile)) {
        // Replace a potentially stale global language pack with the bundled catalog.
        unload_textdomain($domain, true);
        load_textdomain($domain, $bundledMofile);
        return;
    }

    load_plugin_textdomain('rrze-multisite-manager', false, dirname(plugin_basename(__FILE__)) . '/languages');
}

function preferBundledTextdomainMofile(string $mofile, string $domain): string {
    if ($domain !== 'rrze-multisite-manager') {
        return $mofile;
    }

    $bundledMofile = plugin_dir_path(__FILE__) . 'languages/' . $domain . '-' . determine_locale() . '.mo';

    // Use the catalog shipped with this plugin when it is available and current.
    return is_readable($bundledMofile) ? $bundledMofile : $mofile;
}

function systemRequirements(Config $config): string {
    $error = '';
    $requiredPhpVersion = $config->getRequiredPhpVersion();
    $requiredWpVersion = $config->getRequiredWpVersion();

    if ($requiredPhpVersion !== '' && version_compare(PHP_VERSION, $requiredPhpVersion, '<')) {
        $error = sprintf(
            /* translators: 1: current PHP version, 2: minimum required PHP version. */
            __('The server is running PHP version %1$s. The plugin requires at least PHP version %2$s.', 'rrze-multisite-manager'),
            PHP_VERSION,
            $requiredPhpVersion
        );
    } elseif ($requiredWpVersion !== '' && version_compare($GLOBALS['wp_version'], $requiredWpVersion, '<')) {
        $error = sprintf(
            /* translators: 1: current WordPress version, 2: minimum required WordPress version. */
            __('The server is running WordPress version %1$s. The plugin requires at least WordPress version %2$s.', 'rrze-multisite-manager'),
            $GLOBALS['wp_version'],
            $requiredWpVersion
        );
    }

    return $error;
}

function loaded(): void {
    if (!isNetworkActivationValid()) {
        add_action('admin_notices', __NAMESPACE__ . '\\showNetworkActivationRequiredNotice');
        add_action('network_admin_notices', __NAMESPACE__ . '\\showNetworkActivationRequiredNotice');
        return;
    }

    $config = new Config();

    if ($error = systemRequirements($config)) {
        $GLOBALS['rrze_multisite_manager_system_requirement_error'] = $error;
        add_action('admin_init', __NAMESPACE__ . '\registerSystemRequirementNotice');
        return;
    }

    $plugin = new Plugin(__FILE__);
    $plugin->loaded();

    $main = new Main($plugin);
    $main->onLoaded();
}

/**
 * WordPress Core enforces the Network header during regular activation. This
 * guard also prevents execution if a database import or custom tooling has
 * created an invalid per-site activation entry.
 */
function isNetworkActivationValid(): bool {
    if (!is_multisite()) {
        return true;
    }

    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    return is_plugin_active_for_network(plugin_basename(__FILE__));
}

function showNetworkActivationRequiredNotice(): void {
    if (!current_user_can('manage_network_plugins')) {
        return;
    }

    echo '<div class="notice notice-error"><p>' . esc_html__('RRZE Multisite Manager must be activated network-wide in a multisite installation.', 'rrze-multisite-manager') . '</p></div>';
}

function registerSystemRequirementNotice(): void {
    require_once ABSPATH . 'wp-admin/includes/plugin.php';
    $pluginData = get_plugin_data(__FILE__);
    $GLOBALS['rrze_multisite_manager_system_requirement_plugin_name'] = $pluginData['Name'];

    if (is_multisite() && is_network_admin()) {
        add_action('network_admin_notices', __NAMESPACE__ . '\showSystemRequirementNotice');
        return;
    }

    add_action('admin_notices', __NAMESPACE__ . '\showSystemRequirementNotice');
}

function showSystemRequirementNotice(): void {
    $pluginName = (string)($GLOBALS['rrze_multisite_manager_system_requirement_plugin_name'] ?? '');
    $error = (string)($GLOBALS['rrze_multisite_manager_system_requirement_error'] ?? '');

    printf(
        '<div class="notice notice-error"><p>%s</p></div>',
        sprintf(
            /* translators: 1: plugin name, 2: system requirement error message. */
            esc_html__('Plugin %1$s: %2$s', 'rrze-multisite-manager'),
            esc_html($pluginName),
            esc_html($error)
        )
    );
}

function activate(bool $networkWide = false): void {
    // The four central tables are independent of individual sites. Create or
    // update them before this activation completes, rather than on first use.
    (new Analysis\AnalysisStore())->install();

    $config = new Config();
    $metrics = new MetricsService(null, $config);

    // Activation must never restore or create background work. Every process
    // must be explicitly started again from Monitoring.
    MonitoringService::disableScheduledChecks($config, false);
    $metrics->disableDashboardScheduling(false);
    MetricsService::disableMaintenanceScheduling(false);
    StorageAnalysisSchedulerService::clearScheduledEvents($config, false);
    ShortcodeBlockAnalysisSchedulerService::clearScheduledEvents($config, false);

    // Activation must not synchronously iterate over every site in a large network.
    (new StorageAnalysisSchedulerService(new StorageAnalysisService($metrics), $config))->markScheduleConfigurationCurrent();
    (new ShortcodeBlockAnalysisSchedulerService($config))->markScheduleConfigurationCurrent();
}

function deactivate(bool $networkWide = false): void {
    Analysis\AnalysisLifecycle::unschedule();
    MonitoringService::disableScheduledChecks();
    (new MetricsService())->disableDashboardScheduling();
    MetricsService::disableMaintenanceScheduling();
    StorageAnalysisSchedulerService::clearScheduledEvents();
    ShortcodeBlockAnalysisSchedulerService::clearScheduledEvents();
    clearPluginCronEvents();

}

/** Remove every plugin-owned Cron hook from every site during network deactivation. */
function clearPluginCronEvents(): int {
    $removed = 0;
    $currentSiteId = get_current_blog_id();
    $siteIds = get_sites(['fields' => 'ids', 'number' => 0]);
    foreach (array_unique(array_map('absint', $siteIds)) as $siteId) {
        if ($siteId <= 0) {
            continue;
        }
        if ($siteId !== $currentSiteId) {
            switch_to_blog($siteId);
        }
        try {
            $cron = _get_cron_array();
            $changed = false;
            foreach ((array)$cron as $timestamp => $events) {
                foreach (array_keys((array)$events) as $hook) {
                    if (!str_starts_with((string)$hook, 'rrze_msm_')) {
                        continue;
                    }
                    $removed += count((array)$cron[$timestamp][$hook]);
                    unset($cron[$timestamp][$hook]);
                    $changed = true;
                }
                if (empty($cron[$timestamp])) {
                    unset($cron[$timestamp]);
                }
            }
            if ($changed) {
                _set_cron_array($cron);
            }
        } finally {
            if ($siteId !== $currentSiteId) {
                restore_current_blog();
            }
        }
    }
    return $removed;
}
