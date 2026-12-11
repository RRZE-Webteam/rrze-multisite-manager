<?php
// phpcs:ignoreFile WordPress.Security.EscapeOutput.OutputNotEscaped -- This controller assembles trusted internal admin markup and delegates escaping in renderer/template layers.

namespace RRZE\MultisiteManager;

defined('ABSPATH') || exit;

use RRZE\MultisiteManager\Metrics\PluginUploadFolderService;
use RRZE\MultisiteManager\Metrics\StorageAnalysisService;
use RRZE\MultisiteManager\Widgets\ArchivedSitesWidget;
use RRZE\MultisiteManager\Widgets\BlockedSitesWidget;
use RRZE\MultisiteManager\Widgets\DeletedSitesWidget;
use RRZE\MultisiteManager\Widgets\EditorUsageWidget;
use RRZE\MultisiteManager\Widgets\InactiveSitesWidget;
use RRZE\MultisiteManager\Widgets\InactivePluginsWidget;
use RRZE\MultisiteManager\Widgets\InactiveThemesWidget;
use RRZE\MultisiteManager\Widgets\NetworkStorageUsageWidget;
use RRZE\MultisiteManager\Widgets\TopContentSitesWidget;
use RRZE\MultisiteManager\Widgets\TopPagesSitesWidget;
use RRZE\MultisiteManager\Widgets\TopPostsSitesWidget;
use RRZE\MultisiteManager\Widgets\TopStorageSitesWidget;
use RRZE\MultisiteManager\Widgets\SystemStorageUsageWidget;
use RRZE\MultisiteManager\Widgets\MultisiteConfigurationWidget;
use RRZE\MultisiteManager\Widgets\DatabaseConfigurationWidget;
use RRZE\MultisiteManager\Widgets\PhpFpmPoolWidget;
use RRZE\MultisiteManager\Widgets\OverdueCronEventsWidget;
use RRZE\MultisiteManager\Widgets\StorageHistoryWidget;
use RRZE\MultisiteManager\Widgets\WebsiteStatusHistoryWidget;
use RRZE\MultisiteManager\Widgets\NewMonitoringAlertsWidget;
use RRZE\MultisiteManager\Widgets\OperationalStatusWidget;
use RRZE\MultisiteManager\Widgets\PluginUsageDistributionWidget;
use RRZE\MultisiteManager\Widgets\PluginKeyFiguresWidget;
use RRZE\MultisiteManager\Widgets\PluginUsageWidget;
use RRZE\MultisiteManager\Widgets\ProblemSitesWidget;
use RRZE\MultisiteManager\Widgets\RecentSitesWidget;
use RRZE\MultisiteManager\Widgets\RecentlyUpdatedSitesWidget;
use RRZE\MultisiteManager\Widgets\SiteOverviewWidget;
use RRZE\MultisiteManager\Widgets\StatusWidget;
use RRZE\MultisiteManager\Widgets\SummaryWidget;
use RRZE\MultisiteManager\Widgets\ShortcodeBlockMonitoringWidget;
use RRZE\MultisiteManager\Widgets\StorageAnalysisMonitoringWidget;
use RRZE\MultisiteManager\Widgets\StorageAnalysisBatchPerformanceWidget;
use RRZE\MultisiteManager\Widgets\ThemeOverviewWidget;
use RRZE\MultisiteManager\Widgets\ThemeUsageWidget;
use RRZE\MultisiteManager\Widgets\WebsiteStatusWidget;

class Dashboard {
    protected const USERS_WITHOUT_MEMBERSHIP_COUNT_TRANSIENT = 'rrze_msm_users_without_membership_count';
    protected const USERS_ORPHANED_COUNT_TRANSIENT = 'rrze_msm_users_orphaned_count';
    protected const USERS_LEGACY_ACTIVITY_TRANSIENT = 'rrze_msm_users_legacy_activity';
    protected const WORDFENCE_PLUGIN_FILE = 'wordfence/wordfence.php';
    protected Plugin $plugin;
    protected Settings $settings;
    protected Config $config;
    protected MetricsService $metrics;
    protected StorageAnalysisSchedulerService $storageAnalysisScheduler;
    protected ShortcodeBlockAnalysisSchedulerService $shortcodeBlockAnalysisScheduler;
    protected Template $template;
    protected ViewManager $viewManager;
    protected array $pageHooks = [];
    protected string $networkUsersPageHook = '';
    protected const META_ARCHIVED_AT = 'rrze_msm_archived_at';
    protected const META_DELETED_AT = 'rrze_msm_deleted_at';
    protected const META_SPAM_AT = 'rrze_msm_spam_at';
    protected const META_STATUS_NOTE = 'rrze_msm_status_note';
    protected const META_STATUS_USER_ID = 'rrze_msm_status_user_id';
    protected const META_OPERATIONAL_STATUS = 'rrze_msm_operational_status';
    protected const META_OPERATIONAL_STATUS_SOURCE = 'rrze_msm_operational_status_source';
    protected const META_PREVIOUS_OPERATIONAL_STATUS = 'rrze_msm_previous_operational_status';
    protected const META_OPERATIONAL_STATUS_CHANGED_AT = 'rrze_msm_operational_status_changed_at';
    protected const META_DNS_STATUS = 'rrze_msm_dns_status';
    protected const META_HTTP_STATUS = 'rrze_msm_http_status';
    protected const META_LAST_AVAILABILITY_CHECK = 'rrze_msm_last_availability_check';
    protected const META_LAST_DNS_OK_AT = 'rrze_msm_last_dns_ok_at';
    protected const META_LAST_HTTP_OK_AT = 'rrze_msm_last_http_ok_at';
    protected const META_MONITORING_NOTE = 'rrze_msm_monitoring_note';

    public function __construct(Plugin $plugin, Settings $settings, ?MetricsService $metrics = null, ?Config $config = null) {
        $this->plugin = $plugin;
        $this->settings = $settings;
        $this->config = $config ?? new Config();
        $this->metrics = $metrics ?? new MetricsService($settings, $this->config);
        $this->storageAnalysisScheduler = new StorageAnalysisSchedulerService(new StorageAnalysisService($this->metrics), $this->config);
        $this->shortcodeBlockAnalysisScheduler = new ShortcodeBlockAnalysisSchedulerService($this->config);
        $this->template = new Template($this->config, $this->plugin->getPath('templates'));
        $this->viewManager = new ViewManager();
    }

    /**
     * Cached count for the user page view link. The NOT EXISTS query over
     * usermeta runs only after a membership change or after one hour. The
     * time of the count is shown as "Stand" on the page.
     *
     * @return array{count: int, time: int}
     */
    protected function getUsersWithoutWebsiteMembershipCountData(): array {
        $cached = get_site_transient(self::USERS_WITHOUT_MEMBERSHIP_COUNT_TRANSIENT);
        $data = [];

        if (is_array($cached) && isset($cached['count'], $cached['time'])) {
            return ['count' => max(0, (int)$cached['count']), 'time' => (int)$cached['time']];
        }

        $data = ['count' => NetworkUsersListTable::getUsersWithoutWebsiteMembershipCount(), 'time' => time()];
        set_site_transient(self::USERS_WITHOUT_MEMBERSHIP_COUNT_TRANSIENT, $data, HOUR_IN_SECONDS);

        return $data;
    }

    protected function getUsersWithoutWebsiteMembershipCount(): int {
        return $this->getUsersWithoutWebsiteMembershipCountData()['count'];
    }

    /**
     * Cached count of orphaned accounts. The cache key contains both
     * settings, so a changed setting is counted again immediately. Logins do
     * not clear the cache; the count can be up to one hour old.
     *
     * @param array{login: int, registered: string, key: string} $cutoffs
     */
    protected function getOrphanedUsersCount(array $cutoffs): int {
        $cached = get_site_transient(self::USERS_ORPHANED_COUNT_TRANSIENT);
        $count = 0;

        if (is_array($cached) && ($cached['key'] ?? '') === $cutoffs['key'] && isset($cached['count'])) {
            return max(0, (int)$cached['count']);
        }

        $count = NetworkUsersListTable::getOrphanedUsersCount($cutoffs['login'], $cutoffs['registered']);
        set_site_transient(self::USERS_ORPHANED_COUNT_TRANSIENT, ['count' => $count, 'key' => $cutoffs['key']], HOUR_IN_SECONDS);

        return $count;
    }

    /**
     * Cut-off dates for orphaned accounts from Settings > General > Users.
     * The key changes once per day, so the cut-offs move with the calendar.
     *
     * @return array{login: int, registered: string, key: string}
     */
    protected function getOrphanedUserCutoffs(): array {
        $inactiveMonths = max(1, (int)$this->settings->getOption('users', 'orphaned_inactive_months', 12));
        $minimumAgeMonths = max(1, (int)$this->settings->getOption('users', 'orphaned_minimum_age_months', 12));
        $loginCutoff = (int)strtotime('-' . $inactiveMonths . ' months');
        $registeredCutoff = gmdate('Y-m-d H:i:s', (int)strtotime('-' . $minimumAgeMonths . ' months'));

        return [
            'login' => $loginCutoff,
            'registered' => $registeredCutoff,
            'key' => $inactiveMonths . '|' . $minimumAgeMonths . '|' . gmdate('Y-m-d'),
        ];
    }

    /**
     * Cached summary of the legacy rrze-netzwerk-audit activity records
     * (number of users, newest timestamp), kept for one hour.
     *
     * @return array{count: int, latest: int}
     */
    protected function getLegacyUserActivityInfo(): array {
        $cached = get_site_transient(self::USERS_LEGACY_ACTIVITY_TRANSIENT);
        $info = [];

        if (is_array($cached) && isset($cached['count'], $cached['latest'])) {
            return [
                'count' => max(0, (int)$cached['count']),
                'latest' => max(0, (int)$cached['latest']),
            ];
        }

        $info = NetworkUsersListTable::getLegacyActivityInfo();
        set_site_transient(self::USERS_LEGACY_ACTIVITY_TRANSIENT, $info, HOUR_IN_SECONDS);

        return $info;
    }

    /** Wordfence records the last login used for orphaned accounts. */
    protected function isWordfenceActive(): bool {
        if (!function_exists('is_plugin_active_for_network')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        return is_plugin_active_for_network(self::WORDFENCE_PLUGIN_FILE) || is_plugin_active(self::WORDFENCE_PLUGIN_FILE);
    }

    public function flushUsersWithoutWebsiteMembershipCount(...$unused): void {
        delete_site_transient(self::USERS_WITHOUT_MEMBERSHIP_COUNT_TRANSIENT);
        delete_site_transient(self::USERS_ORPHANED_COUNT_TRANSIENT);
        delete_site_transient(self::USERS_LEGACY_ACTIVITY_TRANSIENT);
    }

    /** @param mixed $metaIds */
    public function flushUsersWithoutWebsiteMembershipCountOnMetaChange($metaIds, $userId, $metaKey): void {
        global $wpdb;
        $metaKey = (string)$metaKey;

        if (str_starts_with($metaKey, $wpdb->base_prefix) && str_ends_with($metaKey, 'capabilities')) {
            $this->flushUsersWithoutWebsiteMembershipCount();
        }
    }

    public function onLoaded(): void {
        // These Core hooks also run for changes made outside the MSM screens,
        // for example from Network Admin, WP-CLI, or another plugin.
        add_action('archive_blog', [$this, 'recordArchivedSiteTimestamp']);
        add_action('unarchive_blog', [$this, 'clearArchivedSiteTimestamp']);
        add_action('make_delete_blog', [$this, 'recordDeletedSiteTimestamp']);
        add_action('make_undelete_blog', [$this, 'clearDeletedSiteTimestamp']);
        // Website membership is defined by <prefix><id>_capabilities user
        // meta. These hooks also fire for user deletion and for changes
        // outside the MSM screens.
        add_action('user_register', [$this, 'flushUsersWithoutWebsiteMembershipCount']);
        add_action('wpmu_delete_user', [$this, 'flushUsersWithoutWebsiteMembershipCount']);
        add_action('deleted_user', [$this, 'flushUsersWithoutWebsiteMembershipCount']);
        add_action('granted_super_admin', [$this, 'flushUsersWithoutWebsiteMembershipCount']);
        add_action('revoked_super_admin', [$this, 'flushUsersWithoutWebsiteMembershipCount']);
        add_action('added_user_meta', [$this, 'flushUsersWithoutWebsiteMembershipCountOnMetaChange'], 10, 3);
        add_action('deleted_user_meta', [$this, 'flushUsersWithoutWebsiteMembershipCountOnMetaChange'], 10, 3);

        if (!is_admin()) {
            return;
        }

        add_action('admin_menu', [$this, 'registerMenu'], 999);
        add_action('network_admin_menu', [$this, 'registerNetworkMenu'], 999);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        add_action('admin_enqueue_scripts', [$this, 'enqueueAdminBarStyles']);
        add_action('admin_bar_menu', [$this, 'addAdminBarMenu'], 35);
        add_filter('wp_redirect', [$this, 'redirectNetworkUsersDeleteToMsm'], 10, 2);
        add_filter('user_has_cap', [$this, 'filterUserHasCap'], 20, 4);
        add_filter('admin_body_class', [$this, 'filterAdminBodyClass']);
        add_action('wp_ajax_rrze_msm_save_widget_order', [$this, 'ajaxSaveWidgetOrder']);
        add_action('wp_ajax_rrze_msm_search_sites', [$this, 'ajaxSearchSites']);
        add_action('wp_ajax_rrze_msm_search_plugins', [$this, 'ajaxSearchPlugins']);
        add_action('wp_ajax_rrze_msm_search_themes', [$this, 'ajaxSearchThemes']);
        add_action('wp_ajax_rrze_msm_search_site_media', [$this, 'ajaxSearchSiteMedia']);
        add_action('wp_ajax_rrze_msm_get_site_storage_analysis_status', [$this, 'ajaxGetSiteStorageAnalysisStatus']);
        add_action('wp_ajax_rrze_msm_run_full_data_cleanup_batch', [$this, 'ajaxRunFullDataCleanupBatch']);
        add_action('admin_post_rrze_multisite_manager_save_views', [$this, 'saveViews']);
        add_action('admin_post_rrze_multisite_manager_site_status', [$this, 'handleSiteStatusAction']);
        add_action('admin_post_rrze_multisite_manager_site_permanent_delete', [$this, 'handleSitePermanentDelete']);
        add_action('admin_post_rrze_multisite_manager_update_site_monitoring_status', [$this, 'handleSiteMonitoringStatusUpdate']);
        add_action('admin_post_rrze_multisite_manager_delete_site_option', [$this, 'handleSiteOptionDelete']);
        add_action('admin_post_rrze_multisite_manager_update_site_option', [$this, 'handleSiteOptionUpdate']);
        add_action('admin_post_rrze_multisite_manager_download_site_option', [$this, 'handleSiteOptionDownload']);
        add_action('admin_post_rrze_multisite_manager_delete_site_option_group', [$this, 'handleSiteOptionGroupDelete']);
        add_action('admin_post_rrze_multisite_manager_delete_orphan_file', [$this, 'handleOrphanFileDelete']);
        add_action('admin_post_rrze_multisite_manager_delete_plugin_folder', [$this, 'handlePluginFolderDelete']);
        add_action('admin_post_rrze_multisite_manager_request_site_storage_analysis', [$this, 'requestSiteStorageAnalysis']);
        add_action('admin_post_rrze_multisite_manager_request_shortcode_block_analysis', [$this, 'requestShortcodeBlockAnalysis']);
        add_action('admin_post_rrze_multisite_manager_network_users_bulk', [$this, 'handleNetworkUsersBulkAction']);
        add_action('admin_post_rrze_multisite_manager_delete_post_type_entries', [$this, 'handlePostTypeDelete']);
        add_action('admin_post_rrze_multisite_manager_deactivate_site_plugin', [$this, 'handleSitePluginDeactivate']);
        add_action('admin_post_rrze_multisite_manager_activate_site_theme', [$this, 'handleSiteThemeActivate']);
        add_action('admin_post_rrze_multisite_manager_enable_site_theme', [$this, 'handleSiteThemeEnable']);
        add_action('admin_post_rrze_multisite_manager_response_sampling', [$this, 'handleResponseSampling']);
        add_action('admin_post_rrze_multisite_manager_environment_export', [$this, 'handleEnvironmentExport']);
        add_action('admin_post_rrze_multisite_manager_database_latency', [$this, 'handleDatabaseLatencyProbe']);
        add_action('admin_post_rrze_multisite_manager_toggle_network_audit_plugin', [$this, 'handleNetworkAuditPluginToggle']);
        add_action('admin_action_rrze_multisite_manager_enable_selected_network_audit_plugins', [$this, 'handleNetworkAuditPluginBulkToggle']);
        add_action('admin_action_rrze_multisite_manager_disable_selected_network_audit_plugins', [$this, 'handleNetworkAuditPluginBulkToggle']);
        add_action('network_admin_edit_rrze_multisite_manager_save_views', [$this, 'saveViews']);
        add_action('network_admin_edit_rrze_multisite_manager_site_status', [$this, 'handleSiteStatusAction']);
        add_action('network_admin_edit_rrze_multisite_manager_site_permanent_delete', [$this, 'handleSitePermanentDelete']);
        add_action('network_admin_edit_rrze_multisite_manager_update_site_monitoring_status', [$this, 'handleSiteMonitoringStatusUpdate']);
        add_action('network_admin_edit_rrze_multisite_manager_delete_site_option', [$this, 'handleSiteOptionDelete']);
        add_action('network_admin_edit_rrze_multisite_manager_update_site_option', [$this, 'handleSiteOptionUpdate']);
        add_action('network_admin_edit_rrze_multisite_manager_download_site_option', [$this, 'handleSiteOptionDownload']);
        add_action('network_admin_edit_rrze_multisite_manager_delete_site_option_group', [$this, 'handleSiteOptionGroupDelete']);
        add_action('network_admin_edit_rrze_multisite_manager_delete_post_type_entries', [$this, 'handlePostTypeDelete']);
        add_action('network_admin_edit_rrze_multisite_manager_deactivate_site_plugin', [$this, 'handleSitePluginDeactivate']);
        add_action('network_admin_edit_rrze_multisite_manager_request_shortcode_block_analysis', [$this, 'requestShortcodeBlockAnalysis']);
    }

    public function recordArchivedSiteTimestamp(int $siteId): void {
        if ($siteId <= 0) {
            return;
        }

        update_site_meta($siteId, self::META_ARCHIVED_AT, current_time('mysql', true));
        $this->refreshDashboardSiteStatus($siteId);
    }

    public function clearArchivedSiteTimestamp(int $siteId): void {
        if ($siteId <= 0) {
            return;
        }

        delete_site_meta($siteId, self::META_ARCHIVED_AT);
        $this->refreshDashboardSiteStatus($siteId);
    }

    public function recordDeletedSiteTimestamp(int $siteId): void {
        if ($siteId <= 0) {
            return;
        }

        update_site_meta($siteId, self::META_DELETED_AT, current_time('mysql', true));
        $this->refreshDashboardSiteStatus($siteId);
    }

    public function clearDeletedSiteTimestamp(int $siteId): void {
        if ($siteId <= 0) {
            return;
        }

        delete_site_meta($siteId, self::META_DELETED_AT);
        $this->refreshDashboardSiteStatus($siteId);
    }

    protected function refreshDashboardSiteStatus(int $siteId): void {
        if ($this->metrics->refreshDashboardSiteStatus($siteId)) {
            return;
        }

        $this->metrics->clearCache();
        $this->metrics->queueDashboardRefresh();
    }

    public function registerMenu(): void {
        $menuSettings = $this->config->getMenuSettings();
        $pageTitle = (string)($menuSettings['page_title'] ?? __('RRZE Multisite Manager', 'rrze-multisite-manager'));
        $menuTitle = (string)($menuSettings['menu_title'] ?? __('Multisite Manager', 'rrze-multisite-manager'));
        $capability = (string)($menuSettings['capability'] ?? 'manage_network_options');
        $parentSlug = (string)($menuSettings['parent_slug'] ?? 'rrze-multisite-manager-dashboard');
        $dashboardSlug = (string)($menuSettings['dashboard_slug'] ?? 'rrze-multisite-manager-dashboard');
        $environmentOverviewSlug = (string)($menuSettings['environment_overview_slug'] ?? 'rrze-multisite-manager-environment-overview');
        $siteOverviewSlug = (string)($menuSettings['site_overview_slug'] ?? 'rrze-multisite-manager-site-overview');
        $usersSlug = 'rrze-multisite-manager-users';
        $networkUsersDeleteSlug = 'rrze-multisite-manager-users-confirm-delete';
        $pluginOverviewSlug = (string)($menuSettings['plugin_overview_slug'] ?? 'rrze-multisite-manager-plugin-overview');
        $pluginDetailsSlug = (string)($menuSettings['plugin_details_slug'] ?? 'rrze-multisite-manager-plugin-details');
        $themeOverviewSlug = (string)($menuSettings['theme_overview_slug'] ?? 'rrze-multisite-manager-theme-overview');
        $themeDetailsSlug = (string)($menuSettings['theme_details_slug'] ?? 'rrze-multisite-manager-theme-details');
        $siteDetailsSlug = (string)($menuSettings['site_details_slug'] ?? 'rrze-multisite-manager-site-details');
        $siteStorageAnalysisSlug = (string)($menuSettings['site_storage_analysis_slug'] ?? 'rrze-multisite-manager-site-storage-analysis');
        $siteStorageAnalysisMediaSlug = (string)($menuSettings['site_storage_analysis_media_slug'] ?? 'rrze-multisite-manager-media-storage-analysis');
        $shortcodeBlockAnalysisSlug = (string)($menuSettings['shortcode_block_analysis_slug'] ?? 'rrze-multisite-manager-shortcodes-blocks');
        $shortcodeBlockAnalysisToolsSlug = (string)($menuSettings['shortcode_block_analysis_tools_slug'] ?? 'rrze-multisite-manager-shortcodes-blocks-tools');
        $siteStatusSlug = (string)($menuSettings['site_status_slug'] ?? 'rrze-multisite-manager-site-status');
        $monitoringSlug = (string)($menuSettings['monitoring_slug'] ?? 'rrze-multisite-manager-monitoring');
        $settingsSlug = $this->settings->getSettingsSlug();

        // Superadmins retain the network-wide MSM menu, but must also see the
        // local Tools entries to verify the exact view of website admins.
        if (!is_network_admin() && (is_super_admin() || current_user_can('manage_options'))) {
            $showRequestNotice = $this->config->shouldShowLocalAnalysisRequestNotice();
            $currentSiteId = get_current_blog_id();

            if ((is_super_admin() || current_user_can('upload_files')) && ($showRequestNotice || $this->hasLocalStorageAnalysis($currentSiteId))) {
                $this->pageHooks[] = add_management_page(
                    __('Storage Analysis', 'rrze-multisite-manager'),
                    __('Storage Analysis', 'rrze-multisite-manager'),
                    'manage_options',
                    $siteStorageAnalysisMediaSlug,
                    [$this, 'renderSiteStorageAnalysisPage']
                );
            }

            if ($showRequestNotice || $this->hasLocalShortcodeBlockAnalysis($currentSiteId)) {
                $this->pageHooks[] = add_management_page(
                    __('Shortcodes and Blocks', 'rrze-multisite-manager'),
                    __('Shortcodes and Blocks', 'rrze-multisite-manager'),
                    'manage_options',
                    $shortcodeBlockAnalysisToolsSlug,
                    [$this, 'renderShortcodeBlockAnalysisPage']
                );
            }
        }

        if (is_network_admin() || !$this->currentUserCanAccessManager()) {
            return;
        }

        // The central manager is deliberately registered only in the main
        // site's dashboard. Site-specific analysis pages above remain local
        // under Tools so administrators can still access their own results.
        if (!is_main_site()) {
            return;
        }

        $this->pageHooks[] = add_menu_page(
            $pageTitle,
            $menuTitle,
            $capability,
            $parentSlug,
            [$this, 'renderDashboardPage'],
            'dashicons-superhero',
            99999
        );

        $this->pageHooks[] = add_submenu_page(
            $parentSlug,
            __('Dashboard', 'rrze-multisite-manager'),
            __('Dashboard', 'rrze-multisite-manager'),
            $capability,
            $dashboardSlug,
            [$this, 'renderDashboardPage']
        );

        $this->pageHooks[] = add_submenu_page(
            $parentSlug,
            __('Website Overview', 'rrze-multisite-manager'),
            __('Website Overview', 'rrze-multisite-manager'),
            $capability,
            $siteOverviewSlug,
            [$this, 'renderSiteOverviewPage']
        );

        $this->pageHooks[] = add_submenu_page(
            $parentSlug,
            __('Website Details', 'rrze-multisite-manager'),
            __('Website Details', 'rrze-multisite-manager'),
            $capability,
            $siteDetailsSlug,
            [$this, 'renderSiteDetailsPage']
        );

        $this->pageHooks[] = add_submenu_page(
            $parentSlug,
            __('Plugin Overview', 'rrze-multisite-manager'),
            __('Plugin Overview', 'rrze-multisite-manager'),
            $capability,
            $pluginOverviewSlug,
            [$this, 'renderPluginOverviewPage']
        );

        $this->pageHooks[] = add_submenu_page(
            $parentSlug,
            __('Plugin Details', 'rrze-multisite-manager'),
            __('Plugin Details', 'rrze-multisite-manager'),
            $capability,
            $pluginDetailsSlug,
            [$this, 'renderPluginDetailsPage']
        );

        $this->pageHooks[] = add_submenu_page(
            $parentSlug,
            __('Theme Overview', 'rrze-multisite-manager'),
            __('Theme Overview', 'rrze-multisite-manager'),
            $capability,
            $themeOverviewSlug,
            [$this, 'renderThemeOverviewPage']
        );

        $this->pageHooks[] = add_submenu_page(
            $parentSlug,
            __('Theme Details', 'rrze-multisite-manager'),
            __('Theme Details', 'rrze-multisite-manager'),
            $capability,
            $themeDetailsSlug,
            [$this, 'renderThemeDetailsPage']
        );

        $this->pageHooks[] = add_submenu_page(
            null,
            __('Change site status', 'rrze-multisite-manager'),
            __('Change site status', 'rrze-multisite-manager'),
            $capability,
            $siteStatusSlug,
            [$this, 'renderSiteStatusPage']
        );

        $this->pageHooks[] = add_submenu_page(
            $parentSlug,
            __('Storage Analysis', 'rrze-multisite-manager'),
            __('Storage Analysis', 'rrze-multisite-manager'),
            $capability,
            $siteStorageAnalysisSlug,
            [$this, 'renderSiteStorageAnalysisPage']
        );

        if ($this->currentUserCanUseNetworkAdminFeatures()) {
            $this->pageHooks[] = add_submenu_page(
                $parentSlug,
                __('Shortcodes and Blocks', 'rrze-multisite-manager'),
                __('Shortcodes and Blocks', 'rrze-multisite-manager'),
                $capability,
                $shortcodeBlockAnalysisSlug,
                [$this, 'renderShortcodeBlockAnalysisPage']
            );

            $this->networkUsersPageHook = (string)add_submenu_page(
                $parentSlug,
                __('Users', 'rrze-multisite-manager'),
                __('Users', 'rrze-multisite-manager'),
                $capability,
                $usersSlug,
                [$this, 'renderNetworkUsersPage']
            );
            $this->pageHooks[] = $this->networkUsersPageHook;

            $this->pageHooks[] = add_submenu_page(
                null,
                __('Delete Users', 'rrze-multisite-manager'),
                __('Delete Users', 'rrze-multisite-manager'),
                $capability,
                $networkUsersDeleteSlug,
                [$this, 'renderNetworkUsersDeleteConfirmationPage']
            );

            $this->pageHooks[] = add_submenu_page(
                $parentSlug,
                __('Monitoring', 'rrze-multisite-manager'),
                __('Monitoring', 'rrze-multisite-manager'),
                $capability,
                $monitoringSlug,
                [$this->settings, 'renderMonitoringPage']
            );

            $this->pageHooks[] = add_submenu_page(
                $parentSlug,
                __('System load', 'rrze-multisite-manager'),
                __('System load', 'rrze-multisite-manager'),
                $capability,
                $environmentOverviewSlug,
                [$this, 'renderEnvironmentOverviewPage']
            );

            $settingsPage = add_submenu_page(
                $parentSlug,
                __('Settings', 'rrze-multisite-manager'),
                __('Settings', 'rrze-multisite-manager'),
                $capability,
                $settingsSlug,
                [$this->settings, 'renderOptionsPage']
            );

            $this->pageHooks[] = $settingsPage;
            $this->settings->setOptionsPage((string)$settingsPage);
        }
    }

    public function registerNetworkMenu(): void {
        $menuSettings = $this->config->getMenuSettings();
        $pageTitle = (string)($menuSettings['page_title'] ?? __('RRZE Multisite Manager', 'rrze-multisite-manager'));
        $menuTitle = (string)($menuSettings['menu_title'] ?? __('Multisite Manager', 'rrze-multisite-manager'));
        $networkRedirectSlug = 'rrze-multisite-manager-network-redirect';

        if (!is_network_admin() || !$this->currentUserCanUseNetworkAdminFeatures()) {
            return;
        }

        $this->pageHooks[] = add_menu_page(
            $pageTitle,
            $menuTitle,
            'manage_network_options',
            $networkRedirectSlug,
            [$this, 'renderNetworkRedirectPage'],
            'dashicons-superhero',
            99999
        );
    }

    public function addAdminBarMenu(\WP_Admin_Bar $adminBar): void {
        $menuSettings = $this->config->getMenuSettings();
        $dashboardSlug = (string)($menuSettings['dashboard_slug'] ?? 'rrze-multisite-manager-dashboard');
        $menuTitle = (string)($menuSettings['menu_title'] ?? __('Multisite Manager', 'rrze-multisite-manager'));

        if (!is_multisite() || !is_admin_bar_showing() || !$this->currentUserCanAccessManager()) {
            return;
        }

        $adminBar->add_node([
            'id' => 'rrze-multisite-manager',
            'title' => '<span class="ab-icon dashicons dashicons-superhero" aria-hidden="true"></span><span class="ab-label">' . esc_html($menuTitle) . '</span>',
            'href' => add_query_arg(
                [
                    'page' => $dashboardSlug,
                ],
                get_admin_url(get_main_site_id(), 'admin.php')
            ),
            'meta' => [
                'title' => $menuTitle,
                'class' => 'rrze-msm-admin-bar-link',
            ],
        ]);
    }

    public function enqueueAssets(string $hookSuffix): void {
        if (!in_array($hookSuffix, $this->pageHooks, true)) {
            return;
        }

        $stylePath = $this->plugin->getPath('build/css/rrze-multisite-manager.css');
        $scriptPath = $this->plugin->getPath('build/js/rrze-multisite-manager.js');
        $styleVersion = $this->plugin->getVersion() . '.' . (string)(filemtime($stylePath) ?: 0);
        $scriptVersion = $this->plugin->getVersion() . '.' . (string)(filemtime($scriptPath) ?: 0);

        wp_enqueue_style(
            'rrze-multisite-manager-admin',
            $this->plugin->getUrl('build/css/rrze-multisite-manager.css'),
            [],
            $styleVersion
        );

        wp_enqueue_script(
            'rrze-multisite-manager-admin',
            $this->plugin->getUrl('build/js/rrze-multisite-manager.js'),
            ['jquery', 'jquery-ui-sortable'],
            $scriptVersion,
            true
        );

        wp_localize_script(
            'rrze-multisite-manager-admin',
            'rrzeMultisiteManagerAdmin',
            [
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'orderNonce' => wp_create_nonce('rrze-msm-save-widget-order'),
                'siteSearchNonce' => wp_create_nonce('rrze-msm-search-sites'),
                'pluginSearchNonce' => wp_create_nonce('rrze-msm-search-plugins'),
                'currentView' => $this->getCurrentViewSlug(),
                'currentMode' => $this->getColorMode(),
                'lightModeLabel' => __('Light Mode', 'rrze-multisite-manager'),
                'darkModeLabel' => __('Dark Mode', 'rrze-multisite-manager'),
                'siteDetailsBaseUrl' => $this->getSiteDetailsUrl(),
                'siteSearchBaseUrl' => $this->getCurrentSiteSearchBaseUrl(),
                'pluginDetailsBaseUrl' => $this->getPluginDetailsUrl(),
                'themeDetailsBaseUrl' => $this->getThemeDetailsUrl(),
                'siteSearchMinLength' => 3,
                'siteSearchNoResults' => __('No websites found.', 'rrze-multisite-manager'),
                'pluginSearchMinLength' => 3,
                'pluginSearchNoResults' => __('No plugins found.', 'rrze-multisite-manager'),
                'themeSearchNonce' => wp_create_nonce('rrze-msm-search-themes'),
                'themeSearchMinLength' => 3,
                'themeSearchNoResults' => __('No themes found.', 'rrze-multisite-manager'),
                'firstPageLabel' => __('First page', 'rrze-multisite-manager'),
                'previousPageLabel' => __('Previous page', 'rrze-multisite-manager'),
                'nextPageLabel' => __('Next page', 'rrze-multisite-manager'),
                'lastPageLabel' => __('Last page', 'rrze-multisite-manager'),
                'siteMediaSearchNonce' => wp_create_nonce('rrze-msm-search-site-media'),
                'siteMediaSearchMinLength' => 3,
                'siteMediaSearchNoResults' => __('No media files found.', 'rrze-multisite-manager'),
                'siteMediaSearchResultsFound' => __('media files found.', 'rrze-multisite-manager'),
                'siteMediaSearchRunning' => __('Searching media library ...', 'rrze-multisite-manager'),
                'siteMediaSearchFailed' => __('The media library could not be searched.', 'rrze-multisite-manager'),
                'siteStorageAnalysisNonce' => wp_create_nonce('rrze-msm-site-storage-analysis'),
                'fullDataCleanupNonce' => wp_create_nonce('rrze-msm-full-data-cleanup'),
                'siteStorageOrphanAnalysisNonce' => wp_create_nonce('rrze-msm-site-storage-orphan-analysis'),
                'siteStorageStatusNonce' => wp_create_nonce('rrze-msm-site-storage-status'),
                'siteStorageAnalysisCompleted' => __('The storage analysis is complete. The page is being reloaded.', 'rrze-multisite-manager'),
                'siteStorageAnalysisFailed' => __('The storage analysis could not be completed.', 'rrze-multisite-manager'),
                'selectFileFirst' => __('Please select at least one file first.', 'rrze-multisite-manager'),
                'selectedFiles' => __('selected files', 'rrze-multisite-manager'),
                'storageAnalysisRunning' => __('Analysis running ...', 'rrze-multisite-manager'),
                'storageAnalysisRefresh' => __('Refresh analysis', 'rrze-multisite-manager'),
                'storageAnalysisStart' => __('Start analysis', 'rrze-multisite-manager'),
                'storageOrphanAnalysisRunning' => __('Orphan check running ...', 'rrze-multisite-manager'),
                'storageOrphanAnalysisStart' => __('Start orphan check', 'rrze-multisite-manager'),
                'fullDataCleanupProgress' => __('Websites processed: %1$s of %2$s', 'rrze-multisite-manager'),
                'fullDataCleanupDeleted' => __('Deleted so far: %1$s transient values, %2$s timeout rows, %3$s website options.', 'rrze-multisite-manager'),
                'fullDataCleanupFailed' => __('The cleanup request failed. Retrying shortly.', 'rrze-multisite-manager'),
                'fullDataCleanupCompleted' => __('Fertig: Die Bereinigung ist abgeschlossen. Speicheranalysen und Dashboard-Metriken können nun wieder manuell gestartet werden.', 'rrze-multisite-manager'),
            ]
        );
    }

    public function filterAdminBodyClass(string $classes): string {
        return trim($classes . ' rrze-msm-admin rrze-msm-mode-' . $this->getColorMode());
    }

    public function enqueueAdminBarStyles(): void {
        if (!$this->currentUserCanAccessManager()) {
            return;
        }

        $stylePath = $this->plugin->getPath('build/css/rrze-multisite-manager-admin-bar.css');

        wp_enqueue_style(
            'rrze-multisite-manager-admin-bar',
            $this->plugin->getUrl('build/css/rrze-multisite-manager-admin-bar.css'),
            [],
            $this->plugin->getVersion() . '.' . (string)(filemtime($stylePath) ?: 0)
        );
    }

    public function filterUserHasCap(array $allcaps, array $caps, array $args, \WP_User $user): array {
        unset($caps, $args);

        if ((int)$user->ID <= 0) {
            return $allcaps;
        }

        if (is_super_admin((int)$user->ID)
            || !empty($allcaps['rrze_websupport_read_multisite_manager'])
            || !empty($allcaps['rrze_multisite_manager_read'])
            || !empty($allcaps['rrze_websupport_site_admin'])
            || !empty($allcaps['websupport'])) {
            $allcaps['rrze_multisite_manager_access'] = true;
        }

        return $allcaps;
    }

    public function renderDashboardPage(): void {
        if (!$this->currentUserCanAccessManager()) {
            wp_die(esc_html__('You are not allowed to view this page.', 'rrze-multisite-manager'));
        }

        $dashboardData = $this->metrics->getDashboardData();
        $dashboardData['site_table_default_limit'] = max(1, (int)$this->settings->getOption('dashboard', 'activity_site_limit', 10));
        $metricsStatus = $this->metrics->getDashboardDataStatus();
        $metricsLastRunLabel = !empty($metricsStatus['last_run_timestamp'])
            ? wp_date('d.m.Y H:i', (int)$metricsStatus['last_run_timestamp'])
            : __('No metrics run yet', 'rrze-multisite-manager');
        $availabilityLastRunTimestamp = max(
            (int)($metricsStatus['operational_status_updated_at_timestamp'] ?? 0),
            (new MonitoringService($this->plugin, $this->config))->getLastCompletedRunTimestamp()
        );
        $availabilityLastRunLabel = $availabilityLastRunTimestamp > 0
            ? wp_date('d.m.Y H:i', $availabilityLastRunTimestamp)
            : __('No availability check yet', 'rrze-multisite-manager');
        $widgets = $this->getWidgetInstances();
        $views = $this->viewManager->getViews(array_keys($widgets));
        $currentView = $this->viewManager->getCurrentView($views, 'default');
        $selectedWidgets = $this->sortWidgetsForUser(
            $this->filterWidgetsForView($widgets, $currentView['widgets']),
            (string)$currentView['slug']
        );
        $widgetMarkup = [];
        $widget = null;
        $widgetId = '';
        $viewWidths = is_array($currentView['widths'] ?? null) ? $currentView['widths'] : [];
        $userWidths = $this->getUserWidgetWidths((string)$currentView['slug']);
        $viewWidth = '';

        if (!empty($metricsStatus['has_data'])) {
            foreach ($selectedWidgets as $widgetId => $widget) {
                $viewWidth = (string)($viewWidths[$widgetId] ?? '');
                $widgetMarkup[] = $widget->render(
                    $this->template,
                    $dashboardData,
                    $widget->resolveWidth((string)($userWidths[$widgetId] ?? ''), $viewWidth),
                    $viewWidth
                );
            }
        }

        echo $this->template->render(
            'dashboard-page',
            [
                'views' => $views,
                'current_view_slug' => (string)$currentView['slug'],
                'current_view_label' => (string)$currentView['label'],
                'dashboard_url' => $this->getDashboardUrl(),
                'views_url' => $this->currentUserCanUseNetworkAdminFeatures() ? $this->getSettingsUrl('views') : '',
                'widget_markup' => $widgetMarkup,
                'mode_class' => 'rrze-msm-mode-' . $this->getColorMode(),
                'mode_toggle_label' => $this->getModeToggleLabel(),
                'metrics_last_run_label' => $metricsLastRunLabel,
                'availability_last_run_label' => $availabilityLastRunLabel,
                'metrics_has_data' => !empty($metricsStatus['has_data']),
                'metrics_missing_notice_html' => empty($metricsStatus['has_data']) ? $this->renderMissingMetricsNoticeHtml() : '',
            ],
            $this
        );
    }

    public function renderNetworkRedirectPage(): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to view this page.', 'rrze-multisite-manager'));
        }

        $targetUrl = $this->getMainSiteDashboardUrl();

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('Redirecting to the Multisite Manager', 'rrze-multisite-manager') . '</h1>';
        echo '<p>' . esc_html__('You are being redirected to the main instance of the Multisite Manager.', 'rrze-multisite-manager') . '</p>';
        echo '<p><a class="button button-primary" href="' . esc_url($targetUrl) . '">' . esc_html__('Switch to the Multisite Manager now', 'rrze-multisite-manager') . '</a></p>';
        echo '<meta http-equiv="refresh" content="0;url=' . esc_url($targetUrl) . '">';
        echo '<script>window.location.replace(' . wp_json_encode($targetUrl) . ');</script>';
        echo '</div>';
        exit;
    }

    /**
     * Renders the Core multisite user table with MSM-specific views. The
     * layout follows the website and plugin overviews: title and "Stand"
     * on the page background, filter buttons and table in a content panel.
     */
    public function renderNetworkUsersPage(): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to view this page.', 'rrze-multisite-manager'));
        }

        if (!class_exists('WP_MS_Users_List_Table')) {
            require_once ABSPATH . 'wp-admin/includes/class-wp-ms-users-list-table.php';
        }

        $wordfenceActive = $this->isWordfenceActive();
        $legacyActivity = $this->getLegacyUserActivityInfo();
        $orphanedFilterAvailable = $wordfenceActive || $legacyActivity['count'] > 0;
        $orphanedSources = [];
        $filter = isset($_GET['rrze_msm_user_filter'])
            ? sanitize_key((string)wp_unslash($_GET['rrze_msm_user_filter']))
            : NetworkUsersListTable::FILTER_ALL;
        $allowedFilters = [NetworkUsersListTable::FILTER_WITHOUT_MEMBERSHIP];

        if ($orphanedFilterAvailable) {
            $allowedFilters[] = NetworkUsersListTable::FILTER_ORPHANED;
        }

        $filter = in_array($filter, $allowedFilters, true) ? $filter : NetworkUsersListTable::FILTER_ALL;
        $role = isset($_GET['role']) ? sanitize_key((string)wp_unslash($_GET['role'])) : '';
        $role = $filter === NetworkUsersListTable::FILTER_ALL && $role === 'super' ? 'super' : '';
        $currentView = $role === 'super' ? 'super' : $filter;
        $baseUrl = remove_query_arg(['rrze_msm_user_filter', 'role', 'paged', 's'], $this->getNetworkUsersUrl());
        $withoutMembership = $this->getUsersWithoutWebsiteMembershipCountData();
        $cutoffs = $this->getOrphanedUserCutoffs();
        $views = [
            [
                'slug' => NetworkUsersListTable::FILTER_ALL,
                'label' => __('All users', 'rrze-multisite-manager'),
                'count' => (int)get_user_count(),
                'class' => 'rrze-msm-tab-all',
                'url' => $baseUrl,
            ],
            [
                'slug' => 'super',
                'label' => __('Super administrators', 'rrze-multisite-manager'),
                'count' => count(get_super_admins()),
                'class' => '',
                'url' => add_query_arg(['role' => 'super'], $baseUrl),
            ],
            [
                'slug' => NetworkUsersListTable::FILTER_WITHOUT_MEMBERSHIP,
                'label' => __('Without website assignment', 'rrze-multisite-manager'),
                'count' => $withoutMembership['count'],
                'class' => 'rrze-msm-status-archive',
                'url' => add_query_arg(['rrze_msm_user_filter' => NetworkUsersListTable::FILTER_WITHOUT_MEMBERSHIP], $baseUrl),
            ],
        ];
        $view = [];
        $table = null;

        if ($orphanedFilterAvailable) {
            $views[] = [
                'slug' => NetworkUsersListTable::FILTER_ORPHANED,
                'label' => __('Orphaned accounts', 'rrze-multisite-manager'),
                'count' => $this->getOrphanedUsersCount($cutoffs),
                'class' => 'rrze-msm-status-blocked',
                'url' => add_query_arg(['rrze_msm_user_filter' => NetworkUsersListTable::FILTER_ORPHANED], $baseUrl),
            ];
        }

        $table = new NetworkUsersListTable(
            $filter,
            $cutoffs['login'],
            $cutoffs['registered'],
            max(1, (int)$this->settings->getOption('dashboard', 'activity_site_limit', 10))
        );
        $table->prepare_items();

        echo '<div class="wrap rrze-multisite-manager-admin rrze-msm-mode-' . esc_attr($this->getColorMode()) . '">';
        echo '<div class="rrze-msm-page-shell">';
        echo '<div class="rrze-msm-page-header"><div>';
        echo '<h1>' . esc_html__('Users', 'rrze-multisite-manager') . '</h1>';
        echo '</div><div class="rrze-msm-header-controls">';
        echo '<button type="button" class="button button-secondary rrze-msm-mode-toggle" data-next-mode="' . esc_attr($this->getColorMode() === 'dark' ? 'light' : 'dark') . '">' . esc_html($this->getModeToggleLabel()) . '</button>';
        echo '</div></div>';
        echo '<p class="rrze-msm-metrics-status">' . esc_html__('Stand:', 'rrze-multisite-manager') . ' ' . esc_html(wp_date('d.m.Y H:i', $withoutMembership['time'])) . '</p>';

        if (isset($_GET['rrze_msm_users_deleted']) && $_GET['rrze_msm_users_deleted'] === '1') {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('The selected users have been deleted.', 'rrze-multisite-manager') . '</p></div>';
        }

        echo '<section class="rrze-msm-widget rrze-msm-widget-span-12 rrze-msm-site-overview-page-section rrze-msm-network-users-section">';
        echo '<nav class="rrze-msm-overview-tabs" aria-label="' . esc_attr__('User filter', 'rrze-multisite-manager') . '">';

        foreach ($views as $view) {
            echo '<a class="' . esc_attr(trim('rrze-msm-overview-tab ' . $view['class'] . ($currentView === $view['slug'] ? ' is-active' : ''))) . '"'
                . ($currentView === $view['slug'] ? ' aria-current="page"' : '')
                . ' href="' . esc_url($view['url']) . '">';
            echo '<span>' . esc_html($view['label']) . '</span>';
            echo '<strong>(' . esc_html(number_format_i18n($view['count'])) . ')</strong>';
            echo '</a>';
        }

        echo '</nav>';

        if ($filter === NetworkUsersListTable::FILTER_ORPHANED) {
            if ($wordfenceActive) {
                $orphanedSources[] = __('Wordfence login records', 'rrze-multisite-manager');
            }

            if ($legacyActivity['count'] > 0) {
                $orphanedSources[] = sprintf(
                    /* translators: %s: date of the newest recorded activity. */
                    __('activity log of the former rrze-netzwerk-audit plugin (recorded until %s)', 'rrze-multisite-manager'),
                    wp_date((string)get_option('date_format'), $legacyActivity['latest'])
                );
            }

            echo '<p class="description">' . esc_html(sprintf(
                /* translators: 1: number of months since registration, 2: number of months since the last login or activity, 3: list of data sources. */
                __('Users without website assignment who registered more than %1$d months ago and whose last recorded login or activity is more than %2$d months ago or was never recorded. Sources: %3$s. The periods are set under Settings > General > Users. The count is updated at least once per hour.', 'rrze-multisite-manager'),
                max(1, (int)$this->settings->getOption('users', 'orphaned_minimum_age_months', 12)),
                max(1, (int)$this->settings->getOption('users', 'orphaned_inactive_months', 12)),
                wp_sprintf('%l', $orphanedSources)
            )) . '</p>';

            if ($legacyActivity['count'] > 0 && $legacyActivity['latest'] < $cutoffs['login']) {
                echo '<div class="notice notice-warning inline"><p>' . esc_html(sprintf(
                    /* translators: 1: date of the newest legacy activity record, 2: inactivity cut-off date. */
                    __('The activity log of rrze-netzwerk-audit ends on %1$s, before the inactivity cut-off of %2$s. It therefore no longer keeps any account out of this list.', 'rrze-multisite-manager'),
                    wp_date((string)get_option('date_format'), $legacyActivity['latest']),
                    wp_date((string)get_option('date_format'), $cutoffs['login'])
                )) . '</p></div>';
            }
        }

        echo '<form method="get" class="search-form">';
        echo '<input type="hidden" name="page" value="rrze-multisite-manager-users">';

        if ($role === 'super') {
            echo '<input type="hidden" name="role" value="super">';
        }

        if ($filter !== NetworkUsersListTable::FILTER_ALL) {
            echo '<input type="hidden" name="rrze_msm_user_filter" value="' . esc_attr($filter) . '">';
        }

        echo '<input type="hidden" name="' . esc_attr(NetworkUsersListTable::PER_PAGE_PARAMETER) . '" value="' . esc_attr((string)$table->getPerPage()) . '">';

        $table->search_box(__('Search users', 'rrze-multisite-manager'), 'rrze-msm-network-users');
        echo '</form>';
        echo '<form id="rrze-msm-network-user-list" action="' . esc_url(admin_url('admin-post.php')) . '" method="post">';
        echo '<input type="hidden" name="action" value="rrze_multisite_manager_network_users_bulk">';
        wp_nonce_field('rrze_multisite_manager_network_users_bulk', 'rrze_msm_network_users_bulk_nonce');
        $table->display();
        echo '</form>';
        echo '</section>';
        echo '</div></div>';
    }

    /** Stores selected users and redirects to the regular confirmation screen. */
    public function handleNetworkUsersBulkAction(): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures() || !current_user_can('delete_users')) {
            wp_die(esc_html__('You are not allowed to manage users.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_network_users_bulk', 'rrze_msm_network_users_bulk_nonce');

        $action = '';

        foreach (['rrze_msm_bulk_action', 'rrze_msm_bulk_action2'] as $actionField) {
            if (!isset($_POST[$actionField])) {
                continue;
            }

            $selectedAction = sanitize_key((string)wp_unslash($_POST[$actionField]));

            if ($selectedAction !== '' && $selectedAction !== '-1') {
                $action = $selectedAction;
                break;
            }
        }

        $userIds = isset($_POST['allusers']) && is_array($_POST['allusers'])
            ? array_values(array_unique(array_filter(array_map('absint', wp_unslash($_POST['allusers'])))))
            : [];

        if ($action !== 'delete' || empty($userIds)) {
            wp_safe_redirect($this->getNetworkUsersUrl());
            exit;
        }

        $token = wp_generate_uuid4();
        set_site_transient(
            $this->getNetworkUsersDeleteConfirmationTransientKey($token),
            [
                'user_id' => get_current_user_id(),
                'user_ids' => $userIds,
            ],
            5 * MINUTE_IN_SECONDS
        );

        wp_safe_redirect(add_query_arg([
            'page' => 'rrze-multisite-manager-users-confirm-delete',
            'token' => $token,
        ], $this->getAdminPageBaseUrl()));
        exit;
    }

    /** Renders the Core network-user confirmation in a valid admin screen context. */
    public function renderNetworkUsersDeleteConfirmationPage(): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures() || !current_user_can('delete_users')) {
            wp_die(esc_html__('You are not allowed to manage users.', 'rrze-multisite-manager'));
        }

        $token = isset($_GET['token']) ? sanitize_text_field((string)wp_unslash($_GET['token'])) : '';
        $confirmation = $token !== ''
            ? get_site_transient($this->getNetworkUsersDeleteConfirmationTransientKey($token))
            : false;

        if (!is_array($confirmation)
            || (int)($confirmation['user_id'] ?? 0) !== get_current_user_id()
            || empty($confirmation['user_ids'])
            || !is_array($confirmation['user_ids'])
        ) {
            wp_die(esc_html__('The user deletion request has expired. Please select the users again.', 'rrze-multisite-manager'));
        }

        delete_site_transient($this->getNetworkUsersDeleteConfirmationTransientKey($token));
        require_once ABSPATH . 'wp-admin/includes/ms.php';

        // confirm_delete_users() has a relative action for the standard
        // Network Admin screen. This MSM page uses admin.php instead.
        ob_start();
        confirm_delete_users(array_map('absint', $confirmation['user_ids']));
        $confirmationMarkup = (string)ob_get_clean();
        $confirmationMarkup = (string)preg_replace(
            '#(<form\\b[^>]*\\baction\\s*=\\s*)([\'\"])users\\.php\\?action=dodelete\\2#i',
            '$1"' . esc_url(network_admin_url('users.php?action=dodelete')) . '"',
            $confirmationMarkup
        );
        $confirmationMarkup = (string)preg_replace(
            '#</form>#i',
            wp_nonce_field('rrze_msm_network_users_delete_return', 'rrze_msm_network_users_delete_return_nonce', true, false) . '</form>',
            $confirmationMarkup,
            1
        );

        echo '<div class="wrap rrze-multisite-manager-admin rrze-msm-mode-' . esc_attr($this->getColorMode()) . '">';
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Core confirmation markup is escaped by confirm_delete_users().
        echo $confirmationMarkup;
        echo '</div>';
    }

    /** Redirects a Core user-deletion completion back to the MSM user overview. */
    public function redirectNetworkUsersDeleteToMsm(string $location, int $status): string {
        unset($status);

        if (!is_admin()
            || !isset($_POST['rrze_msm_network_users_delete_return_nonce'])
            || !wp_verify_nonce(
                sanitize_text_field(wp_unslash($_POST['rrze_msm_network_users_delete_return_nonce'])),
                'rrze_msm_network_users_delete_return'
            )
            || !current_user_can('manage_network_users')
            || !current_user_can('delete_users')
        ) {
            return $location;
        }

        $coreUsersUrl = network_admin_url('users.php');
        if (strpos($location, $coreUsersUrl) !== 0) {
            return $location;
        }

        return add_query_arg(
            [
                'rrze_msm_users_deleted' => '1',
            ],
            $this->getNetworkUsersUrl()
        );
    }

    public function renderSiteOverviewPage(): void {
        $dashboardData = [];
        $widget = null;
        $currentTab = isset($_GET['tab']) ? sanitize_key((string)$_GET['tab']) : 'all';
        $statusFilter = isset($_GET['site_status']) ? sanitize_key((string)wp_unslash($_GET['site_status'])) : '';
        $summary = [];
        $tabs = [];
        $tabTables = [];
        $metricsStatus = [];
        $networkAuditRedirectUrl = '';

        if (!$this->currentUserCanAccessManager()) {
            wp_die(esc_html__('You are not allowed to view this page.', 'rrze-multisite-manager'));
        }

        $dashboardData = $this->metrics->getDashboardData();
        $dashboardData['site_table_default_limit'] = max(1, (int)$this->settings->getOption('dashboard', 'activity_site_limit', 10));
        $metricsStatus = $this->metrics->getDashboardDataStatus();
        $widget = new SiteOverviewWidget($this->plugin, $this->config);
        $siteSearch = $widget->getSiteSearchTerm('site_overview_search');
        $summary = is_array($dashboardData['summary'] ?? null) ? $dashboardData['summary'] : [];

        if (!in_array($currentTab, ['all', 'active', 'archived', 'blocked', 'deleted', 'provisioning', 'dns-missing', 'unreachable'], true)) {
            $currentTab = 'all';
        }

        if (!in_array($statusFilter, ['public', 'not-public', 'automatic', 'retired'], true)) {
            $statusFilter = '';
        }

        $tabs = [
            [
                'slug' => 'all',
                'label' => __('All websites', 'rrze-multisite-manager'),
                'count' => (int)($summary['total_sites'] ?? 0),
                'class' => 'rrze-msm-tab-all',
                'url' => add_query_arg(
                    [
                        'page' => (string)($this->config->getMenuSettings()['site_overview_slug'] ?? 'rrze-multisite-manager-site-overview'),
                        'tab' => 'all',
                    ],
                    $this->getAdminPageBaseUrl()
                ),
            ],
            [
                'slug' => 'active',
                'label' => __('Active websites', 'rrze-multisite-manager'),
                'count' => (int)($summary['active_sites'] ?? 0),
                'class' => 'rrze-msm-status-active',
                'url' => add_query_arg(
                    [
                        'page' => (string)($this->config->getMenuSettings()['site_overview_slug'] ?? 'rrze-multisite-manager-site-overview'),
                        'tab' => 'active',
                    ],
                    $this->getAdminPageBaseUrl()
                ),
            ],
            [
                'slug' => 'archived',
                'label' => __('Archived websites', 'rrze-multisite-manager'),
                'count' => (int)($summary['archived_sites'] ?? 0),
                'class' => 'rrze-msm-status-archive',
                'url' => add_query_arg(
                    [
                        'page' => (string)($this->config->getMenuSettings()['site_overview_slug'] ?? 'rrze-multisite-manager-site-overview'),
                        'tab' => 'archived',
                    ],
                    $this->getAdminPageBaseUrl()
                ),
            ],
            [
                'slug' => 'blocked',
                'label' => __('Blocked websites', 'rrze-multisite-manager'),
                'count' => (int)($summary['spam_sites'] ?? 0),
                'class' => 'rrze-msm-status-blocked',
                'url' => add_query_arg(
                    [
                        'page' => (string)($this->config->getMenuSettings()['site_overview_slug'] ?? 'rrze-multisite-manager-site-overview'),
                        'tab' => 'blocked',
                    ],
                    $this->getAdminPageBaseUrl()
                ),
            ],
            [
                'slug' => 'deleted',
                'label' => __('Sites to be deleted', 'rrze-multisite-manager'),
                'count' => (int)($summary['deleted_sites'] ?? 0),
                'class' => 'rrze-msm-status-deleted',
                'url' => add_query_arg(
                    [
                        'page' => (string)($this->config->getMenuSettings()['site_overview_slug'] ?? 'rrze-multisite-manager-site-overview'),
                        'tab' => 'deleted',
                    ],
                    $this->getAdminPageBaseUrl()
                ),
            ],
            [
                'slug' => 'provisioning',
                'label' => __('Provisioning in progress', 'rrze-multisite-manager'),
                'count' => count((array)($dashboardData['provisioning_sites'] ?? [])),
                'class' => 'rrze-msm-status-provisioning',
                'url' => add_query_arg(
                    [
                        'page' => (string)($this->config->getMenuSettings()['site_overview_slug'] ?? 'rrze-multisite-manager-site-overview'),
                        'tab' => 'provisioning',
                    ],
                    $this->getAdminPageBaseUrl()
                ),
            ],
            [
                'slug' => 'dns-missing',
                'label' => __('DNS missing', 'rrze-multisite-manager'),
                'count' => count((array)($dashboardData['dns_missing_sites'] ?? [])),
                'class' => 'rrze-msm-status-dns-missing',
                'url' => add_query_arg(
                    [
                        'page' => (string)($this->config->getMenuSettings()['site_overview_slug'] ?? 'rrze-multisite-manager-site-overview'),
                        'tab' => 'dns-missing',
                    ],
                    $this->getAdminPageBaseUrl()
                ),
            ],
            [
                'slug' => 'unreachable',
                'label' => __('Technically unreachable', 'rrze-multisite-manager'),
                'count' => count((array)($dashboardData['unreachable_sites'] ?? [])),
                'class' => 'rrze-msm-status-unreachable',
                'url' => add_query_arg(
                    [
                        'page' => (string)($this->config->getMenuSettings()['site_overview_slug'] ?? 'rrze-multisite-manager-site-overview'),
                        'tab' => 'unreachable',
                    ],
                    $this->getAdminPageBaseUrl()
                ),
            ],
        ];
        $availableTabs = [];
        $inactiveStatusLabels = [];
        $tab = [];

        foreach ($tabs as $tab) {
            if ((string)($tab['slug'] ?? '') === 'all') {
                $availableTabs[] = $tab;
                continue;
            }

            if ((int)($tab['count'] ?? 0) > 0) {
                $availableTabs[] = $tab;
                continue;
            }

            $inactiveStatusLabels[] = (string)($tab['label'] ?? '');
        }

        $tabs = $availableTabs;

        if ($siteSearch !== '') {
            foreach ($tabs as &$tab) {
                $tab['url'] = add_query_arg('site_overview_search', $siteSearch, (string)$tab['url']);
            }
            unset($tab);
        }

        if ($currentTab !== 'all' && !$this->siteOverviewTabExists($tabs, $currentTab)) {
            $currentTab = 'all';
        }

        $tableOptions = [
            'table_id' => 'site-overview-page-' . $currentTab . ($statusFilter !== '' ? '-' . $statusFilter : ''),
            'default_per_page' => (int)($dashboardData['site_table_default_limit'] ?? 10),
            'sort_key' => in_array($currentTab, ['provisioning', 'dns-missing', 'unreachable'], true) ? 'name' : 'registered',
            'sort_direction' => in_array($currentTab, ['provisioning', 'dns-missing', 'unreachable'], true) ? 'asc' : 'desc',
            'top_controls_html' => $widget->renderSiteSearchControl(
                'rrze-msm-site-overview-search',
                'site_overview_search',
                $siteSearch,
                array_filter([
                    'page' => (string)($this->config->getMenuSettings()['site_overview_slug'] ?? 'rrze-multisite-manager-site-overview'),
                    'tab' => $currentTab,
                    'site_status' => $statusFilter,
                ], 'strlen')
            ),
            'show_archived_at' => $currentTab === 'archived',
            'show_deleted_at' => $currentTab === 'deleted',
            'show_dns_missing_since' => $currentTab === 'dns-missing',
        ];
        $allSites = array_values((array)($dashboardData['site_overview'] ?? []));
        $tableSites = match ($currentTab) {
            'active' => array_values(array_filter($allSites, static fn(array $site): bool => empty($site['is_archived']) && empty($site['is_spam']) && empty($site['is_deleted']))),
            'archived' => array_values(array_filter($allSites, static fn(array $site): bool => !empty($site['is_archived']))),
            'blocked' => array_values(array_filter($allSites, static fn(array $site): bool => !empty($site['is_spam']))),
            'deleted' => array_values(array_filter($allSites, static fn(array $site): bool => !empty($site['is_deleted']))),
            'provisioning' => array_values(array_filter($allSites, static fn(array $site): bool => (string)($site['operational_status'] ?? '') === 'provisioning')),
            'dns-missing' => array_values(array_filter($allSites, static fn(array $site): bool => (string)($site['operational_status'] ?? '') === 'dns_missing')),
            'unreachable' => array_values(array_filter($allSites, static fn(array $site): bool => (string)($site['operational_status'] ?? '') === 'unreachable')),
            default => $allSites,
        };

        if ($statusFilter !== '') {
            $tableSites = array_values(array_filter(
                $allSites,
                fn(array $site): bool => $this->siteMatchesOverviewStatusFilter($site, $statusFilter)
            ));
        }

        $tableSites = $widget->filterSitesBySearch($tableSites, $siteSearch);

        $siteOverviewTable = in_array($currentTab, ['provisioning', 'dns-missing', 'unreachable'], true)
            ? $widget->renderOperationalStatusSiteTable($tableSites, $tableOptions)
            : $widget->renderSiteOverviewTable($tableSites, $tableOptions);

        echo $this->template->render(
            'site-overview-page',
            [
                'site_overview_table' => !empty($metricsStatus['has_data']) ? $siteOverviewTable : '',
                'overview_tabs' => $tabs,
                'current_tab' => $currentTab,
                'status_updated' => !empty($_GET['status-updated']),
                'mode_class' => 'rrze-msm-mode-' . $this->getColorMode(),
                'mode_toggle_label' => $this->getModeToggleLabel(),
                'metrics_notice_html' => $this->renderMetricsStatusNoticeHtml($metricsStatus),
                'metrics_has_data' => !empty($metricsStatus['has_data']),
                'metrics_missing_notice_html' => empty($metricsStatus['has_data']) ? $this->renderMissingMetricsNoticeHtml() : '',
                'metrics_refreshed' => !empty($_GET['metrics-refreshed']),
                'inactive_status_labels' => $inactiveStatusLabels,
            ],
            $this
        );
    }

    protected function siteOverviewTabExists(array $tabs, string $slug): bool {
        $tab = [];

        foreach ($tabs as $tab) {
            if ((string)($tab['slug'] ?? '') === $slug) {
                return true;
            }
        }

        return false;
    }

    /** @param array<string, mixed> $site */
    protected function siteMatchesOverviewStatusFilter(array $site, string $statusFilter): bool {
        $isActive = empty($site['is_archived']) && empty($site['is_spam']) && empty($site['is_deleted']);
        $operationalStatus = sanitize_key((string)($site['operational_status'] ?? ''));

        return match ($statusFilter) {
            'public' => $isActive && !empty($site['is_public']),
            'not-public' => $isActive && empty($site['is_public']),
            'automatic' => in_array($operationalStatus, ['', 'automatic', 'not_scheduled'], true),
            'retired' => $operationalStatus === 'retired',
            default => false,
        };
    }

    public function renderEnvironmentOverviewPage(): void {
        $environmentOverview = [];
        $msmStorageUsageHtml = '';

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to view this page.', 'rrze-multisite-manager'));
        }

        $environmentOverview = $this->metrics->getEnvironmentOverview();
        ob_start();
        $this->settings->renderMsmStorageUsageSection();
        $msmStorageUsageHtml = (string)ob_get_clean();

        echo $this->template->render(
            'environment-overview-page',
            [
                'environment_overview' => $environmentOverview,
                'msm_storage_usage_html' => $msmStorageUsageHtml,
                'response_sampling' => Support\ResponseTimeSampler::getState(),
                'response_sampling_durations' => Support\ResponseTimeSampler::DURATIONS,
                'response_sampling_action' => admin_url('admin-post.php'),
                'response_sampling_notice' => isset($_GET['response_sampling']) ? sanitize_key((string)wp_unslash($_GET['response_sampling'])) : '',
                'database_latency_notice' => isset($_GET['database_latency']) ? sanitize_key((string)wp_unslash($_GET['database_latency'])) : '',
                'database_latency_queries' => Support\DatabaseLatencyProbe::QUERIES,
                'environment_export_url' => wp_nonce_url(
                    add_query_arg(['action' => 'rrze_multisite_manager_environment_export'], admin_url('admin-post.php')),
                    'rrze_multisite_manager_environment_export'
                ),
                'mode_class' => 'rrze-msm-mode-' . $this->getColorMode(),
                'mode_toggle_label' => $this->getModeToggleLabel(),
            ],
            $this
        );
    }

    /** Starts, stops or resets the response-time sampling (Environment page). */
    public function handleResponseSampling(): void {
        $command = isset($_POST['sampling_command']) ? sanitize_key((string)wp_unslash($_POST['sampling_command'])) : '';
        $days = isset($_POST['sampling_days']) ? absint(wp_unslash($_POST['sampling_days'])) : 1;

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to view this page.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_response_sampling');

        if ($command === 'start') {
            Support\ResponseTimeSampler::start($days);
        } elseif ($command === 'stop') {
            Support\ResponseTimeSampler::stop();
        } elseif ($command === 'reset') {
            Support\ResponseTimeSampler::reset();
        } else {
            $command = '';
        }

        wp_safe_redirect(add_query_arg(['response_sampling' => $command], $this->getEnvironmentOverviewUrl()) . '#rrze-msm-response-sampling');
        exit;
    }

    /**
     * Runs or deletes the manual database round-trip measurement
     * (Environment page). Runs only on an explicit click.
     */
    public function handleDatabaseLatencyProbe(): void {
        $command = isset($_POST['latency_command']) ? sanitize_key((string)wp_unslash($_POST['latency_command'])) : '';

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to view this page.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_database_latency');

        if ($command === 'run') {
            Support\DatabaseLatencyProbe::run();
        } elseif ($command === 'reset') {
            Support\DatabaseLatencyProbe::reset();
        } else {
            $command = '';
        }

        wp_safe_redirect(add_query_arg(['database_latency' => $command], $this->getEnvironmentOverviewUrl()) . '#rrze-msm-database-latency');
        exit;
    }

    /**
     * Downloads all Environment diagnostics as JSON for later analysis. The
     * per-process PHP-FPM list (request URIs) is not included.
     */
    public function handleEnvironmentExport(): void {
        $overview = [];
        $payload = [];
        $json = '';

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to view this page.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_environment_export');
        $overview = $this->metrics->getEnvironmentOverview();
        $payload = [
            'generated_at' => gmdate('c'),
            'network' => network_home_url('/'),
            'plugin_version' => $this->plugin->getVersion(),
            'php_sapi_of_export' => PHP_SAPI,
            'warnings' => (array)($overview['warnings'] ?? []),
            'sections' => (array)($overview['sections'] ?? []),
            'raw' => (new Metrics\RuntimeDiagnosticsService($this->config))->collectRaw(),
        ];
        $json = (string)wp_json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="rrze-msm-environment-' . gmdate('Ymd-His') . '.json"');
        header('X-Content-Type-Options: nosniff');
        echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download.
        exit;
    }

    public function renderSiteDetailsPage(): void {
        $siteId = isset($_GET['site_id']) ? absint($_GET['site_id']) : 0;
        $currentSection = isset($_GET['section']) ? sanitize_key((string)$_GET['section']) : 'overview';
        $currentOptionsTab = isset($_GET['options_tab']) ? sanitize_key((string)$_GET['options_tab']) : '';
        $currentContentTab = isset($_GET['content_tab']) ? sanitize_key((string)$_GET['content_tab']) : 'overview';
        $currentProcessTab = isset($_GET['process_tab']) ? sanitize_key((string)$_GET['process_tab']) : 'stats';
        $validSections = ['overview', 'users', 'theme', 'plugins', 'image-sizes', 'content', 'options', 'process'];

        if (!in_array($currentSection, $validSections, true)) {
            $currentSection = 'overview';
        }

        $siteDetails = $siteId > 0 ? $this->metrics->getSiteDetails(
            $siteId,
            [
                'theme' => $currentSection === 'theme',
                'plugins' => $currentSection === 'plugins',
                'users' => $currentSection === 'users',
                'image_sizes' => $currentSection === 'image-sizes',
                'content' => $currentSection === 'content',
                'options_summary' => $currentSection === 'options',
                'options_values_group' => $currentSection === 'options' ? $currentOptionsTab : '',
                'process_stats' => $currentSection === 'process',
                'transients' => $currentSection === 'process' && $currentProcessTab === 'transients',
                'cron_events' => $currentSection === 'process' && $currentProcessTab === 'scheduler',
            ]
        ) : [];
        $siteWidget = null;
        $statusSections = [];
        $optionsOverview = is_array($siteDetails['options_overview'] ?? null) ? $siteDetails['options_overview'] : ['groups' => []];
        $optionsGroups = is_array($optionsOverview['groups'] ?? null) ? $optionsOverview['groups'] : [];
        $selectedOptionsGroup = is_array($optionsOverview['selected_group'] ?? null) ? $optionsOverview['selected_group'] : [];
        $validOptionTabs = [];
        $optionsGroup = [];
        $optionNotices = [];
        $optionErrorNotices = [];
        $contentNotices = [];
        $hasCustomPages = false;
        $customPostType = [];
        $customPages = [];
        $hasBlockTemplateTypes = !empty($siteDetails['block_template_types']) && is_array($siteDetails['block_template_types']);

        if (!$this->currentUserCanAccessManager()) {
            wp_die(esc_html__('You are not allowed to view this page.', 'rrze-multisite-manager'));
        }

        $siteWidget = new SiteOverviewWidget($this->plugin, $this->config);
        $sitePluginWidget = new PluginUsageWidget($this->plugin, $this->config);
        $optionsGroups = $this->filterVisibleSiteOptionGroups($optionsGroups);
        $selectedOptionsGroup = $this->filterVisibleSiteOptionGroupDetail($selectedOptionsGroup);

        foreach ($optionsGroups as $optionsGroup) {
            if (!is_array($optionsGroup) || empty($optionsGroup['slug'])) {
                continue;
            }

            $validOptionTabs[] = (string)$optionsGroup['slug'];
        }

        if (!in_array($currentOptionsTab, $validOptionTabs, true)) {
            $currentOptionsTab = '';
        }

        if ($currentOptionsTab !== '') {
            foreach ($optionsGroups as $index => $optionsGroup) {
                if ((string)($optionsGroup['slug'] ?? '') !== $currentOptionsTab) {
                    continue;
                }

                $optionsGroups[$index]['options'] = (array)($selectedOptionsGroup['options'] ?? []);
                break;
            }
        }

        foreach ((array)($siteDetails['custom_post_types'] ?? []) as $customPostType) {
            if ((string)($customPostType['group'] ?? '') === 'page') {
                $hasCustomPages = true;
                $customPages[] = $customPostType;
            }
        }

        if (!in_array($currentContentTab, ['overview', 'custom-post-types', 'custom-pages', 'block-templates'], true)) {
            $currentContentTab = 'overview';
        }

        if ($currentContentTab === 'custom-pages' && !$hasCustomPages) {
            $currentContentTab = 'overview';
        }

        if ($currentContentTab === 'block-templates' && !$hasBlockTemplateTypes) {
            $currentContentTab = 'overview';
        }

        if (!in_array($currentProcessTab, ['stats', 'transients', 'scheduler'], true)) {
            $currentProcessTab = 'stats';
        }

        if (!empty($siteDetails['is_archived'])) {
            $statusSections[] = [
                'title' => __('Archived', 'rrze-multisite-manager'),
                'date_label' => __('Archived since', 'rrze-multisite-manager'),
                'date_value' => $this->formatStatusDate((string)($siteDetails['archived_at'] ?? '')),
                'user_label' => __('Archived by', 'rrze-multisite-manager'),
                'user_value' => $this->getStatusUserLabel($siteDetails),
                'note' => (string)($siteDetails['status_note'] ?? ''),
            ];
        }

        if (!empty($siteDetails['is_spam'])) {
            $statusSections[] = [
                'title' => __('Blocked', 'rrze-multisite-manager'),
                'date_label' => __('Blocked since', 'rrze-multisite-manager'),
                'date_value' => $this->formatStatusDate((string)($siteDetails['spam_at'] ?? '')),
                'user_label' => __('Blocked by', 'rrze-multisite-manager'),
                'user_value' => $this->getStatusUserLabel($siteDetails),
                'note' => (string)($siteDetails['status_note'] ?? ''),
            ];
        }

        if (!empty($_GET['option_deleted'])) {
            $optionNotices[] = sprintf(
                /* translators: %s: deleted option name. */
                __('Option "%s" was deleted.', 'rrze-multisite-manager'),
                sanitize_text_field((string)$_GET['option_deleted'])
            );
        }

        if (!empty($_GET['option_updated'])) {
            $optionNotices[] = sprintf(
                /* translators: %s: updated option name. */
                __('Option "%s" was updated.', 'rrze-multisite-manager'),
                sanitize_text_field((string)$_GET['option_updated'])
            );
        }

        if (!empty($_GET['option_update_failed'])) {
            $optionErrorNotices[] = sprintf(
                /* translators: %s: option name. */
                __('Option "%s" could not be updated. In particular, check whether serialized raw values are still valid.', 'rrze-multisite-manager'),
                sanitize_text_field((string)$_GET['option_update_failed'])
            );
        }

        if (!empty($_GET['option_group_deleted'])) {
            $optionNotices[] = sprintf(
                /* translators: 1: number of deleted options, 2: option-group name. */
                __('%1$d options from group "%2$s" were deleted.', 'rrze-multisite-manager'),
                absint($_GET['option_group_deleted_count'] ?? 0),
                sanitize_text_field((string)$_GET['option_group_deleted'])
            );
        }

        if (!empty($_GET['deleted_post_type'])) {
            $contentNotices[] = sprintf(
                /* translators: 1: number of deleted entries, 2: custom post type name. */
                __('%1$d entries of custom post type "%2$s" were permanently deleted.', 'rrze-multisite-manager'),
                absint($_GET['deleted_post_type_count'] ?? 0),
                sanitize_text_field((string)$_GET['deleted_post_type'])
            );
        }

        echo $this->template->render(
            'site-details-page',
            [
                'site_id' => $siteId,
                'site_details' => $siteDetails,
                'site_actions' => !empty($siteDetails) ? $siteWidget->renderActionsForSite($siteDetails, 'text') : '',
                'site_plugin_widget' => $sitePluginWidget,
                'site_plugin_deactivated' => !empty($_GET['plugin_deactivated']),
                'site_theme_activated' => !empty($_GET['theme_activated']),
                'site_theme_enabled' => !empty($_GET['theme_enabled']),
                'can_activate_site_themes' => $this->currentUserCanUseNetworkAdminFeatures(),
                'site_plugins_url' => $siteId > 0 ? get_admin_url($siteId, 'plugins.php') : '',
                'site_themes_url' => $siteId > 0 ? get_admin_url($siteId, 'themes.php') : '',
                'site_storage_analysis_url' => $siteId > 0 ? $this->getSiteStorageAnalysisUrl($siteId) : '',
                'site_customizer_url' => $siteId > 0 ? get_admin_url($siteId, 'customize.php') : '',
                'site_menus_url' => $siteId > 0 ? get_admin_url($siteId, 'nav-menus.php') : '',
                'site_editor_url' => $siteId > 0 && !empty($siteDetails['theme']['is_block_theme']) ? get_admin_url($siteId, 'site-editor.php') : '',
                'site_search_placeholder' => __('Search website by title or URL', 'rrze-multisite-manager'),
                'site_details_base_url' => $this->getSiteDetailsUrl(),
                'mode_class' => 'rrze-msm-mode-' . $this->getColorMode(),
                'mode_toggle_label' => $this->getModeToggleLabel(),
                'status_badges_html' => !empty($siteDetails['status']) && is_array($siteDetails['status'])
                    ? $this->renderStatusBadgesHtml($siteDetails['status'])
                    : '',
                'status_user_label' => $this->getStatusUserLabel($siteDetails),
                'archived_at_label' => $this->formatStatusDate((string)($siteDetails['archived_at'] ?? '')),
                'blocked_at_label' => $this->formatStatusDate((string)($siteDetails['spam_at'] ?? '')),
                'status_sections' => $statusSections,
                'site_monitoring_rows' => [
                    [
                        'label' => __('Operational status', 'rrze-multisite-manager'),
                        'value' => (string)($siteDetails['operational_status_label'] ?? __('Not set', 'rrze-multisite-manager')),
                    ],
                    [
                        'label' => __('Source of operational status', 'rrze-multisite-manager'),
                        'value' => !empty($siteDetails['operational_status_source']) && (string)$siteDetails['operational_status_source'] === 'manual'
                            ? __('Set manually', 'rrze-multisite-manager')
                            : __('Automatic / not set', 'rrze-multisite-manager'),
                    ],
                    [
                        'label' => __('Previous operational status', 'rrze-multisite-manager'),
                        'value' => trim((string)($siteDetails['previous_operational_status_label'] ?? '')) !== ''
                            ? (string)$siteDetails['previous_operational_status_label']
                            : __('Not set', 'rrze-multisite-manager'),
                    ],
                    [
                        'label' => __('Operational status changed on', 'rrze-multisite-manager'),
                        'value' => $this->formatStatusDate((string)($siteDetails['operational_status_changed_at'] ?? '')),
                    ],
                    [
                        'label' => __('DNS status', 'rrze-multisite-manager'),
                        'value' => (string)($siteDetails['dns_status_label'] ?? __('Not set', 'rrze-multisite-manager')),
                    ],
                    [
                        'label' => __('HTTP status', 'rrze-multisite-manager'),
                        'value' => (string)($siteDetails['http_status_label'] ?? __('Not set', 'rrze-multisite-manager')),
                    ],
                    [
                        'label' => __('Last availability check', 'rrze-multisite-manager'),
                        'value' => $this->formatStatusDate((string)($siteDetails['last_availability_check'] ?? '')),
                    ],
                    [
                        'label' => __('Last DNS success', 'rrze-multisite-manager'),
                        'value' => $this->formatStatusDate((string)($siteDetails['last_dns_ok_at'] ?? '')),
                    ],
                    [
                        'label' => __('Last DNS failure', 'rrze-multisite-manager'),
                        'value' => $this->formatStatusDate((string)($siteDetails['last_dns_error_at'] ?? '')),
                    ],
                    [
                        'label' => __('Consecutive DNS failures', 'rrze-multisite-manager'),
                        'value' => (string)number_format_i18n((int)($siteDetails['dns_failure_count'] ?? 0)),
                    ],
                    [
                        'label' => __('Last HTTP success', 'rrze-multisite-manager'),
                        'value' => $this->formatStatusDate((string)($siteDetails['last_http_ok_at'] ?? '')),
                    ],
                    [
                        'label' => __('Last HTTP failure', 'rrze-multisite-manager'),
                        'value' => $this->formatStatusDate((string)($siteDetails['last_http_error_at'] ?? '')),
                    ],
                    [
                        'label' => __('Consecutive HTTP failures', 'rrze-multisite-manager'),
                        'value' => (string)number_format_i18n((int)($siteDetails['http_failure_count'] ?? 0)),
                    ],
                    [
                        'label' => __('Monitoring note', 'rrze-multisite-manager'),
                        'value' => trim((string)($siteDetails['monitoring_note'] ?? '')) !== ''
                            ? (string)$siteDetails['monitoring_note']
                            : __('No note', 'rrze-multisite-manager'),
                    ],
                ],
                'can_manage_network_actions' => $this->currentUserCanUseNetworkAdminFeatures(),
                'site_monitoring_update_action' => $this->getAdminPostActionUrl('rrze_multisite_manager_update_site_monitoring_status'),
                'site_monitoring_operational_options' => $this->getOperationalStatusOptions(),
                'site_monitoring_notice_message' => !empty($_GET['monitoring-status-updated'])
                    ? __('The operational status has been updated.', 'rrze-multisite-manager')
                    : '',
                'site_monitoring_history' => is_array($siteDetails['monitoring_history'] ?? null) ? $siteDetails['monitoring_history'] : [],
                'site_detail_current_section' => $currentSection,
                'site_detail_section_limit' => 250,
                'site_users_url' => $siteId > 0 ? get_admin_url($siteId, 'users.php') : '',
                'site_user_edit_base_url' => $siteId > 0 ? get_admin_url($siteId, 'user-edit.php') : '',
                'site_options_groups' => $optionsGroups,
                'site_options_current_tab' => $currentOptionsTab,
                'site_option_delete_action' => $this->getAdminPostActionUrl('rrze_multisite_manager_delete_site_option'),
                'site_option_update_action' => $this->getAdminPostActionUrl('rrze_multisite_manager_update_site_option'),
                'site_option_download_action' => $this->getAdminPostActionUrl('rrze_multisite_manager_download_site_option'),
                'site_option_group_delete_action' => $this->getAdminPostActionUrl('rrze_multisite_manager_delete_site_option_group'),
                'site_options_notice_messages' => $optionNotices,
                'site_options_error_messages' => $optionErrorNotices,
                'site_content_current_tab' => $currentContentTab,
                'site_process_current_tab' => $currentProcessTab,
                'site_custom_pages' => $customPages,
                'site_content_notice_messages' => $contentNotices,
                'site_post_type_delete_action' => $this->getAdminPostActionUrl('rrze_multisite_manager_delete_post_type_entries'),
            ],
            $this
        );
    }

    public function renderSiteStorageAnalysisPage(): void {
        $isSiteMediaContext = $this->isCurrentSiteStorageAnalysisMediaPage();
        $siteId = $isSiteMediaContext
            ? get_current_blog_id()
            : (isset($_GET['site_id']) ? absint($_GET['site_id']) : 0);
        $debugAttachmentId = isset($_GET['debug_attachment_id']) ? absint($_GET['debug_attachment_id']) : 0;
        $storageTab = isset($_GET['storage_tab']) ? sanitize_key((string)wp_unslash($_GET['storage_tab'])) : 'analysis';

        if (!in_array($storageTab, ['analysis', 'debug', 'missing-metadata'], true)) {
            $storageTab = 'analysis';
        }

        if (!$this->currentUserCanAccessSiteStorageAnalysis($siteId)) {
            wp_die(esc_html__('You are not allowed to view this page.', 'rrze-multisite-manager'));
        }

        if ($isSiteMediaContext && !is_super_admin() && !$this->config->shouldShowLocalAnalysisRequestNotice() && !$this->hasLocalStorageAnalysis($siteId)) {
            wp_die(esc_html__('You are not allowed to view this page.', 'rrze-multisite-manager'));
        }

        $siteSummary = $siteId > 0 ? $this->metrics->getSiteStorageAnalysisSite($siteId) : [];
        $storageAnalysis = $siteId > 0 ? $this->metrics->getCachedSiteStorageAnalysis($siteId) : [];
        if ($siteId > 0 && !empty($storageAnalysis)) {
            $storageAnalysis = $this->metrics->addSiteStorageAttachmentAuthors($siteId, $storageAnalysis);
        }
        if ($siteId > 0 && !empty($storageAnalysis) && empty($storageAnalysis['error'])) {
            // Plugin folders in the uploads directory are listed with their
            // plugin instead of as unused files (also for earlier results).
            $storageAnalysis = (new PluginUploadFolderService($this->config))->applyToAnalysis($siteId, $storageAnalysis);
        }
        $pluginFolderNotice = [];

        if ($siteId > 0 && !empty($_GET['plugin_folder_notice'])) {
            $pluginFolderNotice = get_site_transient('rrze_msm_plugin_folder_notice_' . get_current_user_id() . '_' . $siteId);
            delete_site_transient('rrze_msm_plugin_folder_notice_' . get_current_user_id() . '_' . $siteId);
        }
        $storageAnalysisStatus = $siteId > 0 ? $this->metrics->getSiteStorageAnalysisProcessStatus($siteId, true) : [];
        $attachmentDebug = ($storageTab === 'debug' && $siteId > 0 && $debugAttachmentId > 0)
            ? $this->metrics->getSiteStorageAttachmentDebug($siteId, $debugAttachmentId)
            : [];
        $mediaMetadataAnalysis = ($storageTab === 'missing-metadata' && $siteId > 0)
            ? $this->metrics->getSiteMediaMetadataAnalysis($siteId)
            : [];
        $orphanFileDeleteNotice = [];
        $storageAnalysisScheduledOnly = false;
        $storageAnalysisSchedulerStatus = [];
        $storageAnalysisTasksAllowed = false;
        $storageAnalysisBrowserLimitMegabytes = $this->getStorageAnalysisBrowserLimitMegabytes();

        if ($siteId > 0 && !empty($_GET['orphan_file_delete_notice'])) {
            $orphanFileDeleteNotice = get_site_transient('rrze_msm_orphan_file_delete_notice_' . get_current_user_id() . '_' . $siteId);
            delete_site_transient('rrze_msm_orphan_file_delete_notice_' . get_current_user_id() . '_' . $siteId);
        }

        $storageAnalysisScheduledOnly = $this->isSiteStorageAnalysisScheduledOnly($siteSummary);

        if ($siteId > 0) {
            $storageAnalysisSchedulerStatus = $this->storageAnalysisScheduler->getStatus($siteId);
            $storageAnalysisTasksAllowed = $this->storageAnalysisScheduler->isSiteEligible($siteId);
        }

        echo $this->template->render(
            'site-storage-analysis-page',
            [
                'site_id' => $siteId,
                'debug_attachment_id' => $debugAttachmentId,
                'attachment_debug' => $attachmentDebug,
                'media_metadata_analysis' => $mediaMetadataAnalysis,
                'site_summary' => $siteSummary,
                'storage_analysis' => $storageAnalysis,
                'storage_analysis_status' => $storageAnalysisStatus,
                'storage_analysis_ready' => !empty($storageAnalysis) && empty($storageAnalysis['error']),
                'storage_analysis_scheduled_only' => $storageAnalysisScheduledOnly,
                'storage_analysis_tasks_allowed' => $storageAnalysisTasksAllowed,
                'storage_analysis_is_configured' => $this->hasLocalStorageAnalysis($siteId),
                'show_analysis_request_notice' => $this->config->shouldShowLocalAnalysisRequestNotice(),
                'storage_analysis_browser_limit_megabytes' => $storageAnalysisBrowserLimitMegabytes,
                'storage_analysis_scheduler_status' => $storageAnalysisSchedulerStatus,
                'network_administrator_email' => $this->getNetworkAdministratorEmail(),
                // Same check as the delete path: decides between trash and permanent deletion in the dialog.
                'media_trash_enabled' => $this->metrics->isMediaTrashEnabled(),
                'orphan_file_delete_action' => $this->getAdminPostActionUrl('rrze_multisite_manager_delete_orphan_file', $siteId),
                'plugin_folder_delete_action' => $this->getAdminPostActionUrl('rrze_multisite_manager_delete_plugin_folder', $siteId),
                'plugin_folder_notice' => is_array($pluginFolderNotice) ? $pluginFolderNotice : [],
                'can_delete_storage_files' => $this->currentUserCanDeleteSiteStorageFiles($siteId),
                'site_search_placeholder' => __('Search website by title or URL', 'rrze-multisite-manager'),
                'site_storage_analysis_base_url' => $isSiteMediaContext ? $this->getCurrentSiteStorageAnalysisUrl() : $this->getSiteStorageAnalysisUrl(),
                'site_storage_analysis_is_site_context' => $isSiteMediaContext,
                'site_details_url' => !$isSiteMediaContext && $siteId > 0 ? $this->getSiteDetailsUrl($siteId) : '',
                'site_media_library_url' => $siteId > 0 ? get_admin_url($siteId, 'upload.php') : '',
                'mode_class' => 'rrze-msm-mode-' . $this->getColorMode(),
                'mode_toggle_label' => $this->getModeToggleLabel(),
                'orphan_file_deleted' => isset($_GET['orphan_file_deleted']) ? sanitize_text_field((string)wp_unslash($_GET['orphan_file_deleted'])) : '',
                'orphan_file_deleted_count' => isset($_GET['orphan_file_deleted_count']) ? absint($_GET['orphan_file_deleted_count']) : 0,
                'orphan_file_error' => isset($_GET['orphan_file_error']) ? sanitize_text_field((string)wp_unslash($_GET['orphan_file_error'])) : '',
                'orphan_file_delete_notice' => is_array($orphanFileDeleteNotice) ? $orphanFileDeleteNotice : [],
            ],
            $this
        );
    }

    public function renderShortcodeBlockAnalysisPage(): void {
        $isLocalPage = $this->isCurrentShortcodeBlockToolsPage();
        $siteId = $isLocalPage ? get_current_blog_id() : (isset($_GET['site_id']) ? absint($_GET['site_id']) : 0);
        $tab = isset($_GET['analysis_tab']) ? sanitize_key((string)wp_unslash($_GET['analysis_tab'])) : 'shortcodes';

        if (!$this->currentUserCanAccessShortcodeBlockAnalysis($siteId)) {
            wp_die(esc_html__('You are not allowed to view this page.', 'rrze-multisite-manager'));
        }

        if ($isLocalPage && !is_super_admin() && !$this->config->shouldShowLocalAnalysisRequestNotice() && !$this->hasLocalShortcodeBlockAnalysis($siteId)) {
            wp_die(esc_html__('You are not allowed to view this page.', 'rrze-multisite-manager'));
        }

        if (!in_array($tab, ['shortcodes', 'blocks'], true)) {
            $tab = 'shortcodes';
        }

        $resultPage = max(1, min(100000, absint($_GET['paged'] ?? $_GET['analysis_page'] ?? 1)));
        $resultFilter = sanitize_text_field(wp_unslash(substr((string)($_GET['analysis_filter'] ?? ''), 0, 1024)));
        $resultSort = sanitize_key((string)($_GET['orderby'] ?? $_GET['analysis_sort'] ?? 'name'));
        $resultOrder = sanitize_key((string)($_GET['order'] ?? $_GET['analysis_order'] ?? 'asc'));
        $analysisResult = $siteId > 0
            ? $this->shortcodeBlockAnalysisScheduler->getResultPage($siteId, $tab, $resultPage, $resultFilter, $resultSort, $resultOrder)
            : [];
        if (!class_exists('\WP_List_Table')) {
            require_once ABSPATH . 'wp-admin/includes/class-wp-list-table.php';
        }
        $analysisListTable = new ContentAnalysisListTable(
            $tab,
            (array)($analysisResult[$tab] ?? []),
            (int)($analysisResult['total'] ?? 0),
            (int)($analysisResult['per_page'] ?? 50),
            $this->config,
            is_super_admin() ? $this->getPluginDetailsUrl() : ''
        );
        $analysisListTable->prepare_items();

        echo $this->template->render(
            'shortcode-block-analysis-page',
            [
                'site_id' => $siteId,
                'site_summary' => $siteId > 0 ? $this->metrics->getSiteStorageAnalysisSite($siteId) : [],
                'analysis_status' => $siteId > 0 ? $this->shortcodeBlockAnalysisScheduler->getStatus($siteId) : [],
                'analysis_result' => $analysisResult,
                'analysis_list_table' => $analysisListTable,
                'analysis_assignment_mode' => $siteId > 0 ? $this->shortcodeBlockAnalysisScheduler->getSiteAssignmentMode($siteId) : 'unassigned',
                'analysis_is_configured' => $this->hasLocalShortcodeBlockAnalysis($siteId),
                'analysis_input_limit_label' => sprintf(
                    /* translators: %d: configured input size in KiB. */
                    _n('%d KiB', '%d KiB', (int)($this->config->getShortcodeBlockAnalysisValueMaxBytes() / KB_IN_BYTES), 'rrze-multisite-manager'),
                    number_format_i18n((int)($this->config->getShortcodeBlockAnalysisValueMaxBytes() / KB_IN_BYTES))
                ),
                'show_analysis_request_notice' => $this->config->shouldShowLocalAnalysisRequestNotice(),
                'analysis_next_run_timestamp' => $siteId > 0 ? $this->shortcodeBlockAnalysisScheduler->getNextScheduledRunTimestamp($siteId) : 0,
                'analysis_tab' => $tab,
                'is_local_page' => $isLocalPage,
                'analysis_base_url' => $isLocalPage ? $this->getCurrentShortcodeBlockAnalysisUrl() : $this->getShortcodeBlockAnalysisUrl(),
                'request_action' => $this->getAdminPostActionUrl('rrze_multisite_manager_request_shortcode_block_analysis'),
                'can_request_analysis' => $this->currentUserCanRequestSiteAnalysis(),
                'network_administrator_email' => $this->getNetworkAdministratorEmail(),
                'site_search_placeholder' => __('Search website by title or URL', 'rrze-multisite-manager'),
                'mode_class' => 'rrze-msm-mode-' . $this->getColorMode(),
                'mode_toggle_label' => $this->getModeToggleLabel(),
                'requested' => isset($_GET['shortcode-block-analysis-requested'])
                    ? sanitize_key((string)wp_unslash($_GET['shortcode-block-analysis-requested']))
                    : '',
            ],
            $this
        );
    }

    public function requestShortcodeBlockAnalysis(): void {
        $siteId = isset($_POST['site_id']) ? absint(wp_unslash($_POST['site_id'])) : 0;
        $redirectTo = isset($_POST['redirect_to']) ? esc_url_raw((string)wp_unslash($_POST['redirect_to'])) : '';
        $restartAsIndividual = is_super_admin() && !empty($_POST['restart_as_individual']);

        if (!$this->currentUserCanAccessShortcodeBlockAnalysis($siteId)) {
            wp_die(esc_html__('You are not allowed to perform this action.', 'rrze-multisite-manager'));
        }

        if (!$this->currentUserCanRequestSiteAnalysis()) {
            wp_die(esc_html__('You are not allowed to perform this action.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_msm_request_shortcode_block_analysis_' . $siteId);
        $requested = $restartAsIndividual
            ? $this->shortcodeBlockAnalysisScheduler->restartFailedBatchAnalysisAsIndividual($siteId)
            : $this->shortcodeBlockAnalysisScheduler->requestAnalysis($siteId);
        $requestState = $requested
            ? ($restartAsIndividual ? 'individual-restart' : '1')
            : $this->shortcodeBlockAnalysisScheduler->getRequestAnalysisFailureState($siteId);
        $redirectTo = $redirectTo !== '' ? $redirectTo : $this->getShortcodeBlockAnalysisRedirectUrl($siteId);

        wp_safe_redirect(add_query_arg('shortcode-block-analysis-requested', $requestState, $redirectTo));
        exit;
    }

    protected function isSiteStorageAnalysisScheduledOnly(array $siteSummary): bool {
        return !isset($siteSummary['storage']['used_bytes'])
            || (int)$siteSummary['storage']['used_bytes'] > ($this->getStorageAnalysisBrowserLimitMegabytes() * MB_IN_BYTES);
    }

    protected function isSiteStorageAnalysisScheduledOnlyForSite(int $siteId): bool {
        return $siteId > 0 && $this->isSiteStorageAnalysisScheduledOnly($this->metrics->getSiteStorageAnalysisSite($siteId));
    }

    protected function logStorageAnalysisError(
        int $siteId,
        string $phase,
        string $trigger,
        bool $restart,
        string $message,
        array $status = []
    ): void {
        LoggingService::storageAnalysisError(
            [
                'site_id' => $siteId,
                'phase' => $phase,
                'trigger' => $trigger,
                'restart' => $restart,
                'message' => $message,
                'status' => $status,
            ]
        );
    }

    protected function getStorageAnalysisBrowserLimitMegabytes(): int {
        return max(1, (int)$this->settings->getOption('monitoring', 'storage_analysis_browser_max_megabytes', 100));
    }

    public function renderPluginOverviewPage(): void {
        $dashboardData = [];
        $widget = null;
        $pluginUsage = [];
        $allPlugins = [];
        $currentTab = isset($_GET['tab']) ? sanitize_key((string)$_GET['tab']) : 'all';
        $tabs = [];
        $tables = [];
        $networkPlugins = [];
        $activePlugins = [];
        $inactivePlugins = [];
        $missingPlugins = [];
        $metricsStatus = [];

        if (!$this->currentUserCanAccessManager()) {
            wp_die(esc_html__('You are not allowed to view this page.', 'rrze-multisite-manager'));
        }

        $dashboardData = $this->metrics->getDashboardData();
        $metricsStatus = $this->metrics->getDashboardDataStatus();
        $pluginUsage = is_array($dashboardData['plugin_usage'] ?? null) ? $dashboardData['plugin_usage'] : [];
        $allPlugins = is_array($pluginUsage['plugins'] ?? null) ? $pluginUsage['plugins'] : [];
        $missingPlugins = is_array($pluginUsage['missing_plugins'] ?? null) ? $pluginUsage['missing_plugins'] : [];
        $missingPlugins = $this->metrics->addMissingPluginSites($missingPlugins);
        $widget = new PluginUsageWidget($this->plugin, $this->config);
        $allPlugins = $widget->hydrateRuntimeState($allPlugins);
        $networkPlugins = array_values(
            array_filter(
                $allPlugins,
                [$this, 'isNetworkPlugin']
            )
        );
        $activePlugins = array_values(
            array_filter(
                $allPlugins,
                [$this, 'isLocallyActivePlugin']
            )
        );
        $inactivePlugins = array_values(
            array_filter(
                $allPlugins,
                [$this, 'isInactivePlugin']
            )
        );

        if (!in_array($currentTab, ['all', 'network', 'active', 'inactive'], true)) {
            $currentTab = 'all';
        }

        $networkAuditRedirectUrl = add_query_arg(
            [
                'page' => (string)($this->config->getMenuSettings()['plugin_overview_slug'] ?? 'rrze-multisite-manager-plugin-overview'),
                'tab' => $currentTab,
            ],
            $this->getAdminPageBaseUrl()
        );

        $tabs = [
            [
                'slug' => 'all',
                'label' => __('All plugins', 'rrze-multisite-manager'),
                'count' => count($allPlugins),
                'class' => 'rrze-msm-tab-all',
                'url' => add_query_arg(
                    [
                        'page' => (string)($this->config->getMenuSettings()['plugin_overview_slug'] ?? 'rrze-multisite-manager-plugin-overview'),
                        'tab' => 'all',
                    ],
                    $this->getAdminPageBaseUrl()
                ),
            ],
            [
                'slug' => 'network',
                'label' => __('Network plugins', 'rrze-multisite-manager'),
                'count' => count($networkPlugins),
                'class' => 'rrze-msm-tab-info',
                'url' => add_query_arg(
                    [
                        'page' => (string)($this->config->getMenuSettings()['plugin_overview_slug'] ?? 'rrze-multisite-manager-plugin-overview'),
                        'tab' => 'network',
                    ],
                    $this->getAdminPageBaseUrl()
                ),
            ],
            [
                'slug' => 'active',
                'label' => __('Active plugins', 'rrze-multisite-manager'),
                'count' => count($activePlugins),
                'class' => 'rrze-msm-tab-positive',
                'url' => add_query_arg(
                    [
                        'page' => (string)($this->config->getMenuSettings()['plugin_overview_slug'] ?? 'rrze-multisite-manager-plugin-overview'),
                        'tab' => 'active',
                    ],
                    $this->getAdminPageBaseUrl()
                ),
            ],
            [
                'slug' => 'inactive',
                'label' => __('Inactive plugins', 'rrze-multisite-manager'),
                'count' => count($inactivePlugins),
                'class' => 'rrze-msm-tab-gold',
                'url' => add_query_arg(
                    [
                        'page' => (string)($this->config->getMenuSettings()['plugin_overview_slug'] ?? 'rrze-multisite-manager-plugin-overview'),
                        'tab' => 'inactive',
                    ],
                    $this->getAdminPageBaseUrl()
                ),
            ],
        ];

        // $allPlugins is already hydrated with all installed plugins. Each
        // table must show exactly the plugins passed to it; without
        // only_provided_plugins renderTable() would add every installed
        // plugin again and the filtered tabs would list all plugins.
        $tables = [
            'all' => $widget->renderTable(
                $allPlugins,
                [
                    'table_id' => 'plugin-overview-all',
                    'only_provided_plugins' => true,
                    'default_per_page' => 30,
                    'sort_key' => 'name',
                    'sort_direction' => 'asc',
                    'show_active_sites' => true,
                    'show_active_site_list' => true,
                    'show_network_button' => true,
                    'highlight_network_plugins' => true,
                    'action_mode' => 'text',
                    'network_audit_redirect_url' => $networkAuditRedirectUrl,
                ]
            ),
            'network' => $widget->renderTable(
                $networkPlugins,
                [
                    'table_id' => 'plugin-overview-network',
                    'only_provided_plugins' => true,
                    'default_per_page' => 30,
                    'sort_key' => 'name',
                    'sort_direction' => 'asc',
                    'show_active_sites' => true,
                    'show_active_site_list' => false,
                    'show_network_button' => true,
                    'highlight_network_plugins' => false,
                    'action_mode' => 'text',
                    'network_audit_redirect_url' => $networkAuditRedirectUrl,
                ]
            ),
            'active' => $widget->renderTable(
                $activePlugins,
                [
                    'table_id' => 'plugin-overview-active',
                    'only_provided_plugins' => true,
                    'default_per_page' => 30,
                    'sort_key' => 'name',
                    'sort_direction' => 'asc',
                    'show_active_sites' => true,
                    'show_active_site_list' => true,
                    'show_network_button' => true,
                    'highlight_network_plugins' => false,
                    'action_mode' => 'text',
                    'network_audit_redirect_url' => $networkAuditRedirectUrl,
                ]
            ),
            'inactive' => $widget->renderTable(
                $inactivePlugins,
                [
                    'table_id' => 'plugin-overview-inactive',
                    'only_provided_plugins' => true,
                    'default_per_page' => 30,
                    'sort_key' => 'name',
                    'sort_direction' => 'asc',
                    'show_active_sites' => false,
                    'show_active_site_list' => false,
                    'show_network_button' => true,
                    'highlight_network_plugins' => false,
                    'action_mode' => 'text',
                    'network_audit_redirect_url' => $networkAuditRedirectUrl,
                ]
            ),
        ];

        echo $this->template->render(
            'plugin-overview-page',
            [
                'plugin_overview_tabs' => $tabs,
                'current_tab' => $currentTab,
                'plugin_overview_table' => !empty($metricsStatus['has_data']) ? ($tables[$currentTab] ?? $tables['all']) : '',
                'missing_plugin_count' => count($missingPlugins),
                'missing_plugin_table' => !empty($metricsStatus['has_data']) && !empty($missingPlugins)
                    ? $widget->renderMissingPluginTable(
                        $missingPlugins,
                        [
                            'table_id' => 'plugin-overview-missing',
                            'default_per_page' => 20,
                        ]
                    )
                    : '',
                'mode_class' => 'rrze-msm-mode-' . $this->getColorMode(),
                'mode_toggle_label' => $this->getModeToggleLabel(),
                'metrics_notice_html' => $this->renderMetricsStatusNoticeHtml($metricsStatus),
                'metrics_has_data' => !empty($metricsStatus['has_data']),
                'metrics_missing_notice_html' => empty($metricsStatus['has_data']) ? $this->renderMissingMetricsNoticeHtml() : '',
                'metrics_refreshed' => !empty($_GET['metrics-refreshed']),
            ],
            $this
        );
    }

    public function renderPluginDetailsPage(): void {
        if (!$this->currentUserCanAccessManager()) {
            wp_die(esc_html__('You are not allowed to view this page.', 'rrze-multisite-manager'));
        }

        $pluginFile = isset($_GET['plugin']) ? sanitize_text_field((string)wp_unslash($_GET['plugin'])) : '';
        $pluginDetails = $pluginFile !== '' ? $this->metrics->getPluginDetails($pluginFile) : [];
        $siteOverviewWidget = new SiteOverviewWidget($this->plugin, $this->config);

        echo $this->template->render(
            'plugin-details-page',
            [
                'plugin_file' => $pluginFile,
                'plugin_details' => $pluginDetails,
                'site_overview_widget' => $siteOverviewWidget,
                'plugin_search_placeholder' => __('Search plugin by name', 'rrze-multisite-manager'),
                'plugin_details_base_url' => $this->getPluginDetailsUrl(),
                'mode_class' => 'rrze-msm-mode-' . $this->getColorMode(),
                'mode_toggle_label' => $this->getModeToggleLabel(),
                'plugin_status_badges_html' => !empty($pluginDetails['status']) && is_array($pluginDetails['status'])
                    ? $this->renderStatusBadgesHtml($pluginDetails['status'])
                    : '',
                'plugin_status_update_html' => !empty($pluginDetails) ? $this->renderPluginStatusUpdateHtml($pluginDetails) : '',
                'plugin_actions_html' => !empty($pluginDetails) ? $this->renderPluginActionsHtml($pluginDetails, $this->getPluginDetailsUrl($pluginFile)) : '',
                'plugin_readme_html' => !empty($pluginDetails['readme_markdown'])
                    ? $this->renderSimpleMarkdown((string)$pluginDetails['readme_markdown'])
                    : '',
            ],
            $this
        );
    }

    public function handleNetworkAuditPluginToggle(): void {
        $pluginOverviewSlug = (string)($this->config->getMenuSettings()['plugin_overview_slug'] ?? 'rrze-multisite-manager-plugin-overview');
        $defaultRedirectUrl = add_query_arg(['page' => $pluginOverviewSlug], $this->getAdminPageBaseUrl());
        $redirectTo = isset($_REQUEST['redirect_to'])
            ? wp_validate_redirect((string)wp_unslash($_REQUEST['redirect_to']), $defaultRedirectUrl)
            : $defaultRedirectUrl;
        $requestedPluginFile = isset($_REQUEST['plugin']) ? sanitize_text_field((string)wp_unslash($_REQUEST['plugin'])) : '';
        $pluginFile = plugin_basename($requestedPluginFile);
        $enabledValue = isset($_REQUEST['enabled']) ? (string)wp_unslash($_REQUEST['enabled']) : '';
        $enabled = $enabledValue === '1';

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to perform this action.', 'rrze-multisite-manager'));
        }

        if ($requestedPluginFile === '' || $pluginFile !== $requestedPluginFile || !in_array($enabledValue, ['0', '1'], true)) {
            wp_die(esc_html__('Invalid plugin action.', 'rrze-multisite-manager'));
        }

        check_admin_referer(
            'rrze_multisite_manager_toggle_network_audit_plugin_' . ($enabled ? 'enable' : 'disable') . '_' . $pluginFile
        );

        $networkAudit = new NetworkAuditPluginIntegration();

        if (!$networkAudit->setPluginEnabled($pluginFile, $enabled)) {
            wp_die(esc_html__('The plugin could not be updated.', 'rrze-multisite-manager'));
        }

        wp_safe_redirect(
            add_query_arg(
                'network-audit-plugin-updated',
                $enabled ? 'enabled' : 'disabled',
                $redirectTo
            )
        );
        exit;
    }

    public function handleNetworkAuditPluginBulkToggle(): void {
        $pluginOverviewSlug = (string)($this->config->getMenuSettings()['plugin_overview_slug'] ?? 'rrze-multisite-manager-plugin-overview');
        $defaultRedirectUrl = add_query_arg(['page' => $pluginOverviewSlug], $this->getAdminPageBaseUrl());
        $redirectTo = isset($_REQUEST['rrze_msm_redirect_to'])
            ? wp_validate_redirect((string)wp_unslash($_REQUEST['rrze_msm_redirect_to']), $defaultRedirectUrl)
            : $defaultRedirectUrl;
        $action = isset($_REQUEST['action']) ? sanitize_key((string)wp_unslash($_REQUEST['action'])) : '';
        $enabled = $action === 'rrze_multisite_manager_enable_selected_network_audit_plugins';
        $selectedPlugins = isset($_REQUEST['checked']) && is_array($_REQUEST['checked'])
            ? wp_unslash($_REQUEST['checked'])
            : [];
        $pluginFiles = [];
        $pluginFile = '';
        $requestedPluginFile = '';
        $updated = 0;

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to perform this action.', 'rrze-multisite-manager'));
        }

        if (!in_array($action, [
            'rrze_multisite_manager_enable_selected_network_audit_plugins',
            'rrze_multisite_manager_disable_selected_network_audit_plugins',
        ], true)) {
            wp_die(esc_html__('Invalid plugin action.', 'rrze-multisite-manager'));
        }

        check_admin_referer('bulk-plugins');

        foreach ($selectedPlugins as $requestedPluginFile) {
            if (!is_string($requestedPluginFile)) {
                continue;
            }

            $requestedPluginFile = sanitize_text_field($requestedPluginFile);
            $pluginFile = plugin_basename($requestedPluginFile);

            if ($requestedPluginFile === '' || $pluginFile !== $requestedPluginFile) {
                continue;
            }

            $pluginFiles[$pluginFile] = $pluginFile;
        }

        $networkAudit = new NetworkAuditPluginIntegration();
        $updated = $networkAudit->setPluginsEnabled(array_values($pluginFiles), $enabled);

        wp_safe_redirect(
            add_query_arg(
                'network-audit-plugins-updated',
                (string)$updated,
                $redirectTo
            )
        );
        exit;
    }

    public function renderThemeOverviewPage(): void {
        $dashboardData = [];
        $themeWidget = null;
        $themes = [];
        $metricsStatus = [];

        if (!$this->currentUserCanAccessManager()) {
            wp_die(esc_html__('You are not allowed to view this page.', 'rrze-multisite-manager'));
        }

        $dashboardData = $this->metrics->getDashboardData();
        $metricsStatus = $this->metrics->getDashboardDataStatus();
        $themeWidget = new ThemeOverviewWidget($this->plugin, $this->config);
        $themes = is_array($dashboardData['themes'] ?? null) ? $dashboardData['themes'] : [];
        echo $this->template->render(
            'theme-overview-page',
            [
                'themes' => !empty($metricsStatus['has_data']) ? $themes : [],
                'theme_widget' => $themeWidget,
                'mode_class' => 'rrze-msm-mode-' . $this->getColorMode(),
                'mode_toggle_label' => $this->getModeToggleLabel(),
                'metrics_notice_html' => $this->renderMetricsStatusNoticeHtml($metricsStatus),
                'metrics_has_data' => !empty($metricsStatus['has_data']),
                'metrics_refreshed' => !empty($_GET['metrics-refreshed']),
            ],
            $this
        );
    }

    public function renderThemeDetailsPage(): void {
        $stylesheet = isset($_GET['theme']) ? sanitize_text_field((string)wp_unslash($_GET['theme'])) : '';
        $themeDetails = $stylesheet !== '' ? $this->metrics->getThemeDetails($stylesheet) : [];
        $themeWidget = new ThemeOverviewWidget($this->plugin, $this->config);
        $siteOverviewWidget = new SiteOverviewWidget($this->plugin, $this->config);

        if (!$this->currentUserCanAccessManager()) {
            wp_die(esc_html__('You are not allowed to view this page.', 'rrze-multisite-manager'));
        }

        echo $this->template->render(
            'theme-details-page',
            [
                'theme_stylesheet' => $stylesheet,
                'theme_details' => $themeDetails,
                'theme_widget' => $themeWidget,
                'site_overview_widget' => $siteOverviewWidget,
                'theme_search_placeholder' => __('Search theme by name', 'rrze-multisite-manager'),
                'theme_details_base_url' => $this->getThemeDetailsUrl(),
                'mode_class' => 'rrze-msm-mode-' . $this->getColorMode(),
                'mode_toggle_label' => $this->getModeToggleLabel(),
                'theme_actions_html' => !empty($themeDetails) ? $this->renderThemeActionsHtml($themeDetails) : '',
                'theme_readme_html' => !empty($themeDetails['readme_markdown'])
                    ? $this->renderSimpleMarkdown((string)$themeDetails['readme_markdown'])
                    : '',
            ],
            $this
        );
    }


    protected function isNetworkPlugin(array $plugin): bool {
        return !empty($plugin['network_active']);
    }

    protected function isLocallyActivePlugin(array $plugin): bool {
        return (int)($plugin['site_count'] ?? 0) > 0 && empty($plugin['network_active']);
    }

    protected function isInactivePlugin(array $plugin): bool {
        return (int)($plugin['site_count'] ?? 0) <= 0;
    }

    public function renderSiteStatusPage(): void {
        $siteId = isset($_GET['site_id']) ? absint($_GET['site_id']) : 0;
        $statusAction = isset($_GET['status_action']) ? sanitize_key((string)$_GET['status_action']) : '';
        $site = $siteId > 0 ? get_site($siteId) : null;
        $siteName = '';
        $currentNote = '';
        $allowedActions = ['archive', 'spam'];

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to view this page.', 'rrze-multisite-manager'));
        }

        if (!$site instanceof \WP_Site || !in_array($statusAction, $allowedActions, true)) {
            wp_die(esc_html__('Invalid status action.', 'rrze-multisite-manager'));
        }

        if (is_main_site($siteId)) {
            wp_die(esc_html__('The main site cannot be changed in this way.', 'rrze-multisite-manager'));
        }

        $siteName = $this->getSiteName($site);
        $currentNote = (string)get_site_meta($siteId, self::META_STATUS_NOTE, true);

        echo $this->template->render(
            'site-status-page',
            [
                'site_id' => $siteId,
                'site_name' => $siteName,
                'site_url' => get_home_url($siteId, '/'),
                'status_action' => $statusAction,
                'status_action_label' => $statusAction === 'archive'
                    ? __('Archive', 'rrze-multisite-manager')
                    : __('Block', 'rrze-multisite-manager'),
                'status_action_description' => $statusAction === 'archive'
                    ? __('Sets the site status to archived.', 'rrze-multisite-manager')
                    : __('Sets the site status to blocked.', 'rrze-multisite-manager'),
                'current_note' => $currentNote,
                'form_action' => $this->getAdminPostActionUrl('rrze_multisite_manager_site_status'),
                'mode_class' => 'rrze-msm-mode-' . $this->getColorMode(),
                'mode_toggle_label' => $this->getModeToggleLabel(),
                'redirect_url' => $this->getSiteOverviewRedirectUrl(),
                'overview_tab' => $this->getCurrentSiteOverviewTab(),
            ],
            $this
        );
    }

    public function saveViews(): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these views.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_save_views');

        $widgets = $this->getWidgetInstances();
        $submittedViews = isset($_POST['views']) ? wp_unslash($_POST['views']) : [];
        $newViewName = isset($_POST['new_view_name']) ? sanitize_text_field((string)wp_unslash($_POST['new_view_name'])) : '';

        $this->viewManager->saveViews($submittedViews, array_keys($widgets), $newViewName, $this->getWidgetWidthOptions($widgets));

        $redirectUrl = add_query_arg(
            [
                'page' => $this->settings->getSettingsSlug(),
                'tab' => isset($_POST['settings_tab']) ? sanitize_key((string)wp_unslash($_POST['settings_tab'])) : 'views',
                'views-updated' => 'true',
            ],
            $this->getAdminPageBaseUrl()
        );

        wp_safe_redirect($redirectUrl);
        exit;
    }

    public function ajaxSaveWidgetOrder(): void {
        if (!$this->currentUserCanAccessManager()) {
            wp_send_json_error(['message' => 'forbidden'], 403);
        }

        check_ajax_referer('rrze-msm-save-widget-order', 'nonce');

        $view = isset($_POST['view']) ? sanitize_key((string)wp_unslash($_POST['view'])) : 'default';
        $order = isset($_POST['order']) && is_array($_POST['order']) ? wp_unslash($_POST['order']) : [];
        $widgets = $this->getWidgetInstances();
        $allowedIds = array_keys($widgets);
        $sanitizedOrder = [];
        $widgetId = '';
        $storedOrders = get_user_meta(get_current_user_id(), 'rrze_msm_widget_orders', true);

        foreach ($order as $widgetId) {
            $widgetId = sanitize_key((string)$widgetId);

            if (in_array($widgetId, $allowedIds, true) && !in_array($widgetId, $sanitizedOrder, true)) {
                $sanitizedOrder[] = $widgetId;
            }
        }

        if (!is_array($storedOrders)) {
            $storedOrders = [];
        }

        $storedOrders[$view] = $sanitizedOrder;
        update_user_meta(get_current_user_id(), 'rrze_msm_widget_orders', $storedOrders);

        wp_send_json_success();
    }

    public function ajaxSearchSites(): void {
        $searchTerm = isset($_GET['q']) ? sanitize_text_field((string)wp_unslash($_GET['q'])) : '';

        if (!$this->currentUserCanAccessManager()) {
            wp_send_json_error(['message' => 'forbidden'], 403);
        }

        check_ajax_referer('rrze-msm-search-sites', 'nonce');

        wp_send_json_success(
            [
                'results' => $this->metrics->searchSites($searchTerm, 20),
            ]
        );
    }

    public function ajaxSearchPlugins(): void {
        $searchTerm = isset($_GET['q']) ? sanitize_text_field((string)wp_unslash($_GET['q'])) : '';

        if (!$this->currentUserCanAccessManager()) {
            wp_send_json_error(['message' => 'forbidden'], 403);
        }

        check_ajax_referer('rrze-msm-search-plugins', 'nonce');

        wp_send_json_success(
            [
                'results' => $this->metrics->searchPlugins($searchTerm, 20),
            ]
        );
    }

    public function ajaxSearchThemes(): void {
        $searchTerm = isset($_GET['q']) ? sanitize_text_field((string)wp_unslash($_GET['q'])) : '';

        if (!$this->currentUserCanAccessManager()) {
            wp_send_json_error(['message' => 'forbidden'], 403);
        }

        check_ajax_referer('rrze-msm-search-themes', 'nonce');

        wp_send_json_success(
            [
                'results' => $this->metrics->searchThemes($searchTerm, 20),
            ]
        );
    }

    public function ajaxSearchSiteMedia(): void {
        $siteId = isset($_GET['site_id']) ? absint(wp_unslash($_GET['site_id'])) : 0;
        $searchTerm = isset($_GET['q']) ? sanitize_text_field((string)wp_unslash($_GET['q'])) : '';
        $attachments = [];
        $attachmentIds = [];
        $attachment = null;
        $results = [];

        if (!$this->currentUserCanAccessSiteStorageAnalysis($siteId)) {
            wp_send_json_error(['message' => 'forbidden'], 403);
        }

        check_ajax_referer('rrze-msm-search-site-media', 'nonce');

        if (mb_strlen($searchTerm) < 3) {
            wp_send_json_success(['results' => []]);
        }

        switch_to_blog($siteId);

        try {
            $attachments = get_posts([
                'post_type' => 'attachment',
                'post_status' => 'inherit',
                'posts_per_page' => 20,
                's' => $searchTerm,
                'orderby' => 'date',
                'order' => 'DESC',
            ]);

            foreach ($attachments as $attachment) {
                if ($attachment instanceof \WP_Post) {
                    $attachmentIds[] = (int)$attachment->ID;
                }
            }

            $attachments = get_posts([
                'post_type' => 'attachment',
                'post_status' => 'inherit',
                'posts_per_page' => 20,
                'meta_key' => '_wp_attached_file',
                'meta_value' => $searchTerm,
                'meta_compare' => 'LIKE',
                'orderby' => 'date',
                'order' => 'DESC',
            ]);

            foreach ($attachments as $attachment) {
                if ($attachment instanceof \WP_Post) {
                    $attachmentIds[] = (int)$attachment->ID;
                }
            }

            $attachmentIds = array_slice(array_values(array_unique(array_filter($attachmentIds))), 0, 20);

            foreach ($attachmentIds as $attachmentId) {
                $attachment = get_post($attachmentId);

                if (!$attachment instanceof \WP_Post || $attachment->post_type !== 'attachment') {
                    continue;
                }

                $results[] = [
                    'id' => (int)$attachment->ID,
                    'title' => trim((string)$attachment->post_title) !== ''
                        ? wp_strip_all_tags((string)$attachment->post_title)
                        : basename((string)get_attached_file($attachment->ID)),
                    'mime_type' => (string)$attachment->post_mime_type,
                ];
            }
        } finally {
            restore_current_blog();
        }

        wp_send_json_success(['results' => $results]);
    }

    public function ajaxRunFullDataCleanupBatch(): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_send_json_error(['message' => 'forbidden'], 403);
        }

        check_ajax_referer('rrze-msm-full-data-cleanup', 'nonce');

        try {
            $this->metrics->runFullDataCleanup();
        } catch (\Throwable $exception) {
            wp_send_json_error(['message' => $exception->getMessage()], 500);
        }

        wp_send_json_success($this->metrics->getFullDataCleanupStatus());
    }

    public function ajaxRunSiteStorageAnalysis(): void {
        $siteId = isset($_REQUEST['site_id']) ? absint(wp_unslash($_REQUEST['site_id'])) : 0;
        $restart = !empty($_REQUEST['restart']);
        $result = [];

        if (!$this->currentUserCanAccessSiteStorageAnalysis($siteId)) {
            wp_send_json_error(['message' => 'forbidden'], 403);
        }

        check_ajax_referer('rrze-msm-site-storage-analysis', 'nonce');

        if ($this->isSiteStorageAnalysisScheduledOnlyForSite($siteId)) {
            wp_send_json_error(
                ['message' => __('This storage analysis is processed by scheduled background tasks only.', 'rrze-multisite-manager')],
                403
            );
        }

        try {
            $result = $this->metrics->runSiteStorageAnalysisBatch($siteId, $restart);
        } catch (\Throwable $exception) {
            $this->logStorageAnalysisError($siteId, 'base', 'ajax', $restart, $exception->getMessage());
            wp_send_json_error(['message' => $exception->getMessage()], 500);
        }

        if (empty($result['success'])) {
            $this->logStorageAnalysisError(
                $siteId,
                'base',
                'ajax',
                $restart,
                (string)($result['message'] ?? ''),
                is_array($result['status'] ?? null) ? $result['status'] : []
            );
            wp_send_json_error($result, 400);
        }

        wp_send_json_success($result);
    }

    public function ajaxRunSiteStorageOrphanAnalysis(): void {
        $siteId = isset($_REQUEST['site_id']) ? absint(wp_unslash($_REQUEST['site_id'])) : 0;
        $restart = !empty($_REQUEST['restart']);
        $result = [];

        if (!$this->currentUserCanAccessSiteStorageAnalysis($siteId)) {
            wp_send_json_error(['message' => 'forbidden'], 403);
        }

        check_ajax_referer('rrze-msm-site-storage-orphan-analysis', 'nonce');

        if ($this->isSiteStorageAnalysisScheduledOnlyForSite($siteId)) {
            wp_send_json_error(
                ['message' => __('This storage analysis is processed by scheduled background tasks only.', 'rrze-multisite-manager')],
                403
            );
        }

        try {
            $result = $this->metrics->runSiteStorageOrphanAnalysisBatch($siteId, $restart);
        } catch (\Throwable $exception) {
            $this->logStorageAnalysisError($siteId, 'orphan', 'ajax', $restart, $exception->getMessage());
            wp_send_json_error(['message' => $exception->getMessage()], 500);
        }

        if (empty($result['success'])) {
            $this->logStorageAnalysisError(
                $siteId,
                'orphan',
                'ajax',
                $restart,
                (string)($result['message'] ?? ''),
                is_array($result['status'] ?? null) ? $result['status'] : []
            );
            wp_send_json_error($result, 400);
        }

        wp_send_json_success($result);
    }

    public function ajaxGetSiteStorageAnalysisStatus(): void {
        $siteId = isset($_REQUEST['site_id']) ? absint(wp_unslash($_REQUEST['site_id'])) : 0;

        if (!$this->currentUserCanAccessSiteStorageAnalysis($siteId)) {
            wp_send_json_error(['message' => 'forbidden'], 403);
        }

        check_ajax_referer('rrze-msm-site-storage-status', 'nonce');

        wp_send_json_success(
            [
                'status' => $this->metrics->getSiteStorageAnalysisProcessStatus($siteId),
            ]
        );
    }

    public function requestSiteStorageAnalysis(): void {
        $siteId = isset($_POST['site_id']) ? absint(wp_unslash($_POST['site_id'])) : 0;
        $redirectTo = isset($_POST['redirect_to']) ? esc_url_raw((string)wp_unslash($_POST['redirect_to'])) : '';
        $started = false;
        $isEligible = false;

        if (!$this->currentUserCanAccessSiteStorageAnalysis($siteId)) {
            wp_die(esc_html__('You are not allowed to perform this action.', 'rrze-multisite-manager'));
        }

        if (!$this->currentUserCanRequestSiteAnalysis()) {
            wp_die(esc_html__('You are not allowed to perform this action.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_msm_request_site_storage_analysis_' . $siteId);
        $isEligible = $this->storageAnalysisScheduler->isSiteEligible($siteId);
        $started = $isEligible && $this->storageAnalysisScheduler->startAnalysisNow($siteId);

        wp_safe_redirect(
            add_query_arg(
                ['storage_analysis_scheduled' => $started ? 'requested' : ($isEligible ? 'running' : 'inactive')],
                $redirectTo !== '' ? $redirectTo : $this->getSiteStorageAnalysisRedirectUrl($siteId)
            )
        );
        exit;
    }

    public function handleSiteStatusAction(): void {
        $siteId = isset($_REQUEST['site_id']) ? absint(wp_unslash($_REQUEST['site_id'])) : 0;
        $statusAction = isset($_REQUEST['status_action']) ? sanitize_key((string)wp_unslash($_REQUEST['status_action'])) : '';
        $note = isset($_POST['status_note']) ? sanitize_textarea_field((string)wp_unslash($_POST['status_note'])) : '';
        $site = $siteId > 0 ? get_site($siteId) : null;
        $isArchived = false;
        $isSpam = false;
        $isDeleted = false;
        $redirectUrl = $this->getSiteOverviewUrl();

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage site statuses.', 'rrze-multisite-manager'));
        }

        if (!$site instanceof \WP_Site) {
            wp_die(esc_html__('Invalid site.', 'rrze-multisite-manager'));
        }

        $isArchived = ((int)$site->archived === 1);
        $isSpam = ((int)$site->spam === 1);
        $isDeleted = ((int)$site->deleted === 1);

        if (is_main_site($siteId) && in_array($statusAction, ['archive', 'spam', 'delete'], true)) {
            wp_die(esc_html__('The main site cannot be changed in this way.', 'rrze-multisite-manager'));
        }

        if (in_array($statusAction, ['archive', 'spam'], true)) {
            if ($isArchived || $isSpam || (int)$site->deleted === 1) {
                wp_die(esc_html__('This site cannot be changed this way in its current status.', 'rrze-multisite-manager'));
            }

            check_admin_referer('rrze_multisite_manager_site_status_' . $statusAction . '_' . $siteId);
            $this->applySiteStatus($siteId, $statusAction, $note);
        } elseif ($statusAction === 'restore') {
            if (!$isArchived && !$isSpam && !$isDeleted) {
                wp_die(esc_html__('Only archived, blocked, or deletion-marked sites can be restored.', 'rrze-multisite-manager'));
            }

            check_admin_referer('rrze_multisite_manager_site_status_restore_' . $siteId);
            $this->restoreSiteStatus($siteId);
        } elseif ($statusAction === 'delete') {
            if (!$isArchived && !$isSpam) {
                wp_die(esc_html__('Only archived or blocked sites can be marked for deletion.', 'rrze-multisite-manager'));
            }

            check_admin_referer('rrze_multisite_manager_site_status_delete_' . $siteId);
            update_blog_status($siteId, 'deleted', 1);
            update_site_meta($siteId, self::META_DELETED_AT, current_time('mysql', true));
        } else {
            wp_die(esc_html__('Invalid status action.', 'rrze-multisite-manager'));
        }

        $storageAnalysisScheduler = new StorageAnalysisSchedulerService(new StorageAnalysisService($this->metrics), $this->config);

        if (!$storageAnalysisScheduler->isSiteEligible($siteId)) {
            $storageAnalysisScheduler->deactivateIneligibleSite($siteId);
        }

        (new ShortcodeBlockAnalysisSchedulerService($this->config))->reconcileSiteSchedule($siteId);

        if (!$this->metrics->refreshDashboardSiteStatus($siteId)) {
            $this->metrics->clearCache();
            $this->metrics->queueDashboardRefresh();
        }
        $redirectUrl = $this->getSiteOverviewRedirectUrl(
            [
                'status-updated' => 'true',
            ]
        );

        wp_safe_redirect($redirectUrl);
        exit;
    }

    public function handleSitePermanentDelete(): void {
        $siteId = isset($_REQUEST['site_id']) ? absint(wp_unslash($_REQUEST['site_id'])) : 0;
        $site = $siteId > 0 ? get_site($siteId) : null;

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to delete sites.', 'rrze-multisite-manager'));
        }

        if (!$site instanceof \WP_Site) {
            wp_die(esc_html__('Invalid site.', 'rrze-multisite-manager'));
        }

        if (is_main_site($siteId)) {
            wp_die(esc_html__('The main site cannot be permanently deleted.', 'rrze-multisite-manager'));
        }

        check_admin_referer('deleteblog_' . $siteId);
        wpmu_delete_blog($siteId, true);
        (new StorageAnalysisSchedulerService(new StorageAnalysisService($this->metrics), $this->config))->deactivateIneligibleSite($siteId);
        (new ShortcodeBlockAnalysisSchedulerService($this->config))->deactivateSite($siteId);

        if (!$this->metrics->refreshDashboardSiteStatus($siteId)) {
            $this->metrics->clearCache();
            $this->metrics->queueDashboardRefresh();
        }

        wp_safe_redirect(
            $this->getSiteOverviewRedirectUrl(
                [
                    'status-updated' => 'true',
                ]
            )
        );
        exit;
    }

    public function handleSiteOptionDelete(): void {
        $siteId = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
        $optionName = isset($_POST['option_name']) ? sanitize_text_field((string)wp_unslash($_POST['option_name'])) : '';
        $optionsTab = isset($_POST['options_tab']) ? sanitize_key((string)wp_unslash($_POST['options_tab'])) : 'all';
        $redirectUrl = $this->getSiteDetailsUrl($siteId);

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to delete site options.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_delete_site_option_' . $siteId . '_' . $optionName);

        if ($siteId <= 0 || $optionName === '') {
            wp_die(esc_html__('Invalid option.', 'rrze-multisite-manager'));
        }

        if ($this->isSiteOptionHiddenForCurrentUser($optionName)) {
            wp_die(esc_html__('This option is not visible to you and cannot be deleted here.', 'rrze-multisite-manager'));
        }

        if ($this->metrics->isWordPressCoreOptionName($optionName)) {
            wp_die(esc_html__('WordPress core options cannot be deleted here.', 'rrze-multisite-manager'));
        }

        $this->metrics->deleteSiteOption($siteId, $optionName);
        $this->metrics->clearCache();

        $redirectUrl = add_query_arg(
            [
                'site_id' => $siteId,
                'section' => 'options',
                'options_tab' => $optionsTab,
                'option_deleted' => $optionName,
            ],
            $this->getSiteDetailsUrl()
        ) . '#rrze-msm-site-options';

        wp_safe_redirect($redirectUrl);
        exit;
    }

    public function handleSiteOptionUpdate(): void {
        $siteId = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
        $optionName = isset($_POST['option_name']) ? sanitize_text_field((string)wp_unslash($_POST['option_name'])) : '';
        $optionsTab = isset($_POST['options_tab']) ? sanitize_key((string)wp_unslash($_POST['options_tab'])) : 'all';
        $rawValue = isset($_POST['option_raw_value']) ? (string)wp_unslash($_POST['option_raw_value']) : '';
        $redirectArgs = [
            'site_id' => $siteId,
            'section' => 'options',
            'options_tab' => $optionsTab,
        ];
        $redirectUrl = $this->getSiteDetailsUrl($siteId);

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to update site options.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_update_site_option_' . $siteId . '_' . $optionName);

        if ($siteId <= 0 || $optionName === '') {
            wp_die(esc_html__('Invalid option.', 'rrze-multisite-manager'));
        }

        if ($this->isSiteOptionHiddenForCurrentUser($optionName)) {
            wp_die(esc_html__('This option is not visible to you and cannot be edited here.', 'rrze-multisite-manager'));
        }

        if ($this->metrics->isWordPressCoreOptionName($optionName)) {
            wp_die(esc_html__('WordPress core options cannot be edited here.', 'rrze-multisite-manager'));
        }

        if (!$this->metrics->canDecodeEditedOptionValue($rawValue)) {
            $redirectUrl = add_query_arg(
                array_merge(
                    $redirectArgs,
                    [
                        'option_update_failed' => $optionName,
                    ]
                ),
                $this->getSiteDetailsUrl()
            ) . '#rrze-msm-site-options';

            wp_safe_redirect($redirectUrl);
            exit;
        }

        if (!$this->metrics->updateSiteOption($siteId, $optionName, $rawValue)) {
            $redirectUrl = add_query_arg(
                array_merge(
                    $redirectArgs,
                    [
                        'option_update_failed' => $optionName,
                    ]
                ),
                $this->getSiteDetailsUrl()
            ) . '#rrze-msm-site-options';

            wp_safe_redirect($redirectUrl);
            exit;
        }

        $this->metrics->clearCache();

        $redirectUrl = add_query_arg(
            array_merge(
                $redirectArgs,
                [
                    'option_updated' => $optionName,
                ]
            ),
            $this->getSiteDetailsUrl()
        ) . '#rrze-msm-site-options';

        wp_safe_redirect($redirectUrl);
        exit;
    }

    public function handleSiteOptionDownload(): void {
        $siteId = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
        $optionName = isset($_POST['option_name']) ? sanitize_text_field((string)wp_unslash($_POST['option_name'])) : '';
        $download = [];
        $filename = '';
        $contentType = '';

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to download site options.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_download_site_option_' . $siteId . '_' . $optionName);

        if ($siteId <= 0 || $optionName === '') {
            wp_die(esc_html__('Invalid option.', 'rrze-multisite-manager'));
        }

        if ($this->isSiteOptionHiddenForCurrentUser($optionName)) {
            wp_die(esc_html__('This option is not visible to you and cannot be downloaded here.', 'rrze-multisite-manager'));
        }

        $download = $this->metrics->getSiteOptionDownload($siteId, $optionName);

        if (!is_array($download) || !isset($download['content'], $download['extension'], $download['content_type'])) {
            wp_die(esc_html__('The option could not be downloaded.', 'rrze-multisite-manager'));
        }

        $filename = sanitize_file_name($optionName) . '.' . sanitize_key((string)$download['extension']);
        $contentType = sanitize_text_field((string)$download['content_type']);

        nocache_headers();
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The downloaded option content must be sent unchanged.
        echo (string)$download['content'];
        exit;
    }

    public function handleSiteMonitoringStatusUpdate(): void {
        $siteId = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
        $operationalStatus = isset($_POST['operational_status']) ? sanitize_key((string)wp_unslash($_POST['operational_status'])) : '';
        $monitoringNote = isset($_POST['monitoring_note']) ? sanitize_textarea_field((string)wp_unslash($_POST['monitoring_note'])) : '';
        $redirectUrl = $this->getSiteDetailsUrl($siteId);
        $allowedStatuses = array_keys($this->getOperationalStatusOptions());
        $currentStatus = '';
        $timestamp = current_time('mysql', true);

        if (!$this->currentUserCanAccessManager()) {
            wp_die(esc_html__('You are not allowed to update monitoring data.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_update_site_monitoring_status_' . $siteId);

        if ($siteId <= 0 || !get_site($siteId) instanceof \WP_Site) {
            wp_die(esc_html__('Invalid site.', 'rrze-multisite-manager'));
        }

        if (!in_array($operationalStatus, $allowedStatuses, true)) {
            wp_die(esc_html__('Invalid operational status.', 'rrze-multisite-manager'));
        }

        $currentStatus = (string)get_site_meta($siteId, self::META_OPERATIONAL_STATUS, true);

        if ($operationalStatus === '') {
            if ($currentStatus !== '') {
                update_site_meta($siteId, self::META_PREVIOUS_OPERATIONAL_STATUS, $currentStatus);
                update_site_meta($siteId, self::META_OPERATIONAL_STATUS_CHANGED_AT, $timestamp);
            }

            delete_site_meta($siteId, self::META_OPERATIONAL_STATUS);
            delete_site_meta($siteId, self::META_OPERATIONAL_STATUS_SOURCE);
        } else {
            if ($currentStatus !== $operationalStatus) {
                update_site_meta($siteId, self::META_PREVIOUS_OPERATIONAL_STATUS, $currentStatus);
                update_site_meta($siteId, self::META_OPERATIONAL_STATUS_CHANGED_AT, $timestamp);
            }

            update_site_meta($siteId, self::META_OPERATIONAL_STATUS, $operationalStatus);
            update_site_meta($siteId, self::META_OPERATIONAL_STATUS_SOURCE, 'manual');
        }

        if ($monitoringNote === '') {
            delete_site_meta($siteId, self::META_MONITORING_NOTE);
        } else {
            update_site_meta($siteId, self::META_MONITORING_NOTE, $monitoringNote);
        }

        $this->metrics->clearCache();

        $redirectUrl = add_query_arg(
            [
                'site_id' => $siteId,
                'monitoring-status-updated' => 'true',
            ],
            $this->getSiteDetailsUrl()
        );

        wp_safe_redirect($redirectUrl . '#rrze-msm-site-monitoring');
        exit;
    }

    public function handleOrphanFileDelete(): void {
        $siteId = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
        $relativePath = isset($_POST['relative_path']) ? sanitize_text_field((string)wp_unslash($_POST['relative_path'])) : '';
        $relativePaths = isset($_POST['relative_paths']) && is_array($_POST['relative_paths'])
            ? array_values(array_filter(array_map('sanitize_text_field', wp_unslash((array)$_POST['relative_paths']))))
            : [];
        $attachmentIds = isset($_POST['attachment_ids']) && is_array($_POST['attachment_ids'])
            ? array_values(array_filter(array_map('absint', wp_unslash((array)$_POST['attachment_ids']))))
            : [];
        $redirectUrl = $this->getSiteStorageAnalysisRedirectUrl($siteId);
        $result = [];
        $deletedCount = 0;
        $deletedPaths = [];
        $errors = [];
        $path = '';

        if (!$this->currentUserCanDeleteSiteStorageFiles($siteId)) {
            wp_die(esc_html__('You are not allowed to delete upload files.', 'rrze-multisite-manager'));
        }

        if (!empty($relativePaths) || !empty($attachmentIds)) {
            check_admin_referer('rrze_multisite_manager_delete_orphan_files_' . $siteId);
        } else {
            check_admin_referer('rrze_multisite_manager_delete_orphan_file_' . $siteId . '_' . $relativePath);
        }

        if ($siteId <= 0 || ($relativePath === '' && empty($relativePaths) && empty($attachmentIds))) {
            wp_die(esc_html__('Invalid file.', 'rrze-multisite-manager'));
        }

        if (!empty($relativePaths)) {
            foreach ($relativePaths as $path) {
                if (!is_string($path) || trim($path) === '') {
                    continue;
                }

                $result = $this->metrics->deleteSiteOrphanFile($siteId, $path);

                if (!empty($result['deleted'])) {
                    $deletedCount++;
                    $deletedPaths[] = $path;
                    continue;
                }

                $errors[] = sprintf(
                    '%1$s: %2$s',
                    $path,
                    (string)($result['message'] ?? __('The file could not be deleted.', 'rrze-multisite-manager'))
                );
            }
        } elseif (!empty($attachmentIds)) {
            foreach ($attachmentIds as $attachmentId) {
                if ($attachmentId <= 0) {
                    continue;
                }

                $result = $this->metrics->deleteSiteUnusedAttachment($siteId, $attachmentId);

                if (!empty($result['deleted'])) {
                    $deletedCount++;
                    $deletedPaths[] = (string)($result['path'] ?? $attachmentId);
                    continue;
                }

                $errors[] = sprintf(
                    '%1$s: %2$s',
                    (string)$attachmentId,
                    (string)($result['message'] ?? __('The media library entry could not be deleted.', 'rrze-multisite-manager'))
                );
            }
        } else {
            $result = $this->metrics->deleteSiteOrphanFile($siteId, $relativePath);

            if (!empty($result['deleted'])) {
                $deletedCount = 1;
                $deletedPaths[] = $relativePath;
            } else {
                $errors[] = (string)($result['message'] ?? __('The file could not be deleted.', 'rrze-multisite-manager'));
            }
        }

        if ($deletedCount > 0) {
            set_site_transient(
                'rrze_msm_orphan_file_delete_notice_' . get_current_user_id() . '_' . $siteId,
                [
                    'count' => $deletedCount,
                    'files' => array_values(array_slice($deletedPaths, 0, 10)),
                ],
                5 * MINUTE_IN_SECONDS
            );
        }

        if ($deletedCount > 0 && empty($errors)) {
            $redirectUrl = add_query_arg(
                [
                    'site_id' => $siteId,
                    'orphan_file_delete_notice' => '1',
                ],
                $this->getSiteStorageAnalysisRedirectUrl($siteId) . '#rrze-msm-unused-attachments'
            );
        } else {
            $redirectUrl = add_query_arg(
                [
                    'site_id' => $siteId,
                    'orphan_file_deleted_count' => $deletedCount,
                    'orphan_file_error' => rawurlencode(implode(' | ', array_slice($errors, 0, 5))),
                ],
                $this->getSiteStorageAnalysisRedirectUrl($siteId)
            );
        }

        wp_safe_redirect($redirectUrl);
        exit;
    }

    /**
     * Deletes a plugin folder in the uploads directory with all its files.
     * Allowed for the same users as deleting single files, only with the
     * confirmation checkbox, and refused by PluginUploadFolderService while a
     * plugin of the folder is active on the website.
     */
    public function handlePluginFolderDelete(): void {
        $siteId = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
        $folder = isset($_POST['folder']) ? sanitize_text_field((string)wp_unslash($_POST['folder'])) : '';
        $confirmed = !empty($_POST['confirm_delete']);
        $result = [];

        if (!$this->currentUserCanDeleteSiteStorageFiles($siteId)) {
            wp_die(esc_html__('You are not allowed to delete upload files.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_delete_plugin_folder_' . $siteId . '_' . $folder);

        if ($siteId <= 0 || $folder === '') {
            wp_die(esc_html__('Invalid folder.', 'rrze-multisite-manager'));
        }

        $result = $confirmed
            ? (new PluginUploadFolderService($this->config))->deleteFolder($siteId, $folder)
            : ['deleted' => false, 'complete' => false, 'files' => 0, 'bytes' => 0, 'message' => __('Please confirm that the folder and all its files are to be deleted.', 'rrze-multisite-manager')];
        $result['folder'] = $folder;

        set_site_transient('rrze_msm_plugin_folder_notice_' . get_current_user_id() . '_' . $siteId, $result, 5 * MINUTE_IN_SECONDS);
        wp_safe_redirect(add_query_arg(
            [
                'site_id' => $siteId,
                'plugin_folder_notice' => '1',
            ],
            $this->getSiteStorageAnalysisRedirectUrl($siteId) . '#rrze-msm-plugin-folders'
        ));
        exit;
    }

    public function handleSiteOptionGroupDelete(): void {
        $siteId = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
        $groupKey = isset($_POST['group_key']) ? sanitize_key((string)wp_unslash($_POST['group_key'])) : '';
        $redirectUrl = $this->getSiteDetailsUrl($siteId);
        $deletedCount = 0;

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to delete site options.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_delete_site_option_group_' . $siteId . '_' . $groupKey);

        if ($siteId <= 0 || $groupKey === '') {
            wp_die(esc_html__('Invalid option group.', 'rrze-multisite-manager'));
        }

        if ($this->metrics->isWordPressCoreOptionGroup($groupKey)) {
            wp_die(esc_html__('The WordPress core group cannot be deleted here.', 'rrze-multisite-manager'));
        }

        $deletedCount = $this->metrics->deleteSiteOptionGroup($siteId, $groupKey);
        $this->metrics->clearCache();

        $redirectUrl = add_query_arg(
            [
                'site_id' => $siteId,
                'section' => 'options',
                'options_tab' => $groupKey,
                'option_group_deleted' => $groupKey,
                'option_group_deleted_count' => $deletedCount,
            ],
            $this->getSiteDetailsUrl()
        ) . '#rrze-msm-site-options';

        wp_safe_redirect($redirectUrl);
        exit;
    }

    public function handlePostTypeDelete(): void {
        $siteId = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
        $postType = isset($_POST['post_type']) ? sanitize_key((string)wp_unslash($_POST['post_type'])) : '';
        $confirmDelete = isset($_POST['confirm_delete']) ? sanitize_text_field((string)wp_unslash($_POST['confirm_delete'])) : '';
        $deletedCount = 0;
        $redirectUrl = $this->getSiteDetailsUrl($siteId);

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to delete post type entries.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_delete_post_type_entries_' . $siteId);

        if ($siteId <= 0 || $postType === '') {
            wp_die(esc_html__('Invalid custom post type.', 'rrze-multisite-manager'));
        }

        if ($confirmDelete !== '1') {
            wp_die(esc_html__('The security confirmation is missing.', 'rrze-multisite-manager'));
        }

        $deletedCount = $this->metrics->deletePostTypeEntries($siteId, $postType);
        $this->metrics->clearCache();

        $redirectUrl = add_query_arg(
            [
                'site_id' => $siteId,
                'section' => 'content',
                'content_tab' => 'custom-post-types',
                'deleted_post_type' => $postType,
                'deleted_post_type_count' => $deletedCount,
            ],
            $this->getSiteDetailsUrl()
        ) . '#rrze-msm-site-content';

        wp_safe_redirect($redirectUrl);
        exit;
    }

    /** Deactivates one locally active plugin without loading the target site's plugin screen. */
    public function handleSitePluginDeactivate(): void {
        $siteId = isset($_REQUEST['site_id']) ? absint(wp_unslash($_REQUEST['site_id'])) : 0;
        $pluginFile = isset($_REQUEST['plugin']) ? plugin_basename(sanitize_text_field((string)wp_unslash($_REQUEST['plugin']))) : '';
        $site = $siteId > 0 ? get_site($siteId) : null;

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to deactivate plugins for websites.', 'rrze-multisite-manager'));
        }

        if (!$site instanceof \WP_Site || $pluginFile === '') {
            wp_die(esc_html__('Invalid website or plugin.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_deactivate_site_plugin_' . $siteId . '_' . $pluginFile);
        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        $availablePlugins = get_plugins();

        if (!isset($availablePlugins[$pluginFile])) {
            wp_die(esc_html__('The selected plugin is not installed.', 'rrze-multisite-manager'));
        }

        if (isset(((array)get_site_option('active_sitewide_plugins', []))[$pluginFile])) {
            wp_die(esc_html__('A network-active plugin cannot be deactivated for only one website.', 'rrze-multisite-manager'));
        }

        if (!in_array($pluginFile, (array)get_blog_option($siteId, 'active_plugins', []), true)) {
            wp_die(esc_html__('The selected plugin is not active for this website.', 'rrze-multisite-manager'));
        }

        switch_to_blog($siteId);
        try {
            deactivate_plugins($pluginFile, false, false);
        } finally {
            restore_current_blog();
        }

        $this->metrics->clearCache();
        wp_safe_redirect(
            add_query_arg(
                [
                    'site_id' => $siteId,
                    'section' => 'plugins',
                    'plugin_deactivated' => 1,
                ],
                $this->getSiteDetailsUrl()
            ) . '#rrze-msm-site-plugins'
        );
        exit;
    }

    /**
     * Activates a theme that is allowed for the website, like Appearance >
     * Themes > Activate on that website. switch_theme() runs in the website's
     * context; the theme's own after_switch_theme handling follows on that
     * website's next request (check_theme_switched()).
     */
    public function handleSiteThemeActivate(): void {
        $siteId = isset($_REQUEST['site_id']) ? absint(wp_unslash($_REQUEST['site_id'])) : 0;
        $stylesheet = isset($_REQUEST['stylesheet']) ? sanitize_text_field((string)wp_unslash($_REQUEST['stylesheet'])) : '';
        $site = $siteId > 0 ? get_site($siteId) : null;
        $theme = null;

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to activate themes for websites.', 'rrze-multisite-manager'));
        }

        if (!$site instanceof \WP_Site || $stylesheet === '') {
            wp_die(esc_html__('Invalid website or theme.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_activate_site_theme_' . $siteId . '_' . $stylesheet);
        $theme = wp_get_theme($stylesheet);

        if (!$theme->exists() || $theme->errors()) {
            wp_die(esc_html__('The selected theme is not installed or is broken.', 'rrze-multisite-manager'));
        }

        if (!$theme->is_allowed('both', $siteId)) {
            wp_die(esc_html__('The selected theme is not allowed for this website.', 'rrze-multisite-manager'));
        }

        switch_to_blog($siteId);
        try {
            if (get_stylesheet() !== $stylesheet) {
                switch_theme($stylesheet);
            }
        } finally {
            restore_current_blog();
        }

        $this->metrics->clearCache();
        wp_safe_redirect(
            add_query_arg(
                [
                    'site_id' => $siteId,
                    'section' => 'theme',
                    'theme_activated' => 1,
                ],
                $this->getSiteDetailsUrl()
            ) . '#rrze-msm-site-theme'
        );
        exit;
    }

    /**
     * Enables an installed theme for one website, as Network Admin > Sites >
     * Edit > Themes does. The network-wide allow list is not changed.
     */
    public function handleSiteThemeEnable(): void {
        $siteId = isset($_REQUEST['site_id']) ? absint(wp_unslash($_REQUEST['site_id'])) : 0;
        $stylesheet = isset($_REQUEST['stylesheet']) ? sanitize_text_field((string)wp_unslash($_REQUEST['stylesheet'])) : '';
        $site = $siteId > 0 ? get_site($siteId) : null;
        $theme = null;

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to enable themes for websites.', 'rrze-multisite-manager'));
        }

        if (!$site instanceof \WP_Site || $stylesheet === '') {
            wp_die(esc_html__('Invalid website or theme.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_enable_site_theme_' . $siteId . '_' . $stylesheet);
        $theme = wp_get_theme($stylesheet);

        if (!$theme->exists() || $theme->errors()) {
            wp_die(esc_html__('The selected theme is not installed or is broken.', 'rrze-multisite-manager'));
        }

        if (!$theme->is_allowed('both', $siteId)) {
            $this->enableThemeForSite($siteId, $stylesheet);
        }

        $this->metrics->clearCache();
        wp_safe_redirect(
            add_query_arg(
                [
                    'site_id' => $siteId,
                    'section' => 'theme',
                    'theme_enabled' => 1,
                ],
                $this->getSiteDetailsUrl()
            ) . '#rrze-msm-site-unallowed-themes'
        );
        exit;
    }

    /**
     * Same steps as wp-admin/network/site-themes.php (action "enable"): add
     * the stylesheet to the website option allowedthemes, not autoloaded.
     */
    protected function enableThemeForSite(int $siteId, string $stylesheet): void {
        $allowedThemes = [];

        switch_to_blog($siteId);
        try {
            $allowedThemes = get_option('allowedthemes');
            $allowedThemes = is_array($allowedThemes) ? $allowedThemes : [];
            $allowedThemes[$stylesheet] = true;
            update_option('allowedthemes', $allowedThemes, false);
        } finally {
            restore_current_blog();
        }
    }

    public function getSiteThemeEnableUrl(int $siteId, string $stylesheet): string {
        return wp_nonce_url(
            add_query_arg(
                [
                    'action' => 'rrze_multisite_manager_enable_site_theme',
                    'site_id' => $siteId,
                    'stylesheet' => $stylesheet,
                ],
                admin_url('admin-post.php')
            ),
            'rrze_multisite_manager_enable_site_theme_' . $siteId . '_' . $stylesheet
        );
    }

    public function getSiteThemeActivateUrl(int $siteId, string $stylesheet): string {
        return wp_nonce_url(
            add_query_arg(
                [
                    'action' => 'rrze_multisite_manager_activate_site_theme',
                    'site_id' => $siteId,
                    'stylesheet' => $stylesheet,
                ],
                admin_url('admin-post.php')
            ),
            'rrze_multisite_manager_activate_site_theme_' . $siteId . '_' . $stylesheet
        );
    }

    /**
     * Live preview in the website's own dashboard, as on Appearance > Themes:
     * block themes open the Site Editor preview, classic themes the Customizer.
     */
    public function getSiteThemePreviewUrl(int $siteId, string $stylesheet, bool $isBlockTheme): string {
        $return = get_admin_url($siteId, 'themes.php');

        if ($isBlockTheme) {
            return add_query_arg(
                [
                    'wp_theme_preview' => $stylesheet,
                    'return' => rawurlencode($return),
                ],
                get_admin_url($siteId, 'site-editor.php')
            );
        }

        return add_query_arg(
            [
                'theme' => $stylesheet,
                'return' => rawurlencode($return),
            ],
            get_admin_url($siteId, 'customize.php')
        );
    }

    public function maybeRefreshMetricsCache(): bool {
        $nonce = isset($_POST['rrze_msm_refresh_nonce']) ? sanitize_text_field((string)wp_unslash($_POST['rrze_msm_refresh_nonce'])) : '';
        $refresh = isset($_POST['rrze_msm_refresh']) ? sanitize_text_field((string)wp_unslash($_POST['rrze_msm_refresh'])) : '';

        if ($refresh !== '1') {
            return false;
        }

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            return false;
        }

        if (!wp_verify_nonce($nonce, 'rrze-msm-refresh')) {
            return false;
        }

        $this->metrics->clearCache();
        return true;
    }

    protected function currentUserCanAccessManager(): bool {
        return current_user_can((string)($this->config->getMenuSettings()['capability'] ?? 'rrze_multisite_manager_access'));
    }

    protected function hasLocalStorageAnalysis(int $siteId): bool {
        if ($siteId <= 0) {
            return false;
        }

        return $this->storageAnalysisScheduler->getSiteAssignmentMode($siteId) !== 'unassigned'
            || !empty($this->metrics->getCachedSiteStorageAnalysis($siteId));
    }

    protected function hasLocalShortcodeBlockAnalysis(int $siteId): bool {
        if ($siteId <= 0) {
            return false;
        }

        return $this->shortcodeBlockAnalysisScheduler->getSiteAssignmentMode($siteId) !== 'unassigned'
            || !empty($this->shortcodeBlockAnalysisScheduler->getResult($siteId));
    }

    protected function currentUserCanAccessSiteStorageAnalysis(int $siteId): bool {
        if ($this->currentUserCanAccessManager()) {
            return true;
        }

        return $siteId > 0
            && $siteId === get_current_blog_id()
            && current_user_can('manage_options')
            && current_user_can('upload_files');
    }

    protected function currentUserCanAccessShortcodeBlockAnalysis(int $siteId): bool {
        if ($this->currentUserCanUseNetworkAdminFeatures()) {
            return true;
        }

        return $siteId > 0
            && $siteId === get_current_blog_id()
            && current_user_can('manage_options');
    }

    protected function currentUserCanDeleteSiteStorageFiles(int $siteId): bool {
        if ($this->currentUserCanUseNetworkAdminFeatures()) {
            return true;
        }

        return $siteId > 0
            && $siteId === get_current_blog_id()
            && current_user_can('manage_options')
            && current_user_can('upload_files');
    }

    protected function currentUserCanUseNetworkAdminFeatures(): bool {
        return is_super_admin();
    }

    protected function currentUserCanRequestSiteAnalysis(): bool {
        if (is_super_admin()) {
            return true;
        }

        $user = wp_get_current_user();

        return $user instanceof \WP_User
            && in_array('websupport', (array)$user->roles, true);
    }

    protected function getNetworkAdministratorEmail(): string {
        $email = sanitize_email((string)get_network_option(get_current_network_id(), 'admin_email', ''));

        if ($email !== '') {
            return $email;
        }

        return sanitize_email((string)get_site_option('admin_email', ''));
    }

    protected function getSuperAdminOnlySiteOptions(): array {
        $visibilitySettings = $this->config->getVisibilitySettings();
        $optionNames = $visibilitySettings['superadmin_only_site_options'] ?? [];

        if (!is_array($optionNames)) {
            return [];
        }

        return array_values(
            array_filter(
                array_map(
                    'strval',
                    $optionNames
                ),
                [$this, 'isNonEmptyString']
            )
        );
    }

    protected function isSiteOptionHiddenForCurrentUser(string $optionName): bool {
        if ($this->currentUserCanUseNetworkAdminFeatures()) {
            return false;
        }

        return in_array($optionName, $this->getSuperAdminOnlySiteOptions(), true);
    }

    protected function filterVisibleSiteOptionGroups(array $groups): array {
        $visibleGroups = [];
        $hiddenCountsByGroup = [];
        $group = [];
        $groupKey = '';
        $hiddenOptionName = '';

        if ($this->currentUserCanUseNetworkAdminFeatures()) {
            return $groups;
        }

        foreach ($this->getSuperAdminOnlySiteOptions() as $hiddenOptionName) {
            $groupKey = $this->metrics->getOptionGroupKeyForName($hiddenOptionName);

            if (!isset($hiddenCountsByGroup[$groupKey])) {
                $hiddenCountsByGroup[$groupKey] = 0;
            }

            $hiddenCountsByGroup[$groupKey]++;
        }

        foreach ($groups as $group) {
            if (!is_array($group)) {
                continue;
            }

            $groupKey = (string)($group['slug'] ?? '');

            if ($groupKey === '') {
                continue;
            }

            if (isset($group['count'])) {
                $group['count'] = max(0, (int)$group['count'] - (int)($hiddenCountsByGroup[$groupKey] ?? 0));
            }

            if ((int)($group['count'] ?? 0) <= 0 && $groupKey !== 'all') {
                continue;
            }

            $visibleGroups[] = $group;
        }

        return $visibleGroups;
    }

    protected function filterVisibleSiteOptionGroupDetail(array $group): array {
        $option = [];
        $visibleOptions = [];
        $isSuperadminOnly = false;

        if (empty($group['options']) || !is_array($group['options'])) {
            return $group;
        }

        foreach ($group['options'] as $option) {
            if (!is_array($option)) {
                continue;
            }

            $isSuperadminOnly = $this->isOptionReservedForSuperAdmins((string)($option['name'] ?? ''));
            $option['is_superadmin_only'] = $isSuperadminOnly;

            if (!$this->currentUserCanUseNetworkAdminFeatures() && $isSuperadminOnly) {
                continue;
            }

            $visibleOptions[] = $option;
        }

        $group['options'] = $visibleOptions;
        $group['count'] = count($visibleOptions);

        return $group;
    }

    protected function isNonEmptyString(mixed $value): bool {
        return is_string($value) && trim($value) !== '';
    }

    protected function isOptionReservedForSuperAdmins(string $optionName): bool {
        return in_array($optionName, $this->getSuperAdminOnlySiteOptions(), true);
    }

    /**
     * The manager pages are registered only in the main site's dashboard
     * (registerMenu()); the network admin registers just a redirect page.
     * Links and redirects therefore always target the main site, also when
     * they are built on another website, e.g. on its local Tools pages.
     */
    protected function getAdminPageBaseUrl(): string {
        return get_admin_url(get_main_site_id(), 'admin.php');
    }

    protected function getAdminPostActionUrl(string $action, int $siteId = 0): string {
        return add_query_arg(
            [
                'action' => $action,
            ],
            $siteId > 0 ? get_admin_url($siteId, 'admin-post.php') : admin_url('admin-post.php')
        );
    }

    protected function getDashboardUrl(): string {
        return add_query_arg(
            [
                'page' => (string)($this->config->getMenuSettings()['dashboard_slug'] ?? 'rrze-multisite-manager-dashboard'),
            ],
            $this->getAdminPageBaseUrl()
        );
    }

    protected function getMainSiteDashboardUrl(): string {
        return add_query_arg(
            [
                'page' => (string)($this->config->getMenuSettings()['dashboard_slug'] ?? 'rrze-multisite-manager-dashboard'),
            ],
            get_admin_url(get_main_site_id(), 'admin.php')
        );
    }

    protected function getSettingsUrl(string $tab = 'general'): string {
        return add_query_arg(
            [
                'page' => $this->settings->getSettingsSlug(),
                'tab' => $tab,
            ],
            $this->getAdminPageBaseUrl()
        );
    }

    protected function isNetworkAdminUrl(string $url): bool {
        return str_contains($url, '/wp-admin/network/');
    }

    public function getCurrentViewSlug(): string {
        $view = isset($_GET['view']) ? sanitize_key((string)$_GET['view']) : 'default';
        return $view === '' ? 'default' : $view;
    }

    /**
     * Widths the user picked with the width icons of the widgets, stored by
     * the script as cookie per view (JSON: widget id => width key). Each
     * widget checks the value against its own widths when rendering.
     *
     * @return array<string, string>
     */
    protected function getUserWidgetWidths(string $viewSlug): array {
        $cookieName = 'rrze_msm_widget_widths_' . sanitize_key($viewSlug);
        $decoded = isset($_COOKIE[$cookieName]) ? json_decode((string)wp_unslash($_COOKIE[$cookieName]), true) : null;
        $widths = [];
        $widgetId = '';
        $width = '';

        if (!is_array($decoded)) {
            return [];
        }

        foreach ($decoded as $widgetId => $width) {
            $widgetId = sanitize_key((string)$widgetId);
            $width = is_string($width) ? sanitize_key($width) : '';

            if ($widgetId !== '' && isset(Config::WIDGET_WIDTHS[$width])) {
                $widths[$widgetId] = $width;
            }
        }

        return $widths;
    }

    public function getColorMode(): string {
        $mode = isset($_COOKIE['rrze_msm_color_mode']) ? sanitize_key((string)wp_unslash($_COOKIE['rrze_msm_color_mode'])) : 'light';
        return $mode === 'dark' ? 'dark' : 'light';
    }

    public function getModeToggleLabel(): string {
        return $this->getColorMode() === 'dark'
            ? __('Light Mode', 'rrze-multisite-manager')
            : __('Dark Mode', 'rrze-multisite-manager');
    }

    public function getStatusActionPageUrl(int $siteId, string $statusAction): string {
        return add_query_arg(
            [
                'page' => (string)($this->config->getMenuSettings()['site_status_slug'] ?? 'rrze-multisite-manager-site-status'),
                'site_id' => $siteId,
                'status_action' => $statusAction,
            ],
            $this->getAdminPageBaseUrl()
        );
    }

    public function getStatusActionSubmitUrl(int $siteId, string $statusAction): string {
        return wp_nonce_url(
            add_query_arg(
                [
                    'site_id' => $siteId,
                    'status_action' => $statusAction,
                ],
                $this->getAdminPostActionUrl('rrze_multisite_manager_site_status')
            ),
            'rrze_multisite_manager_site_status_' . $statusAction . '_' . $siteId
        );
    }

    public function getSiteOverviewUrl(): string {
        return add_query_arg(
            [
                'page' => (string)($this->config->getMenuSettings()['site_overview_slug'] ?? 'rrze-multisite-manager-site-overview'),
            ],
            $this->getAdminPageBaseUrl()
        );
    }

    protected function getNetworkUsersUrl(): string {
        return add_query_arg(
            [
                'page' => 'rrze-multisite-manager-users',
            ],
            $this->getAdminPageBaseUrl()
        );
    }

    protected function getNetworkUsersDeleteConfirmationTransientKey(string $token): string {
        return 'rrze_msm_network_users_delete_' . get_current_user_id() . '_' . sanitize_key($token);
    }

    protected function getCurrentSiteOverviewTab(): string {
        $tab = isset($_REQUEST['tab']) ? sanitize_key((string)wp_unslash($_REQUEST['tab'])) : '';
        $allowedTabs = ['all', 'active', 'archived', 'blocked', 'deleted', 'provisioning', 'dns-missing', 'unreachable'];

        if (!in_array($tab, $allowedTabs, true)) {
            return 'all';
        }

        return $tab;
    }

    protected function getSiteOverviewRedirectUrl(array $args = []): string {
        $queryArgs = array_merge(
            [
                'page' => (string)($this->config->getMenuSettings()['site_overview_slug'] ?? 'rrze-multisite-manager-site-overview'),
                'tab' => $this->getCurrentSiteOverviewTab(),
            ],
            $args
        );

        return add_query_arg($queryArgs, $this->getAdminPageBaseUrl());
    }

    public function getEnvironmentOverviewUrl(): string {
        return add_query_arg(
            [
                'page' => (string)($this->config->getMenuSettings()['environment_overview_slug'] ?? 'rrze-multisite-manager-environment-overview'),
            ],
            $this->getAdminPageBaseUrl()
        );
    }

    public function getSiteDetailsUrl(int $siteId = 0): string {
        $args = [
            'page' => (string)($this->config->getMenuSettings()['site_details_slug'] ?? 'rrze-multisite-manager-site-details'),
        ];

        if ($siteId > 0) {
            $args['site_id'] = $siteId;
        }

        return add_query_arg($args, $this->getAdminPageBaseUrl());
    }

    public function getSiteStorageAnalysisUrl(int $siteId = 0): string {
        $args = [
            'page' => (string)($this->config->getMenuSettings()['site_storage_analysis_slug'] ?? 'rrze-multisite-manager-site-storage-analysis'),
        ];

        if ($siteId > 0) {
            $args['site_id'] = $siteId;
        }

        return add_query_arg($args, $this->getAdminPageBaseUrl());
    }

    public function getShortcodeBlockAnalysisUrl(int $siteId = 0): string {
        $args = [
            'page' => (string)($this->config->getMenuSettings()['shortcode_block_analysis_slug'] ?? 'rrze-multisite-manager-shortcodes-blocks'),
        ];

        if ($siteId > 0) {
            $args['site_id'] = $siteId;
        }

        return add_query_arg($args, $this->getAdminPageBaseUrl());
    }

    protected function getCurrentShortcodeBlockAnalysisUrl(): string {
        return add_query_arg(
            [
                'page' => (string)($this->config->getMenuSettings()['shortcode_block_analysis_tools_slug'] ?? 'rrze-multisite-manager-shortcodes-blocks-tools'),
            ],
            admin_url('tools.php')
        );
    }

    protected function getShortcodeBlockAnalysisRedirectUrl(int $siteId): string {
        if ($siteId === get_current_blog_id() && $this->isCurrentShortcodeBlockToolsPage()) {
            return $this->getCurrentShortcodeBlockAnalysisUrl();
        }

        return $this->getShortcodeBlockAnalysisUrl($siteId);
    }

    protected function getCurrentSiteStorageAnalysisUrl(): string {
        return add_query_arg(
            [
                'page' => (string)($this->config->getMenuSettings()['site_storage_analysis_media_slug'] ?? 'rrze-multisite-manager-media-storage-analysis'),
            ],
            // The local analysis page is registered with add_management_page()
            // and must therefore remain under Tools, not Media Library.
            admin_url('tools.php')
        );
    }

    protected function getSiteStorageAnalysisRedirectUrl(int $siteId): string {
        if ($siteId === get_current_blog_id() && $this->isSiteStorageAnalysisMediaReferer()) {
            return $this->getCurrentSiteStorageAnalysisUrl();
        }

        return $this->getSiteStorageAnalysisUrl($siteId);
    }

    protected function isCurrentSiteStorageAnalysisMediaPage(): bool {
        $page = isset($_GET['page']) ? sanitize_key((string)wp_unslash($_GET['page'])) : '';
        $mediaSlug = (string)($this->config->getMenuSettings()['site_storage_analysis_media_slug'] ?? 'rrze-multisite-manager-media-storage-analysis');

        return $page === $mediaSlug;
    }

    protected function isCurrentShortcodeBlockToolsPage(): bool {
        $page = isset($_GET['page']) ? sanitize_key((string)wp_unslash($_GET['page'])) : '';
        $toolsSlug = (string)($this->config->getMenuSettings()['shortcode_block_analysis_tools_slug'] ?? 'rrze-multisite-manager-shortcodes-blocks-tools');

        return $page === $toolsSlug;
    }

    protected function isSiteStorageAnalysisMediaReferer(): bool {
        $referer = wp_get_referer();
        $query = '';
        $args = [];
        $mediaSlug = (string)($this->config->getMenuSettings()['site_storage_analysis_media_slug'] ?? 'rrze-multisite-manager-media-storage-analysis');

        if (!is_string($referer) || $referer === '') {
            return false;
        }

        $query = (string)wp_parse_url($referer, PHP_URL_QUERY);
        parse_str($query, $args);

        return ($args['page'] ?? '') === $mediaSlug;
    }

    public function getPluginDetailsUrl(string $pluginFile = ''): string {
        $args = [
            'page' => (string)($this->config->getMenuSettings()['plugin_details_slug'] ?? 'rrze-multisite-manager-plugin-details'),
        ];

        if (trim($pluginFile) !== '') {
            $args['plugin'] = $pluginFile;
        }

        return add_query_arg($args, $this->getAdminPageBaseUrl());
    }

    public function getThemeOverviewUrl(): string {
        return add_query_arg(
            [
                'page' => (string)($this->config->getMenuSettings()['theme_overview_slug'] ?? 'rrze-multisite-manager-theme-overview'),
            ],
            $this->getAdminPageBaseUrl()
        );
    }

    public function getThemeDetailsUrl(string $stylesheet = ''): string {
        $args = [
            'page' => (string)($this->config->getMenuSettings()['theme_details_slug'] ?? 'rrze-multisite-manager-theme-details'),
        ];

        if (trim($stylesheet) !== '') {
            $args['theme'] = $stylesheet;
        }

        return add_query_arg($args, $this->getAdminPageBaseUrl());
    }

    protected function getCurrentSiteSearchBaseUrl(): string {
        $page = isset($_GET['page']) ? sanitize_key((string)$_GET['page']) : '';
        $storageAnalysisSlug = (string)($this->config->getMenuSettings()['site_storage_analysis_slug'] ?? 'rrze-multisite-manager-site-storage-analysis');

        if ($page === $storageAnalysisSlug) {
            return $this->getSiteStorageAnalysisUrl();
        }

        if ($page === (string)($this->config->getMenuSettings()['shortcode_block_analysis_slug'] ?? 'rrze-multisite-manager-shortcodes-blocks')) {
            return $this->getShortcodeBlockAnalysisUrl();
        }

        return $this->getSiteDetailsUrl();
    }

    protected function getWidgetInstances(): array {
        return [
            'summary' => new SummaryWidget($this->plugin, $this->config),
            'website_status' => new WebsiteStatusWidget($this->plugin, $this->config),
            'status' => new StatusWidget($this->plugin, $this->config),
            'operational_status' => new OperationalStatusWidget($this->plugin, $this->config),
            'network_storage_usage' => new NetworkStorageUsageWidget($this->plugin, $this->config),
            'top_storage_sites' => new TopStorageSitesWidget($this->plugin, $this->config),
            'top_pages_sites' => new TopPagesSitesWidget($this->plugin, $this->config),
            'top_posts_sites' => new TopPostsSitesWidget($this->plugin, $this->config),
            'top_content_sites' => new TopContentSitesWidget($this->plugin, $this->config),
            'system_storage_usage' => new SystemStorageUsageWidget($this->plugin, $this->config),
            'website_status_history' => new WebsiteStatusHistoryWidget($this->plugin, $this->config),
            'storage_history' => new StorageHistoryWidget($this->plugin, $this->config),
            'storage_analysis_monitoring' => new StorageAnalysisMonitoringWidget($this->plugin, $this->config, $this->storageAnalysisScheduler),
            'storage_analysis_batch_performance' => new StorageAnalysisBatchPerformanceWidget($this->plugin, $this->config, $this->storageAnalysisScheduler),
            'shortcode_block_monitoring' => new ShortcodeBlockMonitoringWidget($this->plugin, $this->config, $this->shortcodeBlockAnalysisScheduler),
            'new_monitoring_alerts' => new NewMonitoringAlertsWidget($this->plugin, $this->config),
            'problem_sites' => new ProblemSitesWidget($this->plugin, $this->config),
            'theme_usage' => new ThemeUsageWidget($this->plugin, $this->config),
            'editor_usage' => new EditorUsageWidget($this->plugin, $this->config),
            'recent_sites' => new RecentSitesWidget($this->plugin, $this->config),
            'recently_updated_sites' => new RecentlyUpdatedSitesWidget($this->plugin, $this->config),
            'inactive_sites' => new InactiveSitesWidget($this->plugin, $this->config),
            'site_overview' => new SiteOverviewWidget($this->plugin, $this->config),
            'archived_sites' => new ArchivedSitesWidget($this->plugin, $this->config),
            'blocked_sites' => new BlockedSitesWidget($this->plugin, $this->config),
            'deleted_sites' => new DeletedSitesWidget($this->plugin, $this->config),
            'theme_overview' => new ThemeOverviewWidget($this->plugin, $this->config),
            'plugin_key_figures' => new PluginKeyFiguresWidget($this->plugin, $this->config),
            'plugin_usage' => new PluginUsageWidget($this->plugin, $this->config),
            'plugin_usage_distribution' => new PluginUsageDistributionWidget($this->plugin, $this->config),
            'inactive_plugins' => new InactivePluginsWidget($this->plugin, $this->config),
            'inactive_themes' => new InactiveThemesWidget($this->plugin, $this->config),
            'multisite_configuration' => new MultisiteConfigurationWidget($this->plugin, $this->config),
            'database_configuration' => new DatabaseConfigurationWidget($this->plugin, $this->config),
            'php_fpm_pool' => new PhpFpmPoolWidget($this->plugin, $this->config),
            'overdue_cron_events' => new OverdueCronEventsWidget($this->plugin, $this->config),
        ];
    }

    protected function filterWidgetsForView(array $widgets, array $widgetIds): array {
        $selected = [];
        $widgetId = '';

        foreach ($widgetIds as $widgetId) {
            if (isset($widgets[$widgetId])) {
                $selected[$widgetId] = $widgets[$widgetId];
            }
        }

        return $selected;
    }

    protected function sortWidgetsForUser(array $widgets, string $viewSlug): array {
        $storedOrders = get_user_meta(get_current_user_id(), 'rrze_msm_widget_orders', true);
        $order = is_array($storedOrders) && !empty($storedOrders[$viewSlug]) && is_array($storedOrders[$viewSlug])
            ? $storedOrders[$viewSlug]
            : [];
        $sorted = [];
        $widgetId = '';

        foreach ($order as $widgetId) {
            if (isset($widgets[$widgetId])) {
                $sorted[$widgetId] = $widgets[$widgetId];
            }
        }

        foreach ($widgets as $widgetId => $widget) {
            if (!isset($sorted[$widgetId])) {
                $sorted[$widgetId] = $widget;
            }
        }

        return $sorted;
    }

    /**
     * @return array<string, array{available: array<int, string>, default: string}>
     */
    protected function getWidgetWidthOptions(array $widgets): array {
        $options = [];
        $widgetId = '';

        foreach ($widgets as $widgetId => $widget) {
            $options[$widgetId] = [
                'available' => $widget->getAvailableWidths(),
                'default' => $widget->resolveWidth(),
            ];
        }

        return $options;
    }

    protected function getWidgetOptions(array $widgets): array {
        $options = [];
        $widgetId = '';

        foreach ($widgets as $widgetId => $widget) {
            $options[] = [
                'id' => $widgetId,
                'label' => $widget->getTitle(),
            ];
        }

        return $options;
    }

    protected function applySiteStatus(int $siteId, string $statusAction, string $note): void {
        $timestamp = current_time('mysql', true);
        $userId = get_current_user_id();

        if ($statusAction === 'archive') {
            update_blog_status($siteId, 'archived', 1);
            update_blog_status($siteId, 'spam', 0);
            update_blog_status($siteId, 'deleted', 0);
            delete_site_meta($siteId, self::META_DELETED_AT);
            delete_site_meta($siteId, self::META_SPAM_AT);
            update_site_meta($siteId, self::META_ARCHIVED_AT, $timestamp);
        } elseif ($statusAction === 'spam') {
            update_blog_status($siteId, 'spam', 1);
            update_blog_status($siteId, 'archived', 0);
            update_blog_status($siteId, 'deleted', 0);
            delete_site_meta($siteId, self::META_ARCHIVED_AT);
            update_site_meta($siteId, self::META_SPAM_AT, $timestamp);
        }

        update_site_meta($siteId, self::META_STATUS_NOTE, $note);
        update_site_meta($siteId, self::META_STATUS_USER_ID, $userId);
    }

    protected function restoreSiteStatus(int $siteId): void {
        update_blog_status($siteId, 'archived', 0);
        update_blog_status($siteId, 'spam', 0);
        update_blog_status($siteId, 'deleted', 0);
        delete_site_meta($siteId, self::META_DELETED_AT);
        delete_site_meta($siteId, self::META_ARCHIVED_AT);
        delete_site_meta($siteId, self::META_SPAM_AT);
        delete_site_meta($siteId, self::META_STATUS_NOTE);
        delete_site_meta($siteId, self::META_STATUS_USER_ID);
    }

    protected function getSiteName(\WP_Site $site): string {
        $blogName = get_blog_option((int)$site->blog_id, 'blogname', '');

        if (is_string($blogName) && trim($blogName) !== '') {
            return $blogName;
        }

        return untrailingslashit($site->domain . $site->path);
    }

    protected function renderStatusBadgesHtml(array $statusItems): string {
        $html = '';
        $statusItem = [];

        foreach ($statusItems as $statusItem) {
            $html .= '<span class="rrze-msm-badge rrze-msm-badge-' . esc_attr((string)$statusItem['accent']) . '">' . esc_html((string)$statusItem['label']) . '</span> ';
        }

        return trim($html);
    }

    protected function renderPluginActionsHtml(array $pluginDetails, string $networkAuditRedirectUrl = ''): string {
        $html = '<div class="rrze-msm-site-actions">';
        $pluginCheckUrl = $this->getPluginCheckUrl($pluginDetails);
        $canUseNetworkAdminFeatures = $this->currentUserCanUseNetworkAdminFeatures();
        $networkAudit = new NetworkAuditPluginIntegration();
        $networkAuditState = $networkAudit->getPluginState((string)($pluginDetails['file'] ?? ''), $networkAuditRedirectUrl);

        if (!empty($pluginDetails['deactivate_url']) && ($canUseNetworkAdminFeatures || !$this->isNetworkAdminUrl((string)$pluginDetails['deactivate_url']))) {
            if (!empty($pluginDetails['network_active'])) {
                $html .= '<button type="button" class="button button-small rrze-msm-site-action rrze-msm-site-action-warning rrze-msm-site-action-text rrze-msm-open-plugin-deactivate-modal" data-plugin-name="' . esc_attr((string)($pluginDetails['name'] ?? '')) . '" data-deactivate-url="' . esc_url((string)$pluginDetails['deactivate_url']) . '" title="' . esc_attr__('Deactivate network-wide', 'rrze-multisite-manager') . '" aria-label="' . esc_attr__('Deactivate network-wide', 'rrze-multisite-manager') . '"><span class="rrze-msm-site-action-label">' . esc_html__('Deactivate network-wide', 'rrze-multisite-manager') . '</span></button>';
            } else {
                $html .= '<a class="button button-small rrze-msm-site-action rrze-msm-site-action-danger rrze-msm-site-action-text" href="' . esc_url((string)$pluginDetails['deactivate_url']) . '" title="' . esc_attr__('Deactivate', 'rrze-multisite-manager') . '" aria-label="' . esc_attr__('Deactivate', 'rrze-multisite-manager') . '"><span class="rrze-msm-site-action-label">' . esc_html__('Deactivate', 'rrze-multisite-manager') . '</span></a>';
            }
        }

        if (!empty($pluginDetails['settings_url']) && ($canUseNetworkAdminFeatures || !$this->isNetworkAdminUrl((string)$pluginDetails['settings_url']))) {
            $html .= '<a class="button button-small rrze-msm-site-action rrze-msm-site-action-text" href="' . esc_url((string)$pluginDetails['settings_url']) . '" title="' . esc_attr__('Settings', 'rrze-multisite-manager') . '" aria-label="' . esc_attr__('Settings', 'rrze-multisite-manager') . '"><span class="rrze-msm-site-action-label">' . esc_html__('Settings', 'rrze-multisite-manager') . '</span></a>';
        }

        if ($networkAuditState['action_url'] !== '') {
            $networkAuditAccent = $networkAuditState['enabled'] ? 'rrze-msm-site-action-warning' : '';
            $html .= '<a class="button button-small rrze-msm-site-action rrze-msm-site-action-text ' . esc_attr($networkAuditAccent) . '" href="' . esc_url($networkAuditState['action_url']) . '" title="' . esc_attr($networkAuditState['action_label']) . '" aria-label="' . esc_attr($networkAuditState['action_label']) . '"><span class="rrze-msm-site-action-label">' . esc_html($networkAuditState['action_label']) . '</span></a>';
        }

        if ($pluginCheckUrl !== '') {
            $html .= '<a class="button button-small rrze-msm-site-action rrze-msm-site-action-text" href="' . esc_url($pluginCheckUrl) . '" title="' . esc_attr__('Check plugin', 'rrze-multisite-manager') . '" aria-label="' . esc_attr__('Check plugin', 'rrze-multisite-manager') . '"><span class="rrze-msm-site-action-label">' . esc_html__('Check plugin', 'rrze-multisite-manager') . '</span></a>';
        }

        if ($canUseNetworkAdminFeatures && !empty($pluginDetails['update_available']) && !empty($pluginDetails['file'])) {
            $html .= '<a class="button button-small rrze-msm-site-action rrze-msm-site-action-text" href="' . esc_url($this->getNetworkPluginUpdateUrl((string)$pluginDetails['file'])) . '" title="' . esc_attr__('Update', 'rrze-multisite-manager') . '" aria-label="' . esc_attr__('Update', 'rrze-multisite-manager') . '"><span class="rrze-msm-site-action-label">' . esc_html__('Update', 'rrze-multisite-manager') . '</span></a>';
        }

        if ($canUseNetworkAdminFeatures && !empty($pluginDetails['delete_url'])) {
            $html .= '<a class="button button-small rrze-msm-site-action rrze-msm-site-action-danger rrze-msm-site-action-text" href="' . esc_url((string)$pluginDetails['delete_url']) . '" title="' . esc_attr__('Delete', 'rrze-multisite-manager') . '" aria-label="' . esc_attr__('Delete', 'rrze-multisite-manager') . '"><span class="rrze-msm-site-action-label">' . esc_html__('Delete', 'rrze-multisite-manager') . '</span></a>';
        }

        $html .= '</div>';

        return $html;
    }

    protected function renderPluginStatusUpdateHtml(array $pluginDetails): string {
        $html = '';
        $canUseNetworkAdminFeatures = $this->currentUserCanUseNetworkAdminFeatures();
        $pluginFile = (string)($pluginDetails['file'] ?? '');
        $hasUpdateAction = $canUseNetworkAdminFeatures && $pluginFile !== '';

        if (empty($pluginDetails['update_available']) || empty($pluginDetails['update_version'])) {
            return '';
        }

        $html .= '<p class="rrze-msm-plugin-status-update">';
        $html .= '<strong>' . esc_html(sprintf(__('New version %s available.', 'rrze-multisite-manager'), (string)$pluginDetails['update_version'])) . '</strong>';

        if (!empty($pluginDetails['update_details_url']) || $hasUpdateAction) {
            $html .= ' ';
        }

        if (!empty($pluginDetails['update_details_url'])) {
            $html .= '<a href="' . esc_url((string)$pluginDetails['update_details_url']) . '" target="_blank" rel="noopener noreferrer">' . esc_html__('Details', 'rrze-multisite-manager') . '</a>';
        }

        if (!empty($pluginDetails['update_details_url']) && $hasUpdateAction) {
            $html .= ' | ';
        }

        if ($hasUpdateAction) {
            $html .= '<a href="' . esc_url($this->getNetworkPluginUpdateUrl($pluginFile)) . '">' . esc_html__('Update', 'rrze-multisite-manager') . '</a>';
        }

        $html .= '</p>';

        return $html;
    }

    protected function renderThemeActionsHtml(array $themeDetails): string {
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            return '';
        }

        $stylesheet = (string)($themeDetails['stylesheet'] ?? '');
        $html = '<div class="rrze-msm-site-actions">';
        $networkThemesUrl = network_admin_url('themes.php');
        $siteCount = (int)($themeDetails['site_count'] ?? 0);
        $isDefaultTheme = !empty($themeDetails['is_default_theme']);

        $html .= '<a class="button button-small rrze-msm-site-action rrze-msm-site-action-text" href="' . esc_url($networkThemesUrl) . '" title="' . esc_attr__('Open network theme management', 'rrze-multisite-manager') . '" aria-label="' . esc_attr__('Open network theme management', 'rrze-multisite-manager') . '"><span class="rrze-msm-site-action-label">' . esc_html__('Open network theme management', 'rrze-multisite-manager') . '</span></a>';

        if ($stylesheet === '') {
            $html .= '</div>';
            return $html;
        }

        if (!empty($themeDetails['network_enabled']) && !$isDefaultTheme) {
            $html .= '<a class="button button-small rrze-msm-site-action rrze-msm-site-action-warning rrze-msm-site-action-text" href="' . esc_url($this->getThemeNetworkDisableUrl($stylesheet)) . '" title="' . esc_attr__('Disable network-wide', 'rrze-multisite-manager') . '" aria-label="' . esc_attr__('Disable network-wide', 'rrze-multisite-manager') . '"><span class="rrze-msm-site-action-label">' . esc_html__('Disable network-wide', 'rrze-multisite-manager') . '</span></a>';
        } elseif (empty($themeDetails['network_enabled'])) {
            $html .= '<a class="button button-small rrze-msm-site-action rrze-msm-site-action-positive rrze-msm-site-action-text" href="' . esc_url($this->getThemeNetworkEnableUrl($stylesheet)) . '" title="' . esc_attr__('Enable network-wide', 'rrze-multisite-manager') . '" aria-label="' . esc_attr__('Enable network-wide', 'rrze-multisite-manager') . '"><span class="rrze-msm-site-action-label">' . esc_html__('Enable network-wide', 'rrze-multisite-manager') . '</span></a>';
        }

        if (!$isDefaultTheme && empty($themeDetails['network_enabled']) && $siteCount === 0) {
            $html .= '<a class="button button-small rrze-msm-site-action rrze-msm-site-action-danger rrze-msm-site-action-text" href="' . esc_url($this->getThemeDeleteUrl($stylesheet)) . '" title="' . esc_attr__('Delete theme', 'rrze-multisite-manager') . '" aria-label="' . esc_attr__('Delete theme', 'rrze-multisite-manager') . '"><span class="rrze-msm-site-action-label">' . esc_html__('Delete theme', 'rrze-multisite-manager') . '</span></a>';
        }

        $html .= '</div>';

        return $html;
    }

    protected function getThemeNetworkEnableUrl(string $stylesheet): string {
        return wp_nonce_url(
            add_query_arg(
                [
                    'action' => 'enable',
                    'theme' => $stylesheet,
                ],
                network_admin_url('themes.php')
            ),
            'enable-theme_' . $stylesheet
        );
    }

    protected function getThemeNetworkDisableUrl(string $stylesheet): string {
        return wp_nonce_url(
            add_query_arg(
                [
                    'action' => 'disable',
                    'theme' => $stylesheet,
                ],
                network_admin_url('themes.php')
            ),
            'disable-theme_' . $stylesheet
        );
    }

    protected function getThemeDeleteUrl(string $stylesheet): string {
        return wp_nonce_url(
            add_query_arg(
                [
                    'action' => 'delete-selected',
                    'checked[]' => $stylesheet,
                    'theme_status' => 'all',
                ],
                network_admin_url('themes.php')
            ),
            'bulk-themes'
        );
    }

    protected function getPluginCheckUrl(array $pluginDetails): string {
        $pluginFile = (string)($pluginDetails['file'] ?? '');
        $activeSites = is_array($pluginDetails['active_sites'] ?? null) ? $pluginDetails['active_sites'] : [];
        $firstSite = [];
        $siteId = 0;

        if ($pluginFile === '' || !$this->isPluginCheckAvailable() || empty($activeSites)) {
            return '';
        }

        $firstSite = (array)reset($activeSites);
        $siteId = (int)($firstSite['id'] ?? 0);

        if ($siteId <= 0) {
            return '';
        }

        return (string)add_query_arg(
            [
                'page' => 'plugin-check',
                'plugin' => $pluginFile,
            ],
            get_admin_url($siteId, 'tools.php')
        );
    }

    protected function getNetworkPluginUpdateUrl(string $pluginFile): string {
        return wp_nonce_url(
            add_query_arg(
                [
                    'action' => 'upgrade-plugin',
                    'plugin' => $pluginFile,
                ],
                network_admin_url('update.php')
            ),
            'upgrade-plugin_' . $pluginFile
        );
    }

    protected function isPluginCheckAvailable(): bool {
        return defined('WP_PLUGIN_DIR') && is_file(WP_PLUGIN_DIR . '/plugin-check/plugin.php');
    }

    protected function getStatusUserLabel(array $siteDetails): string {
        $statusUser = (array)($siteDetails['status_user'] ?? []);
        $displayName = trim((string)($statusUser['display_name'] ?? ''));
        $email = trim((string)($statusUser['email'] ?? ''));
        $userId = (int)($statusUser['id'] ?? 0);

        if ($displayName !== '' && $email !== '') {
            return $displayName . ' (' . $email . ')';
        }

        if ($displayName !== '') {
            return $displayName;
        }

        if ($email !== '') {
            return $email;
        }

        if ($userId > 0) {
            /* translators: %d: user ID. */
            return sprintf(__('User-ID %d', 'rrze-multisite-manager'), $userId);
        }

        return __('Unknown', 'rrze-multisite-manager');
    }

    protected function formatStatusDate(string $dateValue): string {
        if ($dateValue === '' || $dateValue === '0000-00-00 00:00:00') {
            return __('Not set', 'rrze-multisite-manager');
        }

        return get_date_from_gmt($dateValue, 'd.m.Y H:i');
    }

    protected function renderMetricsStatusNoticeHtml(array $status): string {
        $finishedAt = (int)($status['last_finished_at_timestamp'] ?? 0);
        $label = $finishedAt > 0 ? wp_date('d.m.Y H:i', $finishedAt) : '-';

        return '<p class="rrze-msm-metrics-status">' . esc_html__('Stand:', 'rrze-multisite-manager') . ' ' . esc_html($label) . '</p>';
    }

    protected function renderMissingMetricsNoticeHtml(): string {
        return '<div class="notice notice-warning"><p>'
            . esc_html__('Dashboard metrics are not available yet. Start the “Dashboard metrics” job under Monitoring first.', 'rrze-multisite-manager')
            . '</p></div>';
    }

    protected function getOperationalStatusOptions(): array {
        return [
            '' => __('Not set / automatic', 'rrze-multisite-manager'),
            'provisioning' => __('Provisioning in progress', 'rrze-multisite-manager'),
            'healthy' => __('Technically reachable', 'rrze-multisite-manager'),
            'dns_missing' => __('DNS missing', 'rrze-multisite-manager'),
            'unreachable' => __('Technically unreachable', 'rrze-multisite-manager'),
            'retired' => __('Out of service', 'rrze-multisite-manager'),
        ];
    }

    protected function renderSimpleMarkdown(string $markdown): string {
        $lines = explode("\n", str_replace("\r", '', $markdown));
        $html = '';
        $paragraph = [];
        $listItems = [];
        $inCodeBlock = false;
        $codeLines = [];
        $line = '';
        $trimmed = '';
        $ordered = false;
        $headingLevel = 0;
        $headingText = '';

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if (str_starts_with($trimmed, '```')) {
                if ($inCodeBlock) {
                    $html .= '<pre class="rrze-msm-readme-code"><code>' . esc_html(implode("\n", $codeLines)) . '</code></pre>';
                    $codeLines = [];
                    $inCodeBlock = false;
                } else {
                    $html .= $this->flushMarkdownParagraph($paragraph);
                    $html .= $this->flushMarkdownList($listItems, $ordered);
                    $inCodeBlock = true;
                }

                continue;
            }

            if ($inCodeBlock) {
                $codeLines[] = $line;
                continue;
            }

            if ($trimmed === '') {
                $html .= $this->flushMarkdownParagraph($paragraph);
                $html .= $this->flushMarkdownList($listItems, $ordered);
                continue;
            }

            $headingLevel = $this->getMarkdownHeadingLevel($trimmed);

            if ($headingLevel > 0) {
                $html .= $this->flushMarkdownParagraph($paragraph);
                $html .= $this->flushMarkdownList($listItems, $ordered);
                $headingText = trim(substr($trimmed, $headingLevel));
                $html .= '<h' . $headingLevel . '>' . $this->formatInlineMarkdown($headingText) . '</h' . $headingLevel . '>';
                continue;
            }

            if ($this->isMarkdownListItem($trimmed, $ordered)) {
                $html .= $this->flushMarkdownParagraph($paragraph);
                $listItems[] = $this->stripMarkdownListMarker($trimmed);
                continue;
            }

            $html .= $this->flushMarkdownList($listItems, $ordered);
            $paragraph[] = $trimmed;
        }

        if ($inCodeBlock) {
            $html .= '<pre class="rrze-msm-readme-code"><code>' . esc_html(implode("\n", $codeLines)) . '</code></pre>';
        }

        $html .= $this->flushMarkdownParagraph($paragraph);
        $html .= $this->flushMarkdownList($listItems, $ordered);

        return $html;
    }

    protected function flushMarkdownParagraph(array &$paragraph): string {
        $content = trim(implode(' ', $paragraph));

        $paragraph = [];

        if ($content === '') {
            return '';
        }

        return '<p>' . $this->formatInlineMarkdown($content) . '</p>';
    }

    protected function flushMarkdownList(array &$listItems, bool &$ordered): string {
        $html = '';
        $item = '';

        if (empty($listItems)) {
            $ordered = false;
            return '';
        }

        $html .= $ordered ? '<ol>' : '<ul>';

        foreach ($listItems as $item) {
            $html .= '<li>' . $this->formatInlineMarkdown($item) . '</li>';
        }

        $html .= $ordered ? '</ol>' : '</ul>';
        $listItems = [];
        $ordered = false;

        return $html;
    }

    protected function getMarkdownHeadingLevel(string $line): int {
        $level = 0;

        if (!preg_match('/^(#{1,6})\s+.+$/', $line, $matches)) {
            return 0;
        }

        $level = strlen((string)($matches[1] ?? ''));

        return max(1, min(6, $level));
    }

    protected function isMarkdownListItem(string $line, bool &$ordered): bool {
        if (preg_match('/^[-*+]\s+.+$/', $line)) {
            $ordered = false;
            return true;
        }

        if (preg_match('/^\d+\.\s+.+$/', $line)) {
            $ordered = true;
            return true;
        }

        return false;
    }

    protected function stripMarkdownListMarker(string $line): string {
        if (preg_match('/^[-*+]\s+(.+)$/', $line, $matches)) {
            return trim((string)($matches[1] ?? ''));
        }

        if (preg_match('/^\d+\.\s+(.+)$/', $line, $matches)) {
            return trim((string)($matches[1] ?? ''));
        }

        return $line;
    }

    protected function formatInlineMarkdown(string $text): string {
        $text = esc_html($text);
        $text = preg_replace('/`([^`]+)`/', '<code>$1</code>', $text);
        $text = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $text);
        $text = preg_replace('/\*([^*]+)\*/', '<em>$1</em>', $text);
        $text = preg_replace('/\[([^\]]+)\]\((https?:\/\/[^\)]+)\)/', '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>', $text);

        return (string)$text;
    }
}
