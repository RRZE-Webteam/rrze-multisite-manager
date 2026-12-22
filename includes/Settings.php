<?php

namespace RRZE\MultisiteManager;

use RRZE\MultisiteManager\Support\ScheduleFrequency;
use RRZE\MultisiteManager\Support\WorkerBudget;
use RRZE\MultisiteManager\Presentation\StatusFormatter;
defined('ABSPATH') || exit;

use RRZE\MultisiteManager\Metrics\StorageAnalysisService;
use RRZE\MultisiteManager\Widgets\ArchivedSitesWidget;
use RRZE\MultisiteManager\Widgets\BlockedSitesWidget;
use RRZE\MultisiteManager\Widgets\DeletedSitesWidget;
use RRZE\MultisiteManager\Widgets\EditorUsageWidget;
use RRZE\MultisiteManager\Widgets\InactivePluginsWidget;
use RRZE\MultisiteManager\Widgets\InactiveSitesWidget;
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
use RRZE\MultisiteManager\Widgets\RunningProcessesWidget;
use RRZE\MultisiteManager\Widgets\WaitingProcessesWidget;
use RRZE\MultisiteManager\ProcessActivity\ProcessActivityService;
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
use RRZE\MultisiteManager\Widgets\ShortcodeBlockMonitoringWidget;
use RRZE\MultisiteManager\Widgets\StatusWidget;
use RRZE\MultisiteManager\Widgets\StorageAnalysisMonitoringWidget;
use RRZE\MultisiteManager\Widgets\StorageAnalysisBatchPerformanceWidget;
use RRZE\MultisiteManager\Widgets\SummaryWidget;
use RRZE\MultisiteManager\Widgets\ThemeOverviewWidget;
use RRZE\MultisiteManager\Widgets\ThemeUsageWidget;
use RRZE\MultisiteManager\Widgets\WebsiteStatusWidget;
use RRZE\MultisiteManager\Widgets\Widgets;

class Settings {
    protected const DATABASE_USAGE_CACHE_KEY = 'rrze_msm_database_usage_aggregation_v1';
    protected Plugin $plugin;
    protected string $optionName = '';
    public array $options = [];
    public string $optionsPage = '';
    protected array $settingsMenu = [];
    protected array $settingsSections = [];
    protected array $settingsFields = [];
    protected string $settingsPrefix = '';
    protected Config $config;
    protected ScheduleFrequency $scheduleFrequency;
    protected StatusFormatter $statusFormatter;

    public function __construct(Plugin $plugin) {
        $this->plugin = $plugin;
        $this->config = new Config();
        $this->scheduleFrequency = new ScheduleFrequency($this->config);
        $this->statusFormatter = new StatusFormatter();
        $this->settingsPrefix = $this->plugin->getSlug() . '-';
    }

    public function onLoaded(): void {
        $this->setMenu();
        $this->setSections();
        $this->setFields();

        $this->optionName = $this->config->getOptionName();
        $this->options = $this->getOptions();

        if (is_admin()) {
            add_action('admin_post_' . $this->optionName, [$this, 'saveNetworkOptions']);
            add_action('admin_post_' . Extension\SettingsTabHandler::SAVE_ACTION, [new Extension\SettingsTabHandler($this->getSettingsSlug()), 'save']);
            add_action('admin_post_rrze_multisite_manager_refresh_metrics', [$this, 'refreshMetrics']);
            add_action('admin_post_rrze_multisite_manager_refresh_plugin_theme_usage', [$this, 'refreshPluginThemeUsage']);
            add_action('admin_post_rrze_multisite_manager_cancel_plugin_theme_usage', [$this, 'cancelPluginThemeUsage']);
            add_action('admin_post_rrze_multisite_manager_run_monitoring', [$this, 'runMonitoringNow']);
            add_action('admin_post_rrze_multisite_manager_run_dashboard_metric_statistics', [$this, 'runDashboardMetricStatisticsNow']);
            add_action('admin_post_rrze_multisite_manager_send_website_status_report', [$this, 'sendWebsiteStatusReport']);
            add_action('admin_post_rrze_multisite_manager_reset_metrics', [$this, 'resetMetrics']);
            add_action('admin_post_rrze_multisite_manager_reset_monitoring', [$this, 'resetMonitoring']);
            add_action('admin_post_rrze_multisite_manager_start_full_data_cleanup', [$this, 'startFullDataCleanup']);
            add_action('admin_post_rrze_multisite_manager_delete_dashboard_metric_statistics', [$this, 'deleteDashboardMetricStatistics']);
            add_action('admin_post_rrze_multisite_manager_remove_dashboard_metrics_tasks', [$this, 'removeDashboardMetricsTasks']);
            add_action('admin_post_rrze_multisite_manager_remove_monitoring_tasks', [$this, 'removeMonitoringTasks']);
            add_action('admin_post_rrze_multisite_manager_remove_storage_analysis_tasks', [$this, 'removeStorageAnalysisTasks']);
            add_action('admin_post_rrze_multisite_manager_remove_shortcode_block_analysis_tasks', [$this, 'removeShortcodeBlockAnalysisTasks']);
            add_action('admin_post_rrze_multisite_manager_start_site_storage_analysis', [$this, 'startSiteStorageAnalysis']);
            add_action('admin_post_rrze_multisite_manager_initialize_site_storage_analysis_schedules', [$this, 'initializeSiteStorageAnalysisSchedules']);
            add_action('admin_post_rrze_multisite_manager_migrate_storage_analysis_schedules', [$this, 'migrateStorageAnalysisSchedules']);
            add_action('admin_post_rrze_multisite_manager_initialize_shortcode_block_analysis_schedules', [$this, 'initializeShortcodeBlockAnalysisSchedules']);
            add_action('admin_post_rrze_multisite_manager_schedule_selected_storage_analysis_sites', [$this, 'scheduleSelectedStorageAnalysisSites']);
            add_action('admin_post_rrze_multisite_manager_schedule_selected_shortcode_block_analysis_sites', [$this, 'scheduleSelectedShortcodeBlockAnalysisSites']);
            add_action('admin_post_rrze_multisite_manager_remove_selected_storage_analysis_sites', [$this, 'removeSelectedStorageAnalysisSites']);
            add_action('admin_post_rrze_multisite_manager_remove_selected_shortcode_block_analysis_sites', [$this, 'removeSelectedShortcodeBlockAnalysisSites']);
            add_action('admin_post_rrze_multisite_manager_start_shared_analysis_batch', [$this, 'startSharedAnalysisBatch']);
            add_action('admin_post_rrze_multisite_manager_abort_batch_site_storage_analysis', [$this, 'abortBatchSiteStorageAnalysis']);
            add_action('admin_post_rrze_multisite_manager_abort_individual_site_storage_analysis', [$this, 'abortIndividualSiteStorageAnalysis']);
            add_action('admin_post_rrze_multisite_manager_stop_storage_analysis_batch', [$this, 'stopStorageAnalysisBatch']);
            add_action('admin_post_rrze_multisite_manager_stop_shortcode_block_analysis_batch', [$this, 'stopShortcodeBlockAnalysisBatch']);
            add_action('admin_post_rrze_multisite_manager_stop_network_monitoring_process', [$this, 'stopNetworkMonitoringProcess']);
            add_action('wp_ajax_rrze_msm_start_analysis_schedule_initialization', [$this, 'ajaxStartAnalysisScheduleInitialization']);
            add_action('wp_ajax_rrze_msm_run_analysis_schedule_initialization_batch', [$this, 'ajaxRunAnalysisScheduleInitializationBatch']);
            add_action('wp_ajax_rrze_msm_start_analysis_task_removal', [$this, 'ajaxStartAnalysisTaskRemoval']);
            add_action('wp_ajax_rrze_msm_run_analysis_task_removal_batch', [$this, 'ajaxRunAnalysisTaskRemovalBatch']);
            add_action('network_admin_edit_' . $this->optionName, [$this, 'saveNetworkOptions']);
            add_action('network_admin_edit_rrze_multisite_manager_refresh_metrics', [$this, 'refreshMetrics']);
            add_action('network_admin_edit_rrze_multisite_manager_refresh_plugin_theme_usage', [$this, 'refreshPluginThemeUsage']);
            add_action('network_admin_edit_rrze_multisite_manager_cancel_plugin_theme_usage', [$this, 'cancelPluginThemeUsage']);
            add_action('network_admin_edit_rrze_multisite_manager_run_monitoring', [$this, 'runMonitoringNow']);
            add_action('network_admin_edit_rrze_multisite_manager_run_dashboard_metric_statistics', [$this, 'runDashboardMetricStatisticsNow']);
            add_action('network_admin_edit_rrze_multisite_manager_send_website_status_report', [$this, 'sendWebsiteStatusReport']);
            add_action('network_admin_edit_rrze_multisite_manager_reset_metrics', [$this, 'resetMetrics']);
            add_action('network_admin_edit_rrze_multisite_manager_reset_monitoring', [$this, 'resetMonitoring']);
            add_action('network_admin_edit_rrze_multisite_manager_start_full_data_cleanup', [$this, 'startFullDataCleanup']);
            add_action('network_admin_edit_rrze_multisite_manager_delete_dashboard_metric_statistics', [$this, 'deleteDashboardMetricStatistics']);
            add_action('network_admin_edit_rrze_multisite_manager_remove_dashboard_metrics_tasks', [$this, 'removeDashboardMetricsTasks']);
            add_action('network_admin_edit_rrze_multisite_manager_remove_monitoring_tasks', [$this, 'removeMonitoringTasks']);
            add_action('network_admin_edit_rrze_multisite_manager_remove_storage_analysis_tasks', [$this, 'removeStorageAnalysisTasks']);
            add_action('network_admin_edit_rrze_multisite_manager_remove_shortcode_block_analysis_tasks', [$this, 'removeShortcodeBlockAnalysisTasks']);
            add_action('network_admin_edit_rrze_multisite_manager_start_site_storage_analysis', [$this, 'startSiteStorageAnalysis']);
            add_action('network_admin_edit_rrze_multisite_manager_initialize_site_storage_analysis_schedules', [$this, 'initializeSiteStorageAnalysisSchedules']);
            add_action('network_admin_edit_rrze_multisite_manager_migrate_storage_analysis_schedules', [$this, 'migrateStorageAnalysisSchedules']);
            add_action('network_admin_edit_rrze_multisite_manager_initialize_shortcode_block_analysis_schedules', [$this, 'initializeShortcodeBlockAnalysisSchedules']);
            add_action('network_admin_edit_rrze_multisite_manager_schedule_selected_storage_analysis_sites', [$this, 'scheduleSelectedStorageAnalysisSites']);
            add_action('network_admin_edit_rrze_multisite_manager_schedule_selected_shortcode_block_analysis_sites', [$this, 'scheduleSelectedShortcodeBlockAnalysisSites']);
            add_action('network_admin_edit_rrze_multisite_manager_remove_selected_storage_analysis_sites', [$this, 'removeSelectedStorageAnalysisSites']);
            add_action('network_admin_edit_rrze_multisite_manager_remove_selected_shortcode_block_analysis_sites', [$this, 'removeSelectedShortcodeBlockAnalysisSites']);
            add_action('network_admin_edit_rrze_multisite_manager_start_shared_analysis_batch', [$this, 'startSharedAnalysisBatch']);
            add_action('network_admin_edit_rrze_multisite_manager_abort_batch_site_storage_analysis', [$this, 'abortBatchSiteStorageAnalysis']);
            add_action('network_admin_edit_rrze_multisite_manager_abort_individual_site_storage_analysis', [$this, 'abortIndividualSiteStorageAnalysis']);
            add_action('network_admin_edit_rrze_multisite_manager_stop_storage_analysis_batch', [$this, 'stopStorageAnalysisBatch']);
            add_action('network_admin_edit_rrze_multisite_manager_stop_shortcode_block_analysis_batch', [$this, 'stopShortcodeBlockAnalysisBatch']);
            add_action('network_admin_edit_rrze_multisite_manager_stop_network_monitoring_process', [$this, 'stopNetworkMonitoringProcess']);
        }
    }

    protected function setMenu(): void {
        $this->settingsMenu = $this->config->getMenuSettings();
    }

    protected function setSections(): void {
        $this->settingsSections = $this->config->getSections();
    }

    protected function setFields(): void {
        $this->settingsFields = $this->config->getFields();
    }

    protected function defaultOptions(): array {
        $options = [];
        $sectionName = '';
        $fields = [];
        $option = [];
        $name = '';
        $default = '';

        foreach ($this->settingsFields as $sectionName => $fields) {
            foreach ($fields as $option) {
                $name = (string)$option['name'];
                $default = $option['default'] ?? '';
                $options[$sectionName . '_' . $name] = $default;
            }
        }

        return $options;
    }

    public function getOptions(): array {
        $defaults = $this->defaultOptions();
        $storedOptions = get_site_option($this->optionName, []);
        $options = $storedOptions;

        if (!is_array($options)) {
            $options = [];
        }

        $options = wp_parse_args($options, $defaults);
        $options = array_intersect_key($options, $defaults);

        if (empty($options['reporting_website_status_report_recipient'])) {
            $options['reporting_website_status_report_recipient'] = sanitize_email((string)get_site_option('admin_email', ''));
        }

        if (($options['reporting_website_status_report_subject'] ?? '') === 'MSM Report: Website-Status $serverdomain') {
            $options['reporting_website_status_report_subject'] = (string)($defaults['reporting_website_status_report_subject'] ?? '');
        }

        if (is_array($storedOptions) && !array_key_exists('monitoring_metrics_frequency', $storedOptions)) {
            $interval = isset($storedOptions['monitoring_metrics_interval_hours'])
                ? (int)$storedOptions['monitoring_metrics_interval_hours']
                : (int)ceil((int)($storedOptions['monitoring_metrics_interval_minutes'] ?? 120) / 60);
            $options['monitoring_metrics_frequency'] = $this->getCycleFrequencyFromHours($interval);
        }

        if (is_array($storedOptions) && !array_key_exists('monitoring_monitoring_frequency', $storedOptions)) {
            $options['monitoring_monitoring_frequency'] = $this->getCycleFrequencyFromHours((int)($storedOptions['monitoring_monitoring_interval_hours'] ?? 6));
        }

        if (is_array($storedOptions) && !array_key_exists('monitoring_storage_analysis_small_batch_frequency', $storedOptions)) {
            $frequency = (string)($storedOptions['monitoring_storage_analysis_frequency'] ?? 'twiceweekly');
            $options['monitoring_storage_analysis_small_batch_frequency'] = $frequency;
            $options['monitoring_storage_analysis_medium_batch_frequency'] = $frequency;
            $options['monitoring_storage_analysis_large_batch_frequency'] = $frequency;
            $options['monitoring_storage_analysis_individual_frequency'] = $frequency;
        }

        if (is_array($storedOptions) && !array_key_exists('monitoring_storage_analysis_individual_timeout_minutes', $storedOptions)) {
            $timeout = (int)($storedOptions['monitoring_storage_analysis_timeout_minutes'] ?? 360);
            $options['monitoring_storage_analysis_small_batch_timeout_minutes'] = $timeout;
            $options['monitoring_storage_analysis_medium_batch_timeout_minutes'] = $timeout;
            $options['monitoring_storage_analysis_large_batch_timeout_minutes'] = $timeout;
            $options['monitoring_storage_analysis_individual_timeout_minutes'] = $timeout;
        }

        if (is_array($storedOptions) && !array_key_exists('monitoring_shortcode_block_analysis_small_batch_frequency', $storedOptions)) {
            $frequency = (string)($storedOptions['monitoring_shortcode_block_analysis_frequency'] ?? 'twiceweekly');
            $options['monitoring_shortcode_block_analysis_small_batch_frequency'] = $frequency;
            $options['monitoring_shortcode_block_analysis_medium_batch_frequency'] = $frequency;
            $options['monitoring_shortcode_block_analysis_large_batch_frequency'] = $frequency;
            $options['monitoring_shortcode_block_analysis_individual_frequency'] = $frequency;
        }

        // Raise only the former shipped defaults. Deliberately changed values
        // remain untouched, while existing installations benefit from fewer
        // Cron continuations immediately after the update.
        foreach ([
            'monitoring_storage_analysis_shared_attachment_index_batch_size' => [25, 75],
            'monitoring_storage_analysis_medium_attachment_index_batch_size' => [35, 150],
            'monitoring_storage_analysis_large_attachment_index_batch_size' => [60, 300],
            'monitoring_storage_analysis_individual_attachment_index_batch_size' => [50, 500],
            'monitoring_storage_analysis_shared_index_write_batch_size' => [16, 64],
            'monitoring_storage_analysis_medium_index_write_batch_size' => [20, 96],
            'monitoring_storage_analysis_large_index_write_batch_size' => [24, 128],
            'monitoring_storage_analysis_individual_index_write_batch_size' => [24, 128],
        ] as $option => [$legacyDefault, $newDefault]) {
            if ((int)($options[$option] ?? 0) === $legacyDefault) {
                $options[$option] = $newDefault;
            }
        }

        return $this->normalizeOptions($options);
    }

    public function getOption(string $section, string $name, mixed $fallback = ''): mixed {
        $option = $section . '_' . $name;

        if (array_key_exists($option, $this->options)) {
            return $this->options[$option];
        }

        return $fallback;
    }

    public function sanitizeOptions(mixed $options): array {
        if (!is_array($options)) {
            return $this->options;
        }

        // Each settings tab submits only its own fields. Start with the stored,
        // already normalized values so saving one tab cannot reset the others.
        $defaults = $this->defaultOptions();
        $stored = array_intersect_key($this->options, $defaults);
        $submitted = array_intersect_key($options, $defaults);
        $merged = array_merge($defaults, $stored, $submitted);
        return $this->normalizeOptions($merged);
    }

    public function saveNetworkOptions(): void {
        $settingsTab = isset($_POST['settings_tab']) ? sanitize_key((string)wp_unslash($_POST['settings_tab'])) : 'general';

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer($this->optionName . '_save');

        $this->options = $this->getOptions();

        $rawOptions = $_POST[$this->optionName] ?? [];
        $options = $this->sanitizeOptions($rawOptions);
        $previousOptions = $this->options;

        $monitoringFrequencyChanged = (string)($previousOptions['monitoring_monitoring_frequency'] ?? '') !== (string)($options['monitoring_monitoring_frequency'] ?? '');
        $metricsFrequencyChanged = (string)($previousOptions['monitoring_metrics_frequency'] ?? '') !== (string)($options['monitoring_metrics_frequency'] ?? '');
        $dashboardMetricsHistoryFrequencyChanged = (string)($previousOptions['monitoring_dashboard_metrics_history_frequency'] ?? '') !== (string)($options['monitoring_dashboard_metrics_history_frequency'] ?? '');
        $pluginThemeUsageFrequencyChanged = (string)($previousOptions['monitoring_plugin_theme_usage_frequency'] ?? '') !== (string)($options['monitoring_plugin_theme_usage_frequency'] ?? '');
        $storageAnalysisFrequencyChanged = (string)($previousOptions['monitoring_storage_analysis_small_batch_frequency'] ?? '') !== (string)($options['monitoring_storage_analysis_small_batch_frequency'] ?? '')
            || (string)($previousOptions['monitoring_storage_analysis_medium_batch_frequency'] ?? '') !== (string)($options['monitoring_storage_analysis_medium_batch_frequency'] ?? '')
            || (string)($previousOptions['monitoring_storage_analysis_large_batch_frequency'] ?? '') !== (string)($options['monitoring_storage_analysis_large_batch_frequency'] ?? '')
            || (string)($previousOptions['monitoring_storage_analysis_individual_frequency'] ?? '') !== (string)($options['monitoring_storage_analysis_individual_frequency'] ?? '');
        $shortcodeAnalysisFrequencyChanged = (string)($previousOptions['monitoring_shortcode_block_analysis_small_batch_frequency'] ?? '') !== (string)($options['monitoring_shortcode_block_analysis_small_batch_frequency'] ?? '')
            || (string)($previousOptions['monitoring_shortcode_block_analysis_medium_batch_frequency'] ?? '') !== (string)($options['monitoring_shortcode_block_analysis_medium_batch_frequency'] ?? '')
            || (string)($previousOptions['monitoring_shortcode_block_analysis_large_batch_frequency'] ?? '') !== (string)($options['monitoring_shortcode_block_analysis_large_batch_frequency'] ?? '')
            || (string)($previousOptions['monitoring_shortcode_block_analysis_individual_frequency'] ?? '') !== (string)($options['monitoring_shortcode_block_analysis_individual_frequency'] ?? '');
        $shortcodeAnalysisAssignmentChanged = false;
        foreach ([
            'monitoring_shortcode_block_analysis_small_batch_post_threshold',
            'monitoring_shortcode_block_analysis_medium_batch_post_threshold',
            'monitoring_shortcode_block_analysis_large_batch_post_threshold',
            'monitoring_shortcode_block_analysis_small_batch_runtime_threshold_seconds',
            'monitoring_shortcode_block_analysis_medium_batch_runtime_threshold_seconds',
            'monitoring_shortcode_block_analysis_large_batch_runtime_threshold_seconds',
        ] as $optionKey) {
            if ((int)($previousOptions[$optionKey] ?? 0) !== (int)($options[$optionKey] ?? 0)) {
                $shortcodeAnalysisAssignmentChanged = true;
                break;
            }
        }
        $websiteStatusReportChanged = false;
        foreach ([
            'reporting_website_status_report_enabled',
            'reporting_website_status_report_frequency',
            'reporting_website_status_report_weekday',
            'reporting_website_status_report_time',
            'reporting_website_status_report_recipient',
            'reporting_website_status_report_subject',
        ] as $optionKey) {
            if ((string)($previousOptions[$optionKey] ?? '') !== (string)($options[$optionKey] ?? '')) {
                $websiteStatusReportChanged = true;
                break;
            }
        }

        update_site_option($this->optionName, $options);

        if ($monitoringFrequencyChanged) {
            (new MonitoringService($this->plugin, $this->config))->rescheduleRecurringEvent();
        }

        if ($metricsFrequencyChanged) {
            (new MetricsService($this, $this->config))->rescheduleDashboardRefreshCycle();
        }

        if ($dashboardMetricsHistoryFrequencyChanged) {
            (new MetricsService($this, $this->config))->rescheduleDashboardHistoryCompactionCycle();
        }

        if ($pluginThemeUsageFrequencyChanged) {
            (new MetricsService($this, $this->config))->reschedulePluginThemeUsageCycle();
        }

        if ($storageAnalysisFrequencyChanged) {
            (new StorageAnalysisSchedulerService(new StorageAnalysisService(new MetricsService($this, $this->config)), $this->config))->queueFrequencyReschedule();
        }

        if ($shortcodeAnalysisFrequencyChanged || $shortcodeAnalysisAssignmentChanged) {
            (new ShortcodeBlockAnalysisSchedulerService($this->config))->queueFrequencyReschedule();
        }

        if ($websiteStatusReportChanged) {
            (new WebsiteStatusReportService($this->config))->reschedule();
        }

        $redirectUrl = add_query_arg(
            [
                'page' => $this->settingsMenu['settings_slug'] ?? 'rrze-multisite-manager-settings',
                'tab' => in_array($settingsTab, ['general', 'monitoring', 'reporting', 'views'], true) ? $settingsTab : 'general',
                'updated' => 'true',
            ],
            admin_url('admin.php')
        );

        if ($settingsTab === 'monitoring') {
            $redirectUrl = add_query_arg(
                'monitoring_section',
                $this->getMonitoringSettingsSection(isset($_POST['monitoring_section']) ? (string)wp_unslash($_POST['monitoring_section']) : 'general'),
                $redirectUrl
            );
        }

        wp_safe_redirect($redirectUrl);
        exit;
    }

    public function renderOptionsPage(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only: navigation, filter and notice parameters, each sanitized or checked against known values; at most one-time notices of the current user are removed. Changes go through admin-post/AJAX handlers with nonce checks.
        $currentTab = $this->getSettingsTab();
        $extensionTabs = Extension\Registry::getSettingsTabs();

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        echo '<div class="wrap rrze-multisite-manager-admin rrze-msm-mode-' . esc_attr($this->getColorMode()) . '">';
        echo '<div class="rrze-msm-page-shell">';
        echo '<div class="rrze-msm-page-header">';
        echo '<div>';
        echo '<h1>' . esc_html__('RRZE Multisite Manager', 'rrze-multisite-manager') . '</h1>';
        echo '<p>' . esc_html__('Central settings for dashboard, overviews, and cache behavior.', 'rrze-multisite-manager') . '</p>';
        echo '</div>';
        echo '<div class="rrze-msm-header-controls">';
        echo '<button type="button" class="button button-secondary rrze-msm-mode-toggle" data-next-mode="' . esc_attr($this->getColorMode() === 'dark' ? 'light' : 'dark') . '">';
        echo esc_html($this->getColorMode() === 'dark' ? __('Light Mode', 'rrze-multisite-manager') : __('Dark Mode', 'rrze-multisite-manager'));
        echo '</button>';
        echo '</div>';
        echo '</div>';

        if (!empty($_GET['updated'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('The settings have been saved.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['metrics-refreshed'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('The metrics refresh has been started and is now running in batches.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (isset($_GET['dashboard-metric-statistics-scheduled'])) {
            $message = sanitize_key((string)wp_unslash($_GET['dashboard-metric-statistics-scheduled'])) === 'true'
                ? __('The dashboard metric statistics task was scheduled to start shortly.', 'rrze-multisite-manager')
                : __('The dashboard metric statistics task could not be scheduled. Check that dashboard metrics and statistics are enabled.', 'rrze-multisite-manager');
            $className = sanitize_key((string)wp_unslash($_GET['dashboard-metric-statistics-scheduled'])) === 'true'
                ? 'notice-success'
                : 'notice-error';
            echo '<div class="notice ' . esc_attr($className) . ' is-dismissible"><p>' . esc_html($message) . '</p></div>';
        }

        if (!empty($_GET['full-data-cleanup-started'])) {
            echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__('The complete MSM data cleanup has been started. Other MSM tasks remain paused until it is complete.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['full-data-cleanup-confirmation-required'])) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Please confirm the data cleanup before starting it.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (isset($_GET['storage-analysis-tasks-removed'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(
                /* translators: %d: number of removed scheduled storage-analysis tasks. */
                __('Removed %d scheduled storage-analysis tasks.', 'rrze-multisite-manager'),
                absint(wp_unslash($_GET['storage-analysis-tasks-removed']))
            )) . '</p></div>';
        }

        if (!empty($_GET['storage-analysis-task-removal-started']) || !empty($_GET['shortcode-block-analysis-task-removal-started'])) {
            echo '<div class="notice notice-info is-dismissible"><p>' . esc_html(sprintf(
                /* translators: %d: number of websites to process. */
                __('The scheduled-task cleanup has started and is processing %d websites in background Cron batches.', 'rrze-multisite-manager'),
                absint(wp_unslash($_GET['analysis-task-removal-total'] ?? 0))
            )) . '</p></div>';
        }

        if (isset($_GET['shortcode-block-analysis-tasks-removed'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(
                /* translators: %d: number of removed scheduled shortcode and block analysis tasks. */
                __('Removed %d scheduled shortcode and block analysis tasks.', 'rrze-multisite-manager'),
                absint(wp_unslash($_GET['shortcode-block-analysis-tasks-removed']))
            )) . '</p></div>';
        }

        if (isset($_GET['dashboard-metrics-tasks-removed'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(
                /* translators: %d: number of removed scheduled dashboard-metrics tasks. */
                __('Removed %d scheduled dashboard-metrics tasks. Automatic scheduling remains disabled until the process is started manually.', 'rrze-multisite-manager'),
                absint(wp_unslash($_GET['dashboard-metrics-tasks-removed']))
            )) . '</p></div>';
        }

        if (isset($_GET['monitoring-tasks-removed'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(
                /* translators: %d: number of removed scheduled website-availability tasks. */
                __('Removed %d scheduled website-availability tasks. Automatic scheduling remains disabled until the process is started manually.', 'rrze-multisite-manager'),
                absint(wp_unslash($_GET['monitoring-tasks-removed']))
            )) . '</p></div>';
        }

        if (!empty($_GET['analysis-task-removal-confirmation-required'])) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Please confirm the removal of the scheduled tasks before continuing.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['monitoring-task-removal-confirmation-required'])) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Please confirm the removal of the scheduled monitoring tasks before continuing.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['extension-settings-error'])) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('The settings could not be saved. Please check your input.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['views-updated'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('The views have been saved.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['monitoring-ran'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Monitoring has been started and is now processing the websites in batches.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['metrics-reset'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('The metrics process has been reset.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['monitoring-reset'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('The monitoring process has been reset.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['monitoring-status-updated'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('The website operational status has been updated.', 'rrze-multisite-manager') . '</p></div>';
        }

        $this->renderCentralScheduleActionNotices();

        $this->renderSettingsTabs($currentTab);

        if ($currentTab === 'views') {
            $this->renderViewsTab();
        } elseif ($currentTab === 'monitoring') {
            $this->renderMonitoringTab();
        } elseif ($currentTab === 'reporting') {
            $this->renderReportingTab();
        } elseif (isset($extensionTabs[$currentTab])) {
            (new Extension\SettingsTabHandler($this->getSettingsSlug()))->render($extensionTabs[$currentTab]);
        } else {
            $this->renderGeneralTab();
        }

        echo '</div>';
        echo '</div>';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    public function refreshMetrics(): void {
        $redirectTo = isset($_POST['redirect_to']) ? esc_url_raw((string)wp_unslash($_POST['redirect_to'])) : '';
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_refresh_metrics');
        $scheduleAction = (new MetricsService($this, $this->config))->scheduleDashboardRefreshFromNow();

        $redirectUrl = $redirectTo !== ''
            ? $redirectTo
            : add_query_arg(
                [
                    'page' => $this->settingsMenu['settings_slug'] ?? 'rrze-multisite-manager-settings',
                ],
                admin_url('admin.php')
            );

        $redirectUrl = add_query_arg(
            [
                'metrics-schedule-action' => $scheduleAction,
            ],
            $redirectUrl
        );

        wp_safe_redirect($redirectUrl);
        exit;
    }

    public function refreshPluginThemeUsage(): void {
        $redirectTo = isset($_POST['redirect_to']) ? esc_url_raw((string)wp_unslash($_POST['redirect_to'])) : '';
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }
        check_admin_referer('rrze_multisite_manager_refresh_plugin_theme_usage');
        $action = (new MetricsService($this, $this->config))->startPluginThemeUsageRunFromNow();
        $redirectUrl = $redirectTo !== '' ? $redirectTo : $this->getMonitoringPageUrl();
        wp_safe_redirect(add_query_arg('plugin-theme-usage-action', $action, $redirectUrl));
        exit;
    }

    public function cancelPluginThemeUsage(): void {
        $redirectTo = isset($_POST['redirect_to']) ? esc_url_raw((string)wp_unslash($_POST['redirect_to'])) : '';
        $restart = !empty($_POST['restart']);
        $action = '';

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_cancel_plugin_theme_usage');
        $metricsService = new MetricsService($this, $this->config);
        $action = $metricsService->cancelPluginThemeUsageRun();

        if ($restart && $action === 'cancelled') {
            $action = $metricsService->startPluginThemeUsageRunFromNow() === 'started' ? 'restarted' : $action;
        }

        $redirectUrl = $redirectTo !== '' ? $redirectTo : $this->getMonitoringPageUrl();
        wp_safe_redirect(add_query_arg('plugin-theme-usage-action', $action, $redirectUrl));
        exit;
    }

    public function sendWebsiteStatusReport(): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to send the website status report.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_send_website_status_report');
        $sent = (new WebsiteStatusReportService($this->config))->sendReport();
        $redirectUrl = add_query_arg(
            [
                'page' => $this->getMonitoringSlug(),
                'monitoring_tab' => 'tools',
                'website-status-report-sent' => $sent ? 'true' : 'false',
            ],
            admin_url('admin.php')
        );

        wp_safe_redirect($redirectUrl);
        exit;
    }

    public function runMonitoringNow(): void {
        $monitoringService = null;
        $redirectUrl = '';
        $redirectTo = isset($_POST['redirect_to']) ? esc_url_raw((string)wp_unslash($_POST['redirect_to'])) : '';

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_run_monitoring');

        $monitoringService = new MonitoringService($this->plugin, $this->config);
        $scheduleAction = $monitoringService->scheduleMonitoringFromNow();

        $redirectUrl = $redirectTo !== ''
            ? add_query_arg(
                [
                    'monitoring-schedule-action' => $scheduleAction,
                ],
                $redirectTo
            )
            : add_query_arg(
                [
                    'page' => $this->getMonitoringSlug(),
                    'monitoring-schedule-action' => $scheduleAction,
                ],
                admin_url('admin.php')
            );

        wp_safe_redirect($redirectUrl);
        exit;
    }

    /** Schedules the dashboard metric statistics task as a normal Cron event. */
    public function runDashboardMetricStatisticsNow(): void {
        $redirectTo = isset($_POST['redirect_to']) ? esc_url_raw((string)wp_unslash($_POST['redirect_to'])) : '';

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_run_dashboard_metric_statistics');

        $scheduled = (new MetricsService($this, $this->config))->scheduleDashboardHistoryCompactionFromNow();
        $redirectUrl = $redirectTo !== ''
            ? $redirectTo
            : add_query_arg(['page' => $this->getMonitoringSlug()], admin_url('admin.php'));

        wp_safe_redirect(add_query_arg(
            'dashboard-metric-statistics-scheduled',
            $scheduled ? 'true' : 'false',
            $redirectUrl
        ));
        exit;
    }

    public function startSiteStorageAnalysis(): void {
        $siteId = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
        $scheduler = null;
        $started = false;
        $isEligible = false;

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_start_site_storage_analysis_' . $siteId);

        $scheduler = new StorageAnalysisSchedulerService(new StorageAnalysisService(new MetricsService($this, $this->config)), $this->config);
        $isEligible = $scheduler->isSiteEligible($siteId);
        $started = $isEligible && $scheduler->startAnalysisNow($siteId);

        wp_safe_redirect(
            add_query_arg(
                [
                    'page' => $this->getMonitoringSlug(),
                    'monitoring_tab' => 'storage',
                    'site-storage-started' => $started ? 'true' : null,
                    'site-storage-running' => $started || !$isEligible ? null : 'true',
                    'site-storage-inactive' => $isEligible ? null : 'true',
                ],
                admin_url('admin.php')
            )
        );
        exit;
    }

    public function abortBatchSiteStorageAnalysis(): void {
        $siteId = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_abort_batch_site_storage_analysis_' . $siteId);
        $scheduler = new StorageAnalysisSchedulerService(new StorageAnalysisService(new MetricsService($this, $this->config)), $this->config);
        $aborted = $scheduler->abortBatchSiteAnalysis($siteId);

        wp_safe_redirect(add_query_arg([
            'page' => $this->getMonitoringSlug(),
            'monitoring_tab' => 'storage',
            'batch-site-storage-aborted' => $aborted ? 'true' : 'false',
        ], admin_url('admin.php')));
        exit;
    }

    public function abortIndividualSiteStorageAnalysis(): void {
        $siteId = isset($_POST['site_id']) ? absint($_POST['site_id']) : 0;
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_abort_individual_site_storage_analysis_' . $siteId);
        $scheduler = new StorageAnalysisSchedulerService(new StorageAnalysisService(new MetricsService($this, $this->config)), $this->config);
        $aborted = $scheduler->abortIndividualSiteAnalysis($siteId);

        wp_safe_redirect(add_query_arg([
            'page' => $this->getMonitoringSlug(),
            'monitoring_tab' => 'storage',
            'individual-site-storage-aborted' => $aborted ? 'true' : 'false',
        ], admin_url('admin.php')));
        exit;
    }

    public function stopStorageAnalysisBatch(): void {
        $batchMode = isset($_POST['batch_mode']) ? sanitize_key((string)wp_unslash($_POST['batch_mode'])) : '';
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_stop_storage_analysis_batch_' . $batchMode);
        $scheduler = new StorageAnalysisSchedulerService(new StorageAnalysisService(new MetricsService($this, $this->config)), $this->config);
        $stopped = !empty($_POST['confirm_stop_storage_batch']) && $scheduler->stopBatch($batchMode);

        wp_safe_redirect(add_query_arg([
            'page' => $this->getMonitoringSlug(),
            'monitoring_tab' => 'storage',
            'storage-batch-stopped' => $stopped ? $batchMode : 'false',
        ], admin_url('admin.php')));
        exit;
    }

    public function stopShortcodeBlockAnalysisBatch(): void {
        $batchMode = isset($_POST['batch_mode']) ? sanitize_key((string)wp_unslash($_POST['batch_mode'])) : '';
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_stop_shortcode_block_analysis_batch_' . $batchMode);
        $stopped = !empty($_POST['confirm_stop_shortcode_block_batch'])
            && (new ShortcodeBlockAnalysisSchedulerService($this->config))->stopBatch($batchMode);

        wp_safe_redirect(add_query_arg([
            'page' => $this->getMonitoringSlug(),
            'monitoring_tab' => 'shortcode-block',
            'shortcode-block-batch-stopped' => $stopped ? $batchMode : 'false',
        ], admin_url('admin.php')));
        exit;
    }

    /** Stops one or all network-wide background processes and their Cron tasks. */
    public function stopNetworkMonitoringProcess(): void {
        $processId = isset($_POST['process_id']) ? sanitize_key((string)wp_unslash($_POST['process_id'])) : '';
        $redirectTo = isset($_POST['redirect_to']) ? esc_url_raw((string)wp_unslash($_POST['redirect_to'])) : '';
        $allowedProcessIds = ['site-availability', 'dashboard-metrics', 'dashboard-metrics-history', 'plugin-theme-usage', 'all'];

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        if (!in_array($processId, $allowedProcessIds, true)) {
            wp_die(esc_html__('Invalid monitoring process.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_stop_network_monitoring_process_' . $processId);

        if (empty($_POST['confirm_stop_network_monitoring_process'])) {
            wp_safe_redirect(add_query_arg(
                'network-monitoring-process-stopped',
                'false',
                $redirectTo !== '' ? $redirectTo : add_query_arg(['page' => $this->getMonitoringSlug(), 'monitoring_tab' => 'network'], admin_url('admin.php'))
            ));
            exit;
        }

        $metrics = new MetricsService($this, $this->config);
        $monitoring = new MonitoringService($this->plugin, $this->config);
        $stopped = false;

        if (in_array($processId, ['site-availability', 'all'], true)) {
            $monitoring->disableMonitoringScheduling();
            $stopped = true;
        }
        if (in_array($processId, ['dashboard-metrics', 'dashboard-metrics-history', 'all'], true)) {
            $metrics->disableDashboardScheduling();
            $stopped = true;
        }
        if (in_array($processId, ['plugin-theme-usage', 'all'], true)) {
            $stopped = $metrics->stopPluginThemeUsageScheduling() || $stopped;
        }

        $defaultRedirect = add_query_arg(['page' => $this->getMonitoringSlug(), 'monitoring_tab' => 'network'], admin_url('admin.php'));
        $redirectUrl = $redirectTo !== '' ? wp_validate_redirect($redirectTo, $defaultRedirect) : $defaultRedirect;
        wp_safe_redirect(add_query_arg('network-monitoring-process-stopped', $stopped ? $processId : 'false', $redirectUrl));
        exit;
    }

    public function initializeSiteStorageAnalysisSchedules(): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_initialize_site_storage_analysis_schedules');

        if (empty($_POST['confirm_storage_schedule_initialization'])) {
            wp_safe_redirect(add_query_arg(
                [
                    'page' => $this->getMonitoringSlug(),
                    'monitoring_tab' => 'storage',
                    'site-schedule-confirmation-required' => 'true',
                ],
                admin_url('admin.php')
            ));
            exit;
        }

        $scheduler = new StorageAnalysisSchedulerService(new StorageAnalysisService(new MetricsService($this, $this->config)), $this->config);
        $batch = $scheduler->initializeActiveSiteSchedulesBatch();

        wp_safe_redirect(
            add_query_arg(
                [
                    'page' => $this->getMonitoringSlug(),
                    'monitoring_tab' => 'storage',
                    'site-storage-schedules-initialized' => $batch['initialized'],
                    'site-storage-schedules-processed' => $batch['processed'],
                    'site-storage-schedules-total' => $batch['total'],
                    'site-storage-schedules-complete' => $batch['complete'] ? 'true' : 'false',
                ],
                admin_url('admin.php')
            )
        );
        exit;
    }

    public function migrateStorageAnalysisSchedules(): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_migrate_storage_analysis_schedules');

        if (empty($_POST['confirm_storage_schedule_migration'])) {
            wp_safe_redirect(add_query_arg(['page' => $this->getMonitoringSlug(), 'monitoring_tab' => 'storage', 'storage-migration-confirmation-required' => 'true'], admin_url('admin.php')));
            exit;
        }

        $migration = (new StorageAnalysisSchedulerService(new StorageAnalysisService(new MetricsService($this, $this->config)), $this->config))->migrateSchedulesBatch();
        wp_safe_redirect(add_query_arg([
            'page' => $this->getMonitoringSlug(),
            'monitoring_tab' => 'storage',
            'storage-migration-phase' => $migration['phase'],
            'storage-migration-processed' => $migration['processed'],
            'storage-migration-total' => $migration['total'],
            'storage-migration-scheduled' => $migration['scheduled'],
            'storage-migration-complete' => $migration['complete'] ? 'true' : 'false',
        ], admin_url('admin.php')));
        exit;
    }

    public function initializeShortcodeBlockAnalysisSchedules(): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_initialize_shortcode_block_analysis_schedules');

        if (empty($_POST['confirm_shortcode_block_schedule_initialization'])) {
            wp_safe_redirect(add_query_arg(
                [
                    'page' => $this->getMonitoringSlug(),
                    'monitoring_tab' => 'shortcode-block',
                    'site-schedule-confirmation-required' => 'true',
                ],
                admin_url('admin.php')
            ));
            exit;
        }

        $scheduler = new ShortcodeBlockAnalysisSchedulerService($this->config);
        $batch = $scheduler->initializeUnscheduledActiveSitesBatch();

        wp_safe_redirect(
            add_query_arg(
                [
                    'page' => $this->getMonitoringSlug(),
                    'monitoring_tab' => 'shortcode-block',
                    'shortcode-block-schedules-initialized' => $batch['initialized'],
                    'shortcode-block-schedules-processed' => $batch['processed'],
                    'shortcode-block-schedules-total' => $batch['total'],
                    'shortcode-block-schedules-complete' => $batch['complete'] ? 'true' : 'false',
                ],
                admin_url('admin.php')
            )
        );
        exit;
    }

    public function ajaxStartAnalysisScheduleInitialization(): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_send_json_error(['message' => __('You are not allowed to manage these settings.', 'rrze-multisite-manager')], 403);
        }

        check_ajax_referer('rrze_msm_analysis_schedule_initialization', 'nonce');
        $scheduler = $this->getAnalysisScheduleInitializationScheduler();

        if ($scheduler === null) {
            wp_send_json_error(['message' => __('The requested analysis type is invalid.', 'rrze-multisite-manager')], 400);
        }

        wp_send_json_success($scheduler->startScheduleInitialization());
    }

    public function ajaxRunAnalysisScheduleInitializationBatch(): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_send_json_error(['message' => __('You are not allowed to manage these settings.', 'rrze-multisite-manager')], 403);
        }

        check_ajax_referer('rrze_msm_analysis_schedule_initialization', 'nonce');
        $scheduler = $this->getAnalysisScheduleInitializationScheduler();
        $runId = sanitize_text_field(wp_unslash($_POST['run_id'] ?? ''));

        if ($scheduler === null || $runId === '') {
            wp_send_json_error(['message' => __('The requested analysis setup is no longer available. Please start it again.', 'rrze-multisite-manager')], 400);
        }

        $progress = $scheduler->runScheduleInitializationBatch($runId);

        if (($progress['run_id'] ?? '') === '') {
            wp_send_json_error(['message' => __('The requested analysis setup is no longer available. Please start it again.', 'rrze-multisite-manager')], 409);
        }

        wp_send_json_success($progress);
    }

    public function ajaxStartAnalysisTaskRemoval(): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_send_json_error(['message' => __('You are not allowed to manage these settings.', 'rrze-multisite-manager')], 403);
        }
        check_ajax_referer('rrze_msm_analysis_task_removal', 'nonce');
        $scheduler = $this->getAnalysisScheduleInitializationScheduler();
        if ($scheduler === null) {
            wp_send_json_error(['message' => __('The requested analysis type is invalid.', 'rrze-multisite-manager')], 400);
        }
        wp_send_json_success($scheduler->startAjaxTaskRemoval());
    }

    public function ajaxRunAnalysisTaskRemovalBatch(): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_send_json_error(['message' => __('You are not allowed to manage these settings.', 'rrze-multisite-manager')], 403);
        }
        check_ajax_referer('rrze_msm_analysis_task_removal', 'nonce');
        $scheduler = $this->getAnalysisScheduleInitializationScheduler();
        $runId = sanitize_text_field(wp_unslash($_POST['run_id'] ?? ''));
        if ($scheduler === null || $runId === '') {
            wp_send_json_error(['message' => __('The requested task removal is no longer available. Please start it again.', 'rrze-multisite-manager')], 400);
        }
        $progress = $scheduler->runAjaxTaskRemoval($runId);
        if (empty($progress)) {
            wp_send_json_error(['message' => __('The requested task removal is no longer available. Please start it again.', 'rrze-multisite-manager')], 409);
        }
        wp_send_json_success($progress);
    }

    /** @return StorageAnalysisSchedulerService|ShortcodeBlockAnalysisSchedulerService|null */
    protected function getAnalysisScheduleInitializationScheduler() {
        // Called only by the AJAX handlers above after check_ajax_referer().
        // phpcs:ignore WordPress.Security.NonceVerification.Missing
        $analysisType = sanitize_key(wp_unslash($_POST['analysis_type'] ?? ''));

        if ($analysisType === 'storage') {
            return new StorageAnalysisSchedulerService(new StorageAnalysisService(new MetricsService($this, $this->config)), $this->config);
        }

        if ($analysisType === 'shortcode-block') {
            return new ShortcodeBlockAnalysisSchedulerService($this->config);
        }

        return null;
    }

    public function scheduleSelectedStorageAnalysisSites(): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_schedule_selected_storage_analysis_sites');
        if (!$this->hasSelectedAnalysisBulkAction()) {
            wp_safe_redirect(add_query_arg(['page' => $this->getMonitoringSlug(), 'monitoring_tab' => 'storage'], admin_url('admin.php')));
            exit;
        }
        $siteIds = $this->getSelectedAnalysisSiteIds();
        $scheduled = (new StorageAnalysisSchedulerService(new StorageAnalysisService(new MetricsService($this, $this->config)), $this->config))
            ->scheduleSelectedActiveSites($siteIds);

        wp_safe_redirect(add_query_arg(
            [
                'page' => $this->getMonitoringSlug(),
                'monitoring_tab' => 'storage',
                'selected-storage-analysis-sites-scheduled' => $scheduled,
            ],
            admin_url('admin.php')
        ));
        exit;
    }

    public function scheduleSelectedShortcodeBlockAnalysisSites(): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_schedule_selected_shortcode_block_analysis_sites');
        if (!$this->hasSelectedAnalysisBulkAction()) {
            wp_safe_redirect(add_query_arg(['page' => $this->getMonitoringSlug(), 'monitoring_tab' => 'shortcode-block'], admin_url('admin.php')));
            exit;
        }
        $siteIds = $this->getSelectedAnalysisSiteIds();
        $scheduled = (new ShortcodeBlockAnalysisSchedulerService($this->config))->scheduleSelectedActiveSites($siteIds);

        wp_safe_redirect(add_query_arg(
            [
                'page' => $this->getMonitoringSlug(),
                'monitoring_tab' => 'shortcode-block',
                'selected-shortcode-block-analysis-sites-scheduled' => $scheduled,
            ],
            admin_url('admin.php')
        ));
        exit;
    }

    public function removeSelectedStorageAnalysisSites(): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_remove_selected_storage_analysis_sites');
        if (!$this->hasSelectedAnalysisBulkAction('remove')) {
            wp_safe_redirect(add_query_arg(['page' => $this->getMonitoringSlug(), 'monitoring_tab' => 'storage'], admin_url('admin.php')));
            exit;
        }

        $removed = (new StorageAnalysisSchedulerService(new StorageAnalysisService(new MetricsService($this, $this->config)), $this->config))
            ->removeSelectedScheduledSites($this->getSelectedAnalysisSiteIds());
        wp_safe_redirect(add_query_arg([
            'page' => $this->getMonitoringSlug(),
            'monitoring_tab' => 'storage',
            'selected-storage-analysis-sites-removed' => $removed,
        ], admin_url('admin.php')));
        exit;
    }

    public function removeSelectedShortcodeBlockAnalysisSites(): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_remove_selected_shortcode_block_analysis_sites');
        if (!$this->hasSelectedAnalysisBulkAction('remove')) {
            wp_safe_redirect(add_query_arg(['page' => $this->getMonitoringSlug(), 'monitoring_tab' => 'shortcode-block'], admin_url('admin.php')));
            exit;
        }

        $removed = (new ShortcodeBlockAnalysisSchedulerService($this->config))
            ->removeSelectedScheduledSites($this->getSelectedAnalysisSiteIds());
        wp_safe_redirect(add_query_arg([
            'page' => $this->getMonitoringSlug(),
            'monitoring_tab' => 'shortcode-block',
            'selected-shortcode-block-analysis-sites-removed' => $removed,
        ], admin_url('admin.php')));
        exit;
    }

    /** @return array<int, int> */
    protected function getSelectedAnalysisSiteIds(): array {
        // Called only by the admin-post handlers above after check_admin_referer().
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        $siteIds = isset($_POST['site_ids']) && is_array($_POST['site_ids'])
            ? array_map('absint', wp_unslash($_POST['site_ids']))
            : [];
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        return array_slice(array_values(array_unique(array_filter($siteIds))), 0, 100);
    }

    protected function hasSelectedAnalysisBulkAction(string $expectedAction = 'schedule'): bool {
        // Called only by the admin-post handlers above after check_admin_referer().
        // phpcs:disable WordPress.Security.NonceVerification.Missing
        $actions = [
            isset($_POST['bulk_action_top']) ? sanitize_key((string)wp_unslash($_POST['bulk_action_top'])) : '',
            isset($_POST['bulk_action_bottom']) ? sanitize_key((string)wp_unslash($_POST['bulk_action_bottom'])) : '',
        ];
        // phpcs:enable WordPress.Security.NonceVerification.Missing

        return in_array($expectedAction, $actions, true);
    }

    public function resetMetrics(): void {
        $restart = !empty($_POST['restart']);
        $redirectUrl = '';
        $metricsService = null;
        $redirectTo = isset($_POST['redirect_to']) ? esc_url_raw((string)wp_unslash($_POST['redirect_to'])) : '';

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_reset_metrics');

        $metricsService = new MetricsService($this, $this->config);
        $metricsService->resetDashboardRefreshState();

        if ($restart) {
            $metricsService->startDashboardRefreshRun(true);
        }

        $redirectUrl = $redirectTo !== ''
            ? add_query_arg(
                [
                    'metrics-reset' => 'true',
                    'metrics-refreshed' => $restart ? 'true' : null,
                ],
                $redirectTo
            )
            : add_query_arg(
                [
                    'page' => $this->getMonitoringSlug(),
                    'metrics-reset' => 'true',
                    'metrics-refreshed' => $restart ? 'true' : null,
                ],
                admin_url('admin.php')
            );

        wp_safe_redirect($redirectUrl);
        exit;
    }

    public function resetMonitoring(): void {
        $restart = !empty($_POST['restart']);
        $redirectUrl = '';
        $monitoringService = null;
        $redirectTo = isset($_POST['redirect_to']) ? esc_url_raw((string)wp_unslash($_POST['redirect_to'])) : '';

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_reset_monitoring');

        $monitoringService = new MonitoringService($this->plugin, $this->config);
        $monitoringService->resetMonitoringRunState();

        if ($restart) {
            $monitoringService->startMonitoringRun(true);
        }

        $redirectUrl = $redirectTo !== ''
            ? add_query_arg(
                [
                    'monitoring-reset' => 'true',
                    'monitoring-ran' => $restart ? 'true' : null,
                ],
                $redirectTo
            )
            : add_query_arg(
                [
                    'page' => $this->getMonitoringSlug(),
                    'monitoring-reset' => 'true',
                    'monitoring-ran' => $restart ? 'true' : null,
                ],
                admin_url('admin.php')
            );

        wp_safe_redirect($redirectUrl);
        exit;
    }

    public function startFullDataCleanup(): void {
        $redirectTo = isset($_POST['redirect_to']) ? esc_url_raw((string)wp_unslash($_POST['redirect_to'])) : '';

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_start_full_data_cleanup');

        $redirectUrl = $redirectTo !== ''
            ? $redirectTo
            : add_query_arg(
                [
                    'page' => $this->getMonitoringSlug(),
                ],
                admin_url('admin.php')
            );

        if (empty($_POST['confirm_cleanup'])) {
            wp_safe_redirect(add_query_arg('full-data-cleanup-confirmation-required', 'true', $redirectUrl));
            exit;
        }

        (new MetricsService($this, $this->config))->startFullDataCleanup();

        wp_safe_redirect(add_query_arg('full-data-cleanup-started', 'true', $redirectUrl));
        exit;
    }

    public function deleteDashboardMetricStatistics(): void {
        $redirectTo = isset($_POST['redirect_to']) ? esc_url_raw((string)wp_unslash($_POST['redirect_to'])) : '';

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer('rrze_multisite_manager_delete_dashboard_metric_statistics');

        $redirectUrl = $redirectTo !== ''
            ? $redirectTo
            : add_query_arg(['page' => $this->getMonitoringSlug(), 'monitoring_tab' => 'tools'], admin_url('admin.php'));

        if (empty($_POST['confirm_dashboard_metric_statistics_deletion'])) {
            wp_safe_redirect(add_query_arg('dashboard-metric-statistics-deletion-confirmation-required', 'true', $redirectUrl));
            exit;
        }

        if (MetricsService::isFullDataCleanupInProgress()) {
            wp_safe_redirect(add_query_arg('dashboard-metric-statistics-deletion-unavailable', 'true', $redirectUrl));
            exit;
        }

        $deleted = (new MetricsService($this, $this->config))->deleteDashboardMetricStatistics();
        wp_safe_redirect(add_query_arg('dashboard-metric-statistics-deleted', $deleted, $redirectUrl));
        exit;
    }

    public function removeStorageAnalysisTasks(): void {
        $this->removeWebsiteAnalysisTasks(
            'rrze_multisite_manager_remove_storage_analysis_tasks',
            'confirm_storage_task_removal',
            fn(Config $config): array => (new StorageAnalysisSchedulerService(new StorageAnalysisService(new MetricsService($this, $config)), $config))->queueScheduledTaskRemoval(),
            'storage-analysis-task-removal-started'
        );
    }

    public function removeDashboardMetricsTasks(): void {
        $this->removeNetworkMonitoringTasks(
            'rrze_multisite_manager_remove_dashboard_metrics_tasks',
            'confirm_dashboard_metrics_task_removal',
            fn(): int => (new MetricsService($this, $this->config))->disableDashboardScheduling(),
            'dashboard-metrics-tasks-removed'
        );
    }

    public function removeMonitoringTasks(): void {
        $this->removeNetworkMonitoringTasks(
            'rrze_multisite_manager_remove_monitoring_tasks',
            'confirm_monitoring_task_removal',
            fn(): int => (new MonitoringService($this->plugin, $this->config))->disableMonitoringScheduling(),
            'monitoring-tasks-removed'
        );
    }

    public function removeShortcodeBlockAnalysisTasks(): void {
        $this->removeWebsiteAnalysisTasks(
            'rrze_multisite_manager_remove_shortcode_block_analysis_tasks',
            'confirm_shortcode_block_task_removal',
            static fn(Config $config): array => (new ShortcodeBlockAnalysisSchedulerService($config))->queueScheduledTaskRemoval(),
            'shortcode-block-analysis-task-removal-started'
        );
    }

    public function startSharedAnalysisBatch(): void {
        $type = isset($_POST['analysis_type']) ? sanitize_key((string)wp_unslash($_POST['analysis_type'])) : '';
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }
        $batchMode = isset($_POST['batch_mode']) ? sanitize_key((string)wp_unslash($_POST['batch_mode'])) : '';
        check_admin_referer('rrze_multisite_manager_start_shared_analysis_batch_' . $type . '_' . $batchMode);
        if (empty($_POST['confirm_start_shared_batch'])) {
            wp_safe_redirect(add_query_arg(['page' => $this->getMonitoringSlug(), 'monitoring_tab' => $type], admin_url('admin.php')));
            exit;
        }
        $started = $type === 'storage'
            ? (new StorageAnalysisSchedulerService(new StorageAnalysisService(new MetricsService($this, $this->config)), $this->config))->startBatchNow($batchMode)
            : ($type === 'shortcode-block' ? (new ShortcodeBlockAnalysisSchedulerService($this->config))->startBatchNow($batchMode) : false);
        wp_safe_redirect(add_query_arg(['page' => $this->getMonitoringSlug(), 'monitoring_tab' => $type, 'shared-batch-started' => $started ? 'true' : 'false'], admin_url('admin.php')));
        exit;
    }

    /**
     * @param callable(Config): array<string, mixed> $removeTasks
     */
    protected function removeWebsiteAnalysisTasks(string $nonceAction, string $confirmationField, callable $removeTasks, string $noticeParameter): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer($nonceAction);
        $defaultRedirectUrl = add_query_arg(
            [
                'page' => $this->getMonitoringSlug(),
                'monitoring_tab' => 'tools',
            ],
            admin_url('admin.php')
        );
        $redirectTo = isset($_POST['redirect_to']) ? esc_url_raw((string)wp_unslash($_POST['redirect_to'])) : '';
        $redirectUrl = $redirectTo !== '' ? wp_validate_redirect($redirectTo, $defaultRedirectUrl) : $defaultRedirectUrl;

        if (empty($_POST[$confirmationField])) {
            wp_safe_redirect(add_query_arg('analysis-task-removal-confirmation-required', 'true', $redirectUrl));
            exit;
        }

        $state = $removeTasks($this->config);
        wp_safe_redirect(add_query_arg([
            $noticeParameter => 'true',
            'analysis-task-removal-total' => absint($state['total'] ?? 0),
        ], $redirectUrl));
        exit;
    }

    /**
     * @param callable(): int $removeTasks
     */
    protected function removeNetworkMonitoringTasks(string $nonceAction, string $confirmationField, callable $removeTasks, string $noticeParameter): void {
        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        check_admin_referer($nonceAction);

        $redirectUrl = add_query_arg(
            [
                'page' => $this->getMonitoringSlug(),
                'monitoring_tab' => 'tools',
            ],
            admin_url('admin.php')
        );

        if (empty($_POST[$confirmationField])) {
            wp_safe_redirect(add_query_arg('monitoring-task-removal-confirmation-required', 'true', $redirectUrl));
            exit;
        }

        $removed = $removeTasks();
        wp_safe_redirect(add_query_arg($noticeParameter, $removed, $redirectUrl));
        exit;
    }

    protected function renderFields(array $allowedSections = []): void {
        $section = [];
        $sectionId = '';
        $sectionTitle = '';
        $field = [];
        $fieldName = '';
        $fieldId = '';
        $value = null;

        foreach ($this->settingsSections as $section) {
            $sectionId = (string)$section['id'];

            if (!empty($allowedSections) && !in_array($sectionId, $allowedSections, true)) {
                continue;
            }

            if (empty($this->settingsFields[$sectionId]) || !is_array($this->settingsFields[$sectionId])) {
                continue;
            }

            $sectionTitle = (string)$section['title'];
            echo '<section class="rrze-msm-settings-group">';
            echo '<header class="rrze-msm-settings-group-header"><h2>' . esc_html($sectionTitle) . '</h2></header>';

            if (!empty($section['description'])) {
                echo '<p class="rrze-msm-settings-group-content">' . esc_html((string)$section['description']) . '</p>';
            }

            echo '<table class="form-table" role="presentation"><tbody>';

            foreach ($this->settingsFields[$sectionId] as $field) {
                $fieldName = $sectionId . '_' . (string)$field['name'];
                $fieldId = $this->settingsPrefix . $fieldName;
                $value = $this->options[$fieldName] ?? ($field['default'] ?? '');

                echo '<tr>';
                echo '<th scope="row"><label for="' . esc_attr($fieldId) . '">' . esc_html((string)$field['label']) . '</label></th>';
                echo '<td>';
                $this->renderFieldInput($fieldId, $fieldName, $field, $value);

                if (!empty($field['desc'])) {
                    echo '<p class="description">' . esc_html((string)$field['desc']) . '</p>';
                }

                echo '</td>';
                echo '</tr>';
            }

            echo '</tbody></table>';
            echo '</section>';
        }
    }

    protected function currentUserCanUseNetworkAdminFeatures(): bool {
        return is_super_admin();
    }

    /**
     * Selection cell of a website row in the monitoring tables, with a label
     * for screen readers (the checkbox has no visible text).
     */
    protected function getSiteSelectionCell(int $siteId, string $siteName, string $formId): string {
        $inputId = $formId . '-site-' . $siteId;

        return '<th scope="row" class="check-column">'
            . '<label class="screen-reader-text" for="' . esc_attr($inputId) . '">' . esc_html(sprintf(
                /* translators: %s: name of the item to select (website or file path). */
                __('Select %s', 'rrze-multisite-manager'),
                $siteName
            )) . '</label>'
            . '<input type="checkbox" id="' . esc_attr($inputId) . '" name="site_ids[]" value="' . esc_attr((string)$siteId) . '" form="' . esc_attr($formId) . '">'
            . '</th>';
    }

    protected function getAdminPostActionUrl(string $action): string {
        return add_query_arg(
            [
                'action' => $action,
            ],
            admin_url('admin-post.php')
        );
    }

    protected function renderFieldInput(string $fieldId, string $fieldName, array $field, mixed $value): void {
        $type = (string)($field['type'] ?? 'text');
        $inputName = $this->optionName . '[' . $fieldName . ']';

        if ($type === 'checkbox') {
            echo '<label for="' . esc_attr($fieldId) . '">';
            echo '<input type="hidden" name="' . esc_attr($inputName) . '" value="0">';
            echo '<input type="checkbox" id="' . esc_attr($fieldId) . '" name="' . esc_attr($inputName) . '" value="1" ' . checked((bool)$value, true, false) . '>';
            echo ' ' . esc_html__('Active', 'rrze-multisite-manager');
            echo '</label>';
            return;
        }

        if ($type === 'number') {
            echo '<input class="small-text" type="number" id="' . esc_attr($fieldId) . '" name="' . esc_attr($inputName) . '" value="' . esc_attr((string)$value) . '"';

            if (isset($field['min'])) {
                echo ' min="' . esc_attr((string)$field['min']) . '"';
            }

            if (isset($field['max'])) {
                echo ' max="' . esc_attr((string)$field['max']) . '"';
            }

            echo ' step="1">';
            return;
        }

        if ($type === 'time') {
            echo '<input type="time" id="' . esc_attr($fieldId) . '" name="' . esc_attr($inputName) . '" value="' . esc_attr((string)$value) . '">';
            return;
        }

        if ($type === 'email') {
            echo '<input class="regular-text" type="email" id="' . esc_attr($fieldId) . '" name="' . esc_attr($inputName) . '" value="' . esc_attr((string)$value) . '">';
            return;
        }

        if ($type === 'select') {
            $choices = is_array($field['choices'] ?? null) ? $field['choices'] : [];

            echo '<select id="' . esc_attr($fieldId) . '" name="' . esc_attr($inputName) . '">';

            foreach ($choices as $choiceValue => $choiceLabel) {
                echo '<option value="' . esc_attr((string)$choiceValue) . '" ' . selected((string)$value, (string)$choiceValue, false) . '>' . esc_html((string)$choiceLabel) . '</option>';
            }

            echo '</select>';
            return;
        }

        if ($type === 'plugin_folder_map') {
            $this->renderPluginFolderMapInput($fieldId, $inputName, is_array($value) ? $value : []);
            return;
        }

        if ($type === 'multiselect') {
            $choices = is_array($field['choices'] ?? null) ? $field['choices'] : [];
            $selectedValues = array_map('strval', is_array($value) ? $value : []);
            $choiceIndex = 0;

            // A checkbox group shows the stored selection unambiguously and
            // needs no Ctrl/Cmd click. The hidden empty value makes "nothing
            // selected" a submitted value, so deselecting every entry is saved
            // instead of silently keeping the previously stored selection.
            echo '<fieldset id="' . esc_attr($fieldId) . '">';
            echo '<input type="hidden" name="' . esc_attr($inputName) . '[]" value="">';

            foreach ($choices as $choiceValue => $choiceLabel) {
                $choiceId = $fieldId . '-' . $choiceIndex;
                echo '<label for="' . esc_attr($choiceId) . '" style="display:block;">';
                echo '<input type="checkbox" id="' . esc_attr($choiceId) . '" name="' . esc_attr($inputName) . '[]" value="' . esc_attr((string)$choiceValue) . '" ' . checked(in_array((string)$choiceValue, $selectedValues, true), true, false) . '>';
                echo ' ' . esc_html((string)$choiceLabel);
                echo '</label>';
                $choiceIndex++;
            }

            echo '</fieldset>';
            return;
        }

        echo '<input class="regular-text" type="text" id="' . esc_attr($fieldId) . '" name="' . esc_attr($inputName) . '" value="' . esc_attr((string)$value) . '">';
    }

    /**
     * Rows "folder in the uploads directory → plugin", one per folder, each
     * with a remove button. "Add folder" appends a row from the <template>
     * (initPluginFolderMap() in the admin script). Without JavaScript, a row
     * is removed by clearing its folder name; an empty list shows one empty
     * row so that a first entry is possible.
     *
     * @param array<int, mixed> $rows
     */
    protected function renderPluginFolderMapInput(string $fieldId, string $inputName, array $rows): void {
        $plugins = $this->getInstalledPluginDirectories();
        $row = [];
        $index = 0;

        $rows = array_values(array_filter($rows, 'is_array'));

        if ($rows === []) {
            $rows = [[]];
        }

        echo '<div class="rrze-msm-plugin-folder-map-wrap">';
        // Marks the field as submitted, so that removing every row saves an
        // empty list instead of keeping the stored one.
        echo '<input type="hidden" name="' . esc_attr($inputName . '[__present]') . '" value="1">';
        echo '<table class="widefat striped rrze-msm-plugin-folder-map" id="' . esc_attr($fieldId) . '"><caption class="screen-reader-text">' . esc_html__('Plugin folders', 'rrze-multisite-manager') . '</caption>';
        echo '<thead><tr><th scope="col">' . esc_html__('Folder in the uploads directory', 'rrze-multisite-manager') . '</th><th scope="col">' . esc_html__('Plugin', 'rrze-multisite-manager') . '</th><th scope="col"><span class="screen-reader-text">' . esc_html__('Action', 'rrze-multisite-manager') . '</span></th></tr></thead>';
        echo '<tbody>';

        foreach ($rows as $row) {
            $this->renderPluginFolderMapRow($fieldId, $inputName, (string)$index, (string)($row['folder'] ?? ''), (string)($row['plugin'] ?? ''), $plugins);
            $index++;
        }

        echo '</tbody></table>';
        echo '<template class="rrze-msm-plugin-folder-map-template">';
        $this->renderPluginFolderMapRow($fieldId, $inputName, '__INDEX__', '', '', $plugins);
        echo '</template>';
        echo '<p><button type="button" class="button rrze-msm-plugin-folder-map-add" data-next-index="' . esc_attr((string)$index) . '">' . esc_html__('Add folder', 'rrze-multisite-manager') . '</button></p>';
        echo '</div>';
    }

    /** @param array<string, string> $plugins installed plugin directories */
    protected function renderPluginFolderMapRow(string $fieldId, string $inputName, string $index, string $folder, string $plugin, array $plugins): void {
        $choices = $plugins;
        $choiceValue = '';
        $choiceLabel = '';

        if ($plugin !== '' && !isset($choices[$plugin])) {
            /* translators: %s: plugin directory. */
            $choices[$plugin] = sprintf(__('%s (not installed)', 'rrze-multisite-manager'), $plugin);
        }

        echo '<tr>';
        echo '<td><label class="screen-reader-text" for="' . esc_attr($fieldId . '-folder-' . $index) . '">' . esc_html__('Folder in the uploads directory', 'rrze-multisite-manager') . '</label>';
        echo '<input class="regular-text" type="text" id="' . esc_attr($fieldId . '-folder-' . $index) . '" name="' . esc_attr($inputName . '[' . $index . '][folder]') . '" value="' . esc_attr($folder) . '" pattern="[A-Za-z0-9._\-]+"></td>';
        echo '<td><label class="screen-reader-text" for="' . esc_attr($fieldId . '-plugin-' . $index) . '">' . esc_html__('Plugin', 'rrze-multisite-manager') . '</label>';
        echo '<select id="' . esc_attr($fieldId . '-plugin-' . $index) . '" name="' . esc_attr($inputName . '[' . $index . '][plugin]') . '">';
        echo '<option value="">' . esc_html__('— Select plugin —', 'rrze-multisite-manager') . '</option>';

        foreach ($choices as $choiceValue => $choiceLabel) {
            echo '<option value="' . esc_attr((string)$choiceValue) . '" ' . selected($plugin, (string)$choiceValue, false) . '>' . esc_html((string)$choiceLabel) . '</option>';
        }

        echo '</select></td>';
        echo '<td><button type="button" class="button-link rrze-msm-plugin-folder-map-remove">' . esc_html__('Remove', 'rrze-multisite-manager') . '</button></td>';
        echo '</tr>';
    }
    /**
     * Installed plugins by directory (slug) => name; single-file plugins by
     * file name.
     *
     * @return array<string, string>
     */
    protected function getInstalledPluginDirectories(): array {
        $plugins = [];
        $pluginFile = '';
        $pluginData = [];
        $slug = '';

        if (!function_exists('get_plugins')) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        foreach ((array)get_plugins() as $pluginFile => $pluginData) {
            $slug = str_contains((string)$pluginFile, '/') ? strstr((string)$pluginFile, '/', true) : (string)$pluginFile;

            if ($slug !== '' && !isset($plugins[$slug])) {
                $plugins[$slug] = sprintf('%1$s (%2$s)', (string)($pluginData['Name'] ?? $slug), $slug);
            }
        }

        asort($plugins, SORT_NATURAL | SORT_FLAG_CASE);

        return $plugins;
    }

    /**
     * Keeps rows with a valid folder name (one level, letters, digits, dot,
     * underscore, hyphen; not a reserved folder such as "sites") and a valid
     * plugin directory; removes empty rows. One assignment per folder: a
     * later row for the same folder is dropped.
     *
     * @return array<int, array{folder: string, plugin: string}>
     */
    protected function sanitizePluginFolderMap(mixed $value): array {
        $rows = [];
        $seen = [];
        $row = [];
        $folder = '';
        $plugin = '';

        foreach ((is_array($value) ? $value : []) as $row) {
            if (!is_array($row)) {
                continue;
            }

            $folder = trim(sanitize_text_field((string)($row['folder'] ?? '')), ' /\\');
            $plugin = trim(sanitize_text_field((string)($row['plugin'] ?? '')));

            if ($folder === '' || $plugin === ''
                || preg_match('/^[A-Za-z0-9._-]+$/', $folder) !== 1
                || preg_match('/^[A-Za-z0-9._-]+$/', $plugin) !== 1
                || in_array($folder, Config::STORAGE_PLUGIN_UPLOAD_FOLDER_RESERVED, true)
                || isset(Config::STORAGE_PROTECTED_UPLOAD_FOLDERS[$folder])
                || isset($seen[$folder])
            ) {
                continue;
            }

            $seen[$folder] = true;
            $rows[] = ['folder' => $folder, 'plugin' => $plugin];
        }

        return $rows;
    }

    protected function normalizeOptions(array $options): array {
        unset(
            $options['monitoring_source_analysis_enabled'],
            $options['monitoring_source_analysis_max_depth'],
            $options['monitoring_source_analysis_max_php_files']
        );
        $sectionFields = [];
        $field = [];
        $compoundName = '';
        $value = null;

        foreach ($this->settingsFields as $sectionName => $sectionFields) {
            foreach ($sectionFields as $field) {
                $compoundName = $sectionName . '_' . (string)$field['name'];
                $value = $options[$compoundName] ?? ($field['default'] ?? '');
                $options[$compoundName] = $this->sanitizeFieldValue($field, $value);
            }
        }

        $smallMediaKey = 'monitoring_storage_analysis_small_batch_media_threshold';
        $mediumMediaKey = 'monitoring_storage_analysis_medium_batch_media_threshold';
        $largeMediaKey = 'monitoring_storage_analysis_large_batch_media_threshold';
        $smallRuntimeKey = 'monitoring_storage_analysis_small_batch_runtime_threshold_seconds';
        $mediumRuntimeKey = 'monitoring_storage_analysis_medium_batch_runtime_threshold_seconds';
        $largeRuntimeKey = 'monitoring_storage_analysis_large_batch_runtime_threshold_seconds';
        $options[$mediumMediaKey] = max((int)$options[$smallMediaKey], (int)$options[$mediumMediaKey]);
        $options[$largeMediaKey] = max((int)$options[$mediumMediaKey], (int)$options[$largeMediaKey]);
        $options[$mediumRuntimeKey] = max((int)$options[$smallRuntimeKey], (int)$options[$mediumRuntimeKey]);
        $options[$largeRuntimeKey] = max((int)$options[$mediumRuntimeKey], (int)$options[$largeRuntimeKey]);
        $shortcodeSmallPostsKey = 'monitoring_shortcode_block_analysis_small_batch_post_threshold';
        $shortcodeMediumPostsKey = 'monitoring_shortcode_block_analysis_medium_batch_post_threshold';
        $shortcodeLargePostsKey = 'monitoring_shortcode_block_analysis_large_batch_post_threshold';
        $shortcodeSmallRuntimeKey = 'monitoring_shortcode_block_analysis_small_batch_runtime_threshold_seconds';
        $shortcodeMediumRuntimeKey = 'monitoring_shortcode_block_analysis_medium_batch_runtime_threshold_seconds';
        $shortcodeLargeRuntimeKey = 'monitoring_shortcode_block_analysis_large_batch_runtime_threshold_seconds';
        $options[$shortcodeMediumPostsKey] = max((int)$options[$shortcodeSmallPostsKey], (int)$options[$shortcodeMediumPostsKey]);
        $options[$shortcodeLargePostsKey] = max((int)$options[$shortcodeMediumPostsKey], (int)$options[$shortcodeLargePostsKey]);
        $options[$shortcodeMediumRuntimeKey] = max((int)$options[$shortcodeSmallRuntimeKey], (int)$options[$shortcodeMediumRuntimeKey]);
        $options[$shortcodeLargeRuntimeKey] = max((int)$options[$shortcodeMediumRuntimeKey], (int)$options[$shortcodeLargeRuntimeKey]);

        return $options;
    }

    protected function sanitizeFieldValue(array $field, mixed $value): mixed {
        $type = (string)($field['type'] ?? 'text');
        $default = $field['default'] ?? '';
        $min = isset($field['min']) ? (int)$field['min'] : null;
        $max = isset($field['max']) ? (int)$field['max'] : null;
        $number = 0;

        if ($type === 'checkbox') {
            return $this->sanitizeBoolean($value);
        }

        if ($type === 'number') {
            $number = is_numeric($value) ? (int)$value : (int)$default;

            if ($min !== null && $number < $min) {
                $number = $min;
            }

            if ($max !== null && $number > $max) {
                $number = $max;
            }

            return $number;
        }

        if ($type === 'select') {
            $choices = is_array($field['choices'] ?? null) ? $field['choices'] : [];
            $value = sanitize_key((string)$value);

            return array_key_exists($value, $choices) ? $value : $default;
        }

        if ($type === 'plugin_folder_map') {
            return $this->sanitizePluginFolderMap($value);
        }

        if ($type === 'multiselect') {
            $choices = is_array($field['choices'] ?? null) ? $field['choices'] : [];
            $values = is_array($value) ? $value : [];
            $values = array_map('sanitize_key', array_map('strval', $values));

            return array_values(array_unique(array_intersect($values, array_map('strval', array_keys($choices)))));
        }

        if ($type === 'time') {
            $value = sanitize_text_field((string)$value);
            return preg_match('/^(?:[01][0-9]|2[0-3]):[0-5][0-9]$/', $value) === 1 ? $value : $default;
        }

        if ($type === 'email') {
            $email = sanitize_email((string)$value);
            return is_email($email) ? $email : $default;
        }

        return sanitize_text_field((string)$value);
    }

    protected function getCycleFrequencyFromHours(int $hours): string {
        return $this->scheduleFrequency->fromHours($hours);
    }

    public function getSettingsSlug(): string {
        return (string)($this->settingsMenu['settings_slug'] ?? 'rrze-multisite-manager-settings');
    }

    public function getMonitoringSlug(): string {
        return (string)($this->settingsMenu['monitoring_slug'] ?? 'rrze-multisite-manager-monitoring');
    }

    public function setOptionsPage(string $optionsPage): void {
        $this->optionsPage = $optionsPage;
    }

    protected function sanitizeBoolean(mixed $value): bool {
        if (is_bool($value)) {
            return $value;
        }

        if (is_string($value)) {
            return in_array(strtolower($value), ['1', 'true', 'yes', 'on'], true);
        }

        if (is_int($value)) {
            return $value === 1;
        }

        return false;
    }

    protected function getColorMode(): string {
        $mode = isset($_COOKIE[Config::COLOR_MODE_COOKIE]) ? sanitize_key((string)wp_unslash($_COOKIE[Config::COLOR_MODE_COOKIE])) : 'light';
        return $mode === 'dark' ? 'dark' : 'light';
    }

    protected function getSettingsTab(): string {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only: navigation, filter and notice parameters, each sanitized or checked against known values; at most one-time notices of the current user are removed. Changes go through admin-post/AJAX handlers with nonce checks.
        $tab = isset($_GET['tab']) ? sanitize_key((string)$_GET['tab']) : 'general';

        if (!in_array($tab, ['general', 'monitoring', 'reporting', 'views'], true) && !isset(Extension\Registry::getSettingsTabs()[$tab])) {
            return 'general';
        }

        return $tab;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    protected function renderSettingsTabs(string $currentTab): void {
        $slug = '';
        $tab = null;
        $baseUrl = add_query_arg(
            [
                'page' => $this->getSettingsSlug(),
            ],
            admin_url('admin.php')
        );

        echo '<nav class="nav-tab-wrapper">';
        echo '<a class="nav-tab' . ($currentTab === 'general' ? ' nav-tab-active' : '') . '" href="' . esc_url(add_query_arg(['tab' => 'general'], $baseUrl)) . '">' . esc_html__('General', 'rrze-multisite-manager') . '</a>';
        echo '<a class="nav-tab' . ($currentTab === 'monitoring' ? ' nav-tab-active' : '') . '" href="' . esc_url(add_query_arg(['tab' => 'monitoring'], $baseUrl)) . '">' . esc_html__('Monitoring', 'rrze-multisite-manager') . '</a>';
        echo '<a class="nav-tab' . ($currentTab === 'reporting' ? ' nav-tab-active' : '') . '" href="' . esc_url(add_query_arg(['tab' => 'reporting'], $baseUrl)) . '">' . esc_html__('Reporting', 'rrze-multisite-manager') . '</a>';
        echo '<a class="nav-tab' . ($currentTab === 'views' ? ' nav-tab-active' : '') . '" href="' . esc_url(add_query_arg(['tab' => 'views'], $baseUrl)) . '">' . esc_html__('Views', 'rrze-multisite-manager') . '</a>';

        // Tabs of subplugins (Extension interface) after the MSM tabs.
        foreach (Extension\Registry::getSettingsTabs() as $slug => $tab) {
            echo '<a class="nav-tab' . ($currentTab === $slug ? ' nav-tab-active' : '') . '" href="' . esc_url(add_query_arg(['tab' => $slug], $baseUrl)) . '">' . esc_html($tab->getTitle()) . '</a>';
        }
        echo '</nav>';
    }

    protected function renderGeneralTab(): void {
        $this->options = $this->getOptions();

        echo '<form method="post" action="' . esc_url($this->getAdminPostActionUrl($this->optionName)) . '" autocomplete="off">';
        wp_nonce_field($this->optionName . '_save');
        echo '<input type="hidden" name="settings_tab" value="general">';
        $this->renderFields(['dashboard', 'users', 'debugging']);
        // Access settings on the websites; stored with the monitoring options
        // (monitoring_local_analysis_editor_access,
        // monitoring_show_local_analysis_request_notice,
        // monitoring_local_analysis_request_email).
        $this->renderMonitoringFieldGroup(__('Access on the websites', 'rrze-multisite-manager'), [
            'local_analysis_editor_access',
            'show_local_analysis_request_notice',
            'local_analysis_request_email',
        ]);
        submit_button();
        echo '</form>';
        $this->renderMonitoringManagementNotice();
    }

    /** @return array<string, string> Sub-sections of the Monitoring settings tab. */
    protected function getMonitoringSettingsSections(): array {
        return [
            'general' => __('General', 'rrze-multisite-manager'),
            'metrics' => __('Dashboard metrics', 'rrze-multisite-manager'),
            'availability' => __('Availability', 'rrze-multisite-manager'),
            'usage' => __('Plugins & themes', 'rrze-multisite-manager'),
            'storage' => __('Storage analysis', 'rrze-multisite-manager'),
            'content' => __('Shortcodes & blocks', 'rrze-multisite-manager'),
        ];
    }

    /** @return array<string, string> */
    protected function getMonitoringSettingsSectionDescriptions(): array {
        return [
            'general' => __('Shared limits for all background processes and the size of the logs.', 'rrze-multisite-manager'),
            'metrics' => __('Schedule of the dashboard metrics and their history.', 'rrze-multisite-manager'),
            'availability' => __('Checks whether websites can be reached through DNS and HTTP.', 'rrze-multisite-manager'),
            'usage' => __('Schedule of the index that records which websites use which plugins and themes.', 'rrze-multisite-manager'),
            'storage' => __('Batch tiers, thresholds and limits of the storage analysis.', 'rrze-multisite-manager'),
            'content' => __('Batch tiers, thresholds and limits of the shortcode and block analysis.', 'rrze-multisite-manager'),
        ];
    }

    protected function getMonitoringSettingsSection(string $requested = ''): string {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only: navigation, filter and notice parameters, each sanitized or checked against known values; at most one-time notices of the current user are removed. Changes go through admin-post/AJAX handlers with nonce checks.
        $section = $requested !== ''
            ? sanitize_key($requested)
            : (isset($_GET['monitoring_section']) ? sanitize_key((string)wp_unslash($_GET['monitoring_section'])) : 'general');

        return array_key_exists($section, $this->getMonitoringSettingsSections()) ? $section : 'general';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /**
     * Each sub-section is its own form with its own save button. Only the
     * fields of that section are submitted; sanitizeOptions() merges them
     * with the stored values, so the other sections stay unchanged.
     */
    protected function renderMonitoringTab(): void {
        $currentSection = $this->getMonitoringSettingsSection();
        $baseUrl = add_query_arg(['page' => $this->getSettingsSlug(), 'tab' => 'monitoring'], admin_url('admin.php'));
        $sectionKey = '';
        $sectionLabel = '';

        echo '<nav class="rrze-msm-subtabs rrze-msm-underline-tabs" aria-label="' . esc_attr__('Sections of the monitoring settings', 'rrze-multisite-manager') . '">';

        foreach ($this->getMonitoringSettingsSections() as $sectionKey => $sectionLabel) {
            echo '<a class="rrze-msm-subtab' . ($sectionKey === $currentSection ? ' is-active' : '') . '"'
                . ($sectionKey === $currentSection ? ' aria-current="page"' : '')
                . ' href="' . esc_url(add_query_arg(['monitoring_section' => $sectionKey], $baseUrl)) . '">'
                . esc_html($sectionLabel) . '</a>';
        }

        echo '</nav>';
        $this->renderMonitoringSectionIntro($currentSection);
        echo '<form method="post" action="' . esc_url($this->getAdminPostActionUrl($this->optionName)) . '" autocomplete="off">';
        wp_nonce_field($this->optionName . '_save');
        echo '<input type="hidden" name="settings_tab" value="monitoring">';
        echo '<input type="hidden" name="monitoring_section" value="' . esc_attr($currentSection) . '">';

        if ($currentSection === 'metrics') {
            $this->renderMonitoringMetricsSection();
        } elseif ($currentSection === 'availability') {
            $this->renderMonitoringAvailabilitySection();
        } elseif ($currentSection === 'usage') {
            $this->renderMonitoringUsageSection();
        } elseif ($currentSection === 'storage') {
            $this->renderMonitoringStorageSection();
        } elseif ($currentSection === 'content') {
            $this->renderMonitoringContentSection();
        } else {
            $this->renderMonitoringGeneralSection();
        }

        submit_button();
        echo '</form>';
        $this->renderMonitoringManagementNotice();
    }

    protected function renderMonitoringSectionIntro(string $section): void {
        $labels = $this->getMonitoringSettingsSections();
        $descriptions = $this->getMonitoringSettingsSectionDescriptions();

        echo '<div class="rrze-msm-settings-section-intro">';
        echo '<h2>' . esc_html($labels[$section] ?? '') . '</h2>';

        if (($descriptions[$section] ?? '') !== '') {
            echo '<p class="description">' . esc_html($descriptions[$section]) . '</p>';
        }

        echo '</div>';
    }

    protected function renderMonitoringGeneralSection(): void {
        $this->renderMonitoringFieldGroup(
            __('Background processes', 'rrze-multisite-manager'),
            [
                'max_concurrent_workers',
                'batch_size',
            ],
            __('Shared limits for all heavy background processes.', 'rrze-multisite-manager')
        );
        $this->renderMonitoringFieldGroup(
            __('Logs', 'rrze-multisite-manager'),
            [
                'run_log_entries',
                'recent_event_entries',
            ]
        );
    }

    protected function renderMonitoringMetricsSection(): void {
        $this->renderMonitoringFieldGroup(
            __('Dashboard metrics', 'rrze-multisite-manager'),
            [
                'metrics_frequency',
                'dashboard_metrics_history_frequency',
                'dashboard_metrics_history_retention_months',
            ],
            __('The number of websites per step is set under General.', 'rrze-multisite-manager')
        );
    }

    protected function renderMonitoringAvailabilitySection(): void {
        $this->renderMonitoringFieldGroup(__('Website availability', 'rrze-multisite-manager'), [
            'monitoring_frequency',
            'availability_batch_size',
            'availability_ignored_statuses',
            'provisioning_grace_hours',
            'dns_failure_threshold',
            'http_failure_threshold',
        ]);
    }

    protected function renderMonitoringUsageSection(): void {
        $this->renderMonitoringFieldGroup(
            __('Plugin and theme usage index', 'rrze-multisite-manager'),
            [
                'plugin_theme_usage_frequency',
            ],
            __('Records which websites use each plugin and theme. The number of websites per step is set under General.', 'rrze-multisite-manager')
        );
    }

    protected function renderMonitoringStorageSection(): void {
        $tiers = $this->getMonitoringBatchTierLabels();

        $this->renderMonitoringMatrix(
            __('Storage-analysis batches', 'rrze-multisite-manager'),
            __('Websites are assigned to a batch by their number of media files; after a complete run, a website whose active runtime exceeds the threshold moves to the next larger batch. Websites above the large batch get an individual task.', 'rrze-multisite-manager'),
            [
                'frequency' => __('Cycle', 'rrze-multisite-manager'),
                'threshold' => __('Up to media files', 'rrze-multisite-manager'),
                'runtime' => __('Runtime threshold (s)', 'rrze-multisite-manager'),
                'timeout' => __('Maximum active runtime (min)', 'rrze-multisite-manager'),
            ],
            [
                $tiers['small'] => ['frequency' => 'storage_analysis_small_batch_frequency', 'threshold' => 'storage_analysis_small_batch_media_threshold', 'runtime' => 'storage_analysis_small_batch_runtime_threshold_seconds', 'timeout' => 'storage_analysis_small_batch_timeout_minutes'],
                $tiers['medium'] => ['frequency' => 'storage_analysis_medium_batch_frequency', 'threshold' => 'storage_analysis_medium_batch_media_threshold', 'runtime' => 'storage_analysis_medium_batch_runtime_threshold_seconds', 'timeout' => 'storage_analysis_medium_batch_timeout_minutes'],
                $tiers['large'] => ['frequency' => 'storage_analysis_large_batch_frequency', 'threshold' => 'storage_analysis_large_batch_media_threshold', 'runtime' => 'storage_analysis_large_batch_runtime_threshold_seconds', 'timeout' => 'storage_analysis_large_batch_timeout_minutes'],
                $tiers['individual'] => ['frequency' => 'storage_analysis_individual_frequency', 'threshold' => null, 'runtime' => null, 'timeout' => 'storage_analysis_individual_timeout_minutes'],
            ],
            [
                ['storage_analysis_small_batch_media_threshold', 'storage_analysis_medium_batch_media_threshold', 'storage_analysis_large_batch_media_threshold'],
                ['storage_analysis_small_batch_runtime_threshold_seconds', 'storage_analysis_medium_batch_runtime_threshold_seconds', 'storage_analysis_large_batch_runtime_threshold_seconds'],
            ]
        );
        $this->renderMonitoringFieldGroup(__('Results', 'rrze-multisite-manager'), [
            'storage_analysis_orphan_files_limit',
            'storage_analysis_plugin_upload_folders',
        ]);

        echo '<details class="rrze-msm-settings-advanced">';
        echo '<summary>' . esc_html__('Advanced settings', 'rrze-multisite-manager') . '</summary>';
        echo '<p class="description">' . esc_html__('Rarely changed values for step sizes, capacity and browser analysis. The defaults suit most networks.', 'rrze-multisite-manager') . '</p>';
        $this->renderMonitoringMatrix(
            __('Index step sizes', 'rrze-multisite-manager'),
            __('Larger steps need fewer Cron continuations but make each request longer.', 'rrze-multisite-manager'),
            [
                'attachments' => __('Media files per index step', 'rrze-multisite-manager'),
                'segments' => __('Index segments written per step', 'rrze-multisite-manager'),
            ],
            [
                $tiers['small'] => ['attachments' => 'storage_analysis_shared_attachment_index_batch_size', 'segments' => 'storage_analysis_shared_index_write_batch_size'],
                $tiers['medium'] => ['attachments' => 'storage_analysis_medium_attachment_index_batch_size', 'segments' => 'storage_analysis_medium_index_write_batch_size'],
                $tiers['large'] => ['attachments' => 'storage_analysis_large_attachment_index_batch_size', 'segments' => 'storage_analysis_large_index_write_batch_size'],
                $tiers['individual'] => ['attachments' => 'storage_analysis_individual_attachment_index_batch_size', 'segments' => 'storage_analysis_individual_index_write_batch_size'],
            ]
        );
        echo '</details>';
    }

    protected function renderMonitoringContentSection(): void {
        $tiers = $this->getMonitoringBatchTierLabels();

        $this->renderMonitoringMatrix(
            __('Shortcode and block analysis batches', 'rrze-multisite-manager'),
            __('Websites are assigned to a batch by their combined number of posts and pages; after a complete run, a website whose active runtime exceeds the threshold moves to the next larger batch. Websites above the large batch get an individual schedule.', 'rrze-multisite-manager'),
            [
                'frequency' => __('Cycle', 'rrze-multisite-manager'),
                'threshold' => __('Up to posts and pages', 'rrze-multisite-manager'),
                'runtime' => __('Runtime threshold (s)', 'rrze-multisite-manager'),
            ],
            [
                $tiers['small'] => ['frequency' => 'shortcode_block_analysis_small_batch_frequency', 'threshold' => 'shortcode_block_analysis_small_batch_post_threshold', 'runtime' => 'shortcode_block_analysis_small_batch_runtime_threshold_seconds'],
                $tiers['medium'] => ['frequency' => 'shortcode_block_analysis_medium_batch_frequency', 'threshold' => 'shortcode_block_analysis_medium_batch_post_threshold', 'runtime' => 'shortcode_block_analysis_medium_batch_runtime_threshold_seconds'],
                $tiers['large'] => ['frequency' => 'shortcode_block_analysis_large_batch_frequency', 'threshold' => 'shortcode_block_analysis_large_batch_post_threshold', 'runtime' => 'shortcode_block_analysis_large_batch_runtime_threshold_seconds'],
                $tiers['individual'] => ['frequency' => 'shortcode_block_analysis_individual_frequency', 'threshold' => null, 'runtime' => null],
            ],
            [
                ['shortcode_block_analysis_small_batch_post_threshold', 'shortcode_block_analysis_medium_batch_post_threshold', 'shortcode_block_analysis_large_batch_post_threshold'],
                ['shortcode_block_analysis_small_batch_runtime_threshold_seconds', 'shortcode_block_analysis_medium_batch_runtime_threshold_seconds', 'shortcode_block_analysis_large_batch_runtime_threshold_seconds'],
            ]
        );
        $this->renderMonitoringFieldGroup(__('Limits', 'rrze-multisite-manager'), [
            'shortcode_block_analysis_timeout_minutes',
            'shortcode_block_analysis_value_max_kilobytes',
            'shortcode_block_result_entry_limit',
        ]);
    }

    /** @return array<string, string> */
    protected function getMonitoringBatchTierLabels(): array {
        return [
            'small' => __('Small batch', 'rrze-multisite-manager'),
            'medium' => __('Medium batch', 'rrze-multisite-manager'),
            'large' => __('Large batch', 'rrze-multisite-manager'),
            'individual' => __('Individual task', 'rrze-multisite-manager'),
        ];
    }

    /** @return array<string, array<string, mixed>> Monitoring fields keyed by name. */
    protected function getMonitoringFieldsByName(): array {
        $fieldsByName = [];
        $field = [];

        foreach ((array)($this->settingsFields['monitoring'] ?? []) as $field) {
            if (is_array($field) && !empty($field['name'])) {
                $fieldsByName[(string)$field['name']] = $field;
            }
        }

        return $fieldsByName;
    }

    /**
     * Renders related fields as a table: one row per batch tier, one column
     * per setting. Each input keeps its own option name and receives a
     * screen-reader label "row – column". Threshold columns listed in
     * $ascendingGroups are checked for increasing values.
     *
     * @param array<string, string> $columns
     * @param array<string, array<string, string|null>> $rows
     * @param array<int, array<int, string>> $ascendingGroups
     */
    protected function renderMonitoringMatrix(string $title, string $description, array $columns, array $rows, array $ascendingGroups = []): void {
        $fieldsByName = $this->getMonitoringFieldsByName();
        $columnKey = '';
        $columnLabel = '';
        $rowLabel = '';
        $cells = [];
        $fieldName = null;
        $field = [];
        $optionName = '';
        $fieldId = '';
        $descriptions = [];
        $descriptionText = '';

        echo '<section class="rrze-msm-settings-group">';
        echo '<header class="rrze-msm-settings-group-header"><h2>' . esc_html($title) . '</h2></header>';

        if ($description !== '') {
            echo '<p class="rrze-msm-settings-group-content">' . esc_html($description) . '</p>';
        }

        $this->renderMonitoringAscendingNotice($ascendingGroups, $fieldsByName);
        echo '<div class="rrze-msm-settings-matrix-wrap">';
        echo '<table class="widefat striped rrze-msm-settings-matrix"><caption class="screen-reader-text">' . esc_html($title) . '</caption>';
        echo '<thead><tr><td></td>';

        foreach ($columns as $columnLabel) {
            echo '<th scope="col">' . esc_html($columnLabel) . '</th>';
        }

        echo '</tr></thead><tbody>';

        foreach ($rows as $rowLabel => $cells) {
            echo '<tr><th scope="row">' . esc_html((string)$rowLabel) . '</th>';

            foreach ($columns as $columnKey => $columnLabel) {
                $fieldName = $cells[$columnKey] ?? null;
                echo '<td>';

                if ($fieldName === null || !isset($fieldsByName[$fieldName])) {
                    echo '<span aria-hidden="true">–</span><span class="screen-reader-text">' . esc_html__('Not applicable', 'rrze-multisite-manager') . '</span>';
                    echo '</td>';
                    continue;
                }

                $field = $fieldsByName[$fieldName];
                $optionName = 'monitoring_' . $fieldName;
                $fieldId = $this->settingsPrefix . $optionName;
                echo '<label class="screen-reader-text" for="' . esc_attr($fieldId) . '">' . esc_html((string)$rowLabel . ' – ' . $columnLabel) . '</label>';
                $this->renderFieldInput($fieldId, $optionName, $field, $this->options[$optionName] ?? ($field['default'] ?? ''));

                if (isset($field['min'], $field['max']) && ($field['type'] ?? '') === 'number') {
                    echo '<span class="description rrze-msm-settings-matrix-range">' . esc_html(number_format_i18n((int)$field['min']) . '–' . number_format_i18n((int)$field['max'])) . '</span>';
                }

                if (!empty($field['desc'])) {
                    $descriptions[(string)$rowLabel . ' – ' . $columnLabel] = (string)$field['desc'];
                }

                echo '</td>';
            }

            echo '</tr>';
        }

        echo '</tbody></table>';
        echo '</div>';

        if (!empty($descriptions)) {
            echo '<details class="rrze-msm-settings-matrix-help">';
            echo '<summary>' . esc_html__('Explanation of the values', 'rrze-multisite-manager') . '</summary>';
            echo '<dl>';

            foreach ($descriptions as $rowLabel => $descriptionText) {
                echo '<dt>' . esc_html((string)$rowLabel) . '</dt><dd>' . esc_html($descriptionText) . '</dd>';
            }

            echo '</dl>';
            echo '</details>';
        }

        echo '</section>';
    }

    /**
     * Thresholds of the small, medium and large batch must increase.
     *
     * @param array<int, array<int, string>> $ascendingGroups
     * @param array<string, array<string, mixed>> $fieldsByName
     */
    protected function renderMonitoringAscendingNotice(array $ascendingGroups, array $fieldsByName): void {
        $group = [];
        $previous = null;
        $fieldName = '';
        $value = 0;

        foreach ($ascendingGroups as $group) {
            $previous = null;

            foreach ($group as $fieldName) {
                $value = (int)($this->options['monitoring_' . $fieldName] ?? ($fieldsByName[$fieldName]['default'] ?? 0));

                if ($previous !== null && $value <= $previous) {
                    echo '<div class="notice notice-warning inline"><p>' . esc_html__('The thresholds do not increase from the small to the large batch. Websites can then not be assigned as intended.', 'rrze-multisite-manager') . '</p></div>';
                    return;
                }

                $previous = $value;
            }
        }
    }

    protected function renderReportingTab(): void {
        echo '<form method="post" action="' . esc_url($this->getAdminPostActionUrl($this->optionName)) . '" autocomplete="off">';
        wp_nonce_field($this->optionName . '_save');
        echo '<input type="hidden" name="settings_tab" value="reporting">';
        $this->renderFields(['reporting']);
        submit_button();
        echo '</form>';
    }

    /** @param array<int, string> $fieldNames */
    protected function renderMonitoringFieldGroup(string $title, array $fieldNames, string $description = ''): void {
        $fieldsByName = $this->getMonitoringFieldsByName();
        $fields = [];

        foreach ($fieldNames as $fieldName) {
            if (isset($fieldsByName[$fieldName])) {
                $fields[] = $fieldsByName[$fieldName];
            }
        }

        if (empty($fields)) {
            return;
        }

        echo '<section class="rrze-msm-settings-group">';
        echo '<header class="rrze-msm-settings-group-header"><h2>' . esc_html($title) . '</h2></header>';
        if ($description !== '') {
            echo '<p class="rrze-msm-settings-group-content">' . esc_html($description) . '</p>';
        }
        echo '<table class="form-table" role="presentation"><tbody>';

        foreach ($fields as $field) {
            $fieldName = 'monitoring_' . (string)$field['name'];
            $fieldId = $this->settingsPrefix . $fieldName;
            $value = $this->options[$fieldName] ?? ($field['default'] ?? '');

            echo '<tr>';
            echo '<th scope="row"><label for="' . esc_attr($fieldId) . '">' . esc_html((string)$field['label']) . '</label></th>';
            echo '<td>';
            $this->renderFieldInput($fieldId, $fieldName, $field, $value);

            if (!empty($field['desc'])) {
                echo '<p class="description">' . esc_html((string)$field['desc']) . '</p>';
            }

            echo '</td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
        echo '</section>';

    }

    protected function renderMonitoringManagementNotice(): void {
        $monitoringUrl = $this->getMonitoringPageUrl();
        $monitoringLink = '<a href="' . esc_url($monitoringUrl) . '">' . esc_html__('Monitoring', 'rrze-multisite-manager') . '</a>';
        $allowedHtml = [
            'a' => [
                'href' => true,
            ],
        ];

        echo '<p>' . wp_kses(
            sprintf(
                /* translators: 1, 2: link to the Monitoring page. */
                __('Metrics and website data are managed through %1$s. Visit %2$s to start or manage any tasks.', 'rrze-multisite-manager'),
                $monitoringLink,
                $monitoringLink
            ),
            $allowedHtml
        ) . '</p>';
    }

    public function renderMonitoringPage(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only: navigation, filter and notice parameters, each sanitized or checked against known values; at most one-time notices of the current user are removed. Changes go through admin-post/AJAX handlers with nonce checks.
        $currentTab = isset($_GET['monitoring_tab']) ? sanitize_key((string)wp_unslash($_GET['monitoring_tab'])) : 'network';
        $baseUrl = $this->getMonitoringPageUrl();

        // Keep existing bookmarks working after splitting the former Websites tab.
        if ($currentTab === 'websites') {
            $currentTab = 'storage';
        }

        if (!in_array($currentTab, ['network', 'storage', 'shortcode-block', 'tools'], true)) {
            $currentTab = 'network';
        }

        if (!$this->currentUserCanUseNetworkAdminFeatures()) {
            wp_die(esc_html__('You are not allowed to manage these settings.', 'rrze-multisite-manager'));
        }

        echo '<div class="wrap rrze-multisite-manager-admin rrze-msm-monitoring-page rrze-msm-mode-' . esc_attr($this->getColorMode()) . '">';
        echo '<div class="rrze-msm-page-shell">';
        echo '<div class="rrze-msm-page-header">';
        echo '<div>';
        echo '<h1>' . esc_html__('Monitoring', 'rrze-multisite-manager') . '</h1>';
        echo '</div>';
        echo '<div class="rrze-msm-header-controls">';
        echo '<button type="button" class="button button-secondary rrze-msm-mode-toggle" data-next-mode="' . esc_attr($this->getColorMode() === 'dark' ? 'light' : 'dark') . '">';
        echo esc_html($this->getColorMode() === 'dark' ? __('Light Mode', 'rrze-multisite-manager') : __('Dark Mode', 'rrze-multisite-manager'));
        echo '</button>';
        echo '</div>';
        echo '</div>';
        $this->renderMonitoringNotices();
        echo '<nav class="nav-tab-wrapper rrze-msm-monitoring-tabs">';
        echo '<a class="nav-tab' . ($currentTab === 'network' ? ' nav-tab-active' : '') . '" href="' . esc_url(add_query_arg(['monitoring_tab' => 'network'], $baseUrl)) . '">' . esc_html__('Network-wide', 'rrze-multisite-manager') . '</a>';
        echo '<a class="nav-tab' . ($currentTab === 'storage' ? ' nav-tab-active' : '') . '" href="' . esc_url(add_query_arg(['monitoring_tab' => 'storage'], $baseUrl)) . '">' . esc_html__('Storage analyses', 'rrze-multisite-manager') . '</a>';
        echo '<a class="nav-tab' . ($currentTab === 'shortcode-block' ? ' nav-tab-active' : '') . '" href="' . esc_url(add_query_arg(['monitoring_tab' => 'shortcode-block'], $baseUrl)) . '">' . esc_html__('Shortcodes and Blocks', 'rrze-multisite-manager') . '</a>';
        echo '<a class="nav-tab' . ($currentTab === 'tools' ? ' nav-tab-active' : '') . '" href="' . esc_url(add_query_arg(['monitoring_tab' => 'tools'], $baseUrl)) . '">' . esc_html__('Tools', 'rrze-multisite-manager') . '</a>';
        echo '</nav>';

        if ($currentTab === 'storage') {
            $this->renderWebsiteStorageMonitoringTab();
        } elseif ($currentTab === 'shortcode-block') {
            $this->renderWebsiteShortcodeBlockMonitoringTable();
        } elseif ($currentTab === 'tools') {
            $this->renderMonitoringToolsTab();
        } else {
            $this->renderMonitoringOverviewSections();
        }
        echo '</div>';
        echo '</div>';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    protected function renderCentralScheduleActionNotices(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only: navigation, filter and notice parameters, each sanitized or checked against known values; at most one-time notices of the current user are removed. Changes go through admin-post/AJAX handlers with nonce checks.
        $metricsAction = isset($_GET['metrics-schedule-action'])
            ? sanitize_key((string)wp_unslash($_GET['metrics-schedule-action']))
            : '';
        $monitoringAction = isset($_GET['monitoring-schedule-action'])
            ? sanitize_key((string)wp_unslash($_GET['monitoring-schedule-action']))
            : '';
        $pluginThemeUsageAction = isset($_GET['plugin-theme-usage-action'])
            ? sanitize_key((string)wp_unslash($_GET['plugin-theme-usage-action']))
            : '';
        $messages = [
            'metrics-created' => __('The metrics task was created.', 'rrze-multisite-manager'),
            'metrics-rescheduled' => __('The metrics task was rescheduled to start now.', 'rrze-multisite-manager'),
            'monitoring-created' => __('The website availability task was created.', 'rrze-multisite-manager'),
            'monitoring-rescheduled' => __('The website availability task was rescheduled to start now.', 'rrze-multisite-manager'),
            'plugin-theme-usage-started' => __('The plugin and theme usage task was started.', 'rrze-multisite-manager'),
            'plugin-theme-usage-cancelled' => __('The plugin and theme usage task was cancelled. The previously completed index remains in use.', 'rrze-multisite-manager'),
            'plugin-theme-usage-restarted' => __('The plugin and theme usage task was cancelled and started again.', 'rrze-multisite-manager'),
            'plugin-theme-usage-not-running' => __('The plugin and theme usage task was not running.', 'rrze-multisite-manager'),
        ];
        $messageKey = $metricsAction !== ''
            ? 'metrics-' . $metricsAction
            : ($pluginThemeUsageAction !== '' ? 'plugin-theme-usage-' . $pluginThemeUsageAction : 'monitoring-' . $monitoringAction);

        if (!isset($messages[$messageKey])) {
            return;
        }

        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($messages[$messageKey]) . '</p></div>';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    protected function renderMonitoringNotices(): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only: navigation, filter and notice parameters, each sanitized or checked against known values; at most one-time notices of the current user are removed. Changes go through admin-post/AJAX handlers with nonce checks.
        $this->renderCentralScheduleActionNotices();

        if (isset($_GET['website-status-report-sent'])) {
            $sent = sanitize_key((string)wp_unslash($_GET['website-status-report-sent'])) === 'true';
            $message = $sent
                ? __('The website status report was sent.', 'rrze-multisite-manager')
                : __('The website status report could not be sent. Check the recipient email address and mail configuration.', 'rrze-multisite-manager');
            echo '<div class="notice ' . esc_attr($sent ? 'notice-success' : 'notice-error') . ' is-dismissible"><p>' . esc_html($message) . '</p></div>';
        }

        if (!empty($_GET['monitoring-ran'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Monitoring has been started and is now processing the websites in batches.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['metrics-reset'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('The metrics process has been reset.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['metrics-refreshed'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('The metrics refresh has been started and is now running in batches.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['full-data-cleanup-started'])) {
            echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__('The complete MSM data cleanup has been started. Other MSM tasks remain paused until it is complete.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['full-data-cleanup-confirmation-required'])) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Please confirm the data cleanup before starting it.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['dashboard-metric-statistics-deletion-confirmation-required'])) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Please confirm the deletion of the dashboard metric statistics.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['dashboard-metric-statistics-deletion-unavailable'])) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Dashboard metric statistics cannot be deleted while complete MSM data cleanup is running.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (isset($_GET['dashboard-metric-statistics-deleted'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(
                /* translators: %d: number of deleted historical metric snapshots. */
                __('Deleted %d dashboard metric statistics.', 'rrze-multisite-manager'),
                absint(wp_unslash($_GET['dashboard-metric-statistics-deleted']))
            )) . '</p></div>';
        }

        if (isset($_GET['storage-analysis-tasks-removed'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(
                /* translators: %d: number of removed scheduled storage-analysis tasks. */
                __('Removed %d scheduled storage-analysis tasks.', 'rrze-multisite-manager'),
                absint(wp_unslash($_GET['storage-analysis-tasks-removed']))
            )) . '</p></div>';
        }

        if (!empty($_GET['storage-analysis-task-removal-started']) || !empty($_GET['shortcode-block-analysis-task-removal-started'])) {
            echo '<div class="notice notice-info is-dismissible"><p>' . esc_html(sprintf(
                /* translators: %d: number of websites to process. */
                __('The scheduled-task cleanup has started and is processing %d websites in background Cron batches.', 'rrze-multisite-manager'),
                absint(wp_unslash($_GET['analysis-task-removal-total'] ?? 0))
            )) . '</p></div>';
        }

        if (isset($_GET['shortcode-block-analysis-tasks-removed'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(
                /* translators: %d: number of removed scheduled shortcode and block analysis tasks. */
                __('Removed %d scheduled shortcode and block analysis tasks.', 'rrze-multisite-manager'),
                absint(wp_unslash($_GET['shortcode-block-analysis-tasks-removed']))
            )) . '</p></div>';
        }

        if (isset($_GET['dashboard-metrics-tasks-removed'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(
                /* translators: %d: number of removed scheduled dashboard-metrics tasks. */
                __('Removed %d scheduled dashboard-metrics tasks. Automatic scheduling remains disabled until the process is started manually.', 'rrze-multisite-manager'),
                absint(wp_unslash($_GET['dashboard-metrics-tasks-removed']))
            )) . '</p></div>';
        }

        if (isset($_GET['monitoring-tasks-removed'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(
                /* translators: %d: number of removed scheduled website-availability tasks. */
                __('Removed %d scheduled website-availability tasks. Automatic scheduling remains disabled until the process is started manually.', 'rrze-multisite-manager'),
                absint(wp_unslash($_GET['monitoring-tasks-removed']))
            )) . '</p></div>';
        }

        if (!empty($_GET['analysis-task-removal-confirmation-required'])) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Please confirm the removal of the scheduled tasks before continuing.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['site-schedule-confirmation-required'])) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Please confirm the scheduling of the website analysis tasks before continuing.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['storage-migration-confirmation-required'])) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Please confirm the schedule migration before continuing.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (isset($_GET['storage-migration-phase'])) {
            $phase = sanitize_key((string)wp_unslash($_GET['storage-migration-phase']));
            $processed = absint(wp_unslash($_GET['storage-migration-processed'] ?? 0));
            $total = absint(wp_unslash($_GET['storage-migration-total'] ?? 0));
            $scheduled = absint(wp_unslash($_GET['storage-migration-scheduled'] ?? 0));
            $complete = 'true' === (string)wp_unslash($_GET['storage-migration-complete'] ?? '');
            $message = $complete
                /* translators: %d: number of websites scheduled during migration. */
                ? sprintf(__('Storage-analysis schedule migration completed; %d websites were scheduled.', 'rrze-multisite-manager'), $scheduled)
                /* translators: 1: migration phase, 2: processed websites, 3: total websites. */
                : sprintf(__('Storage-analysis schedule migration (%1$s): %2$d of %3$d websites processed.', 'rrze-multisite-manager'), $phase, $processed, $total);
            echo '<div class="notice notice-' . ($complete ? 'success' : 'warning') . ' is-dismissible"><p>' . esc_html($message) . '</p>';
            if (!$complete) {
                echo '<p>' . esc_html__('Use the migration button again to continue. Storage analyses remain paused until it is complete.', 'rrze-multisite-manager') . '</p>';
            }
            echo '</div>';
        }

        if (isset($_GET['selected-storage-analysis-sites-scheduled'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(
                /* translators: %d: number of scheduled storage analyses. */
                __('Storage-analysis tasks were scheduled for %d selected websites.', 'rrze-multisite-manager'),
                absint(wp_unslash($_GET['selected-storage-analysis-sites-scheduled']))
            )) . '</p></div>';
        }

        if (isset($_GET['selected-shortcode-block-analysis-sites-scheduled'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(
                /* translators: %d: number of scheduled shortcode and block analyses. */
                __('Shortcode and block analysis tasks were scheduled for %d selected websites.', 'rrze-multisite-manager'),
                absint(wp_unslash($_GET['selected-shortcode-block-analysis-sites-scheduled']))
            )) . '</p></div>';
        }

        if (isset($_GET['selected-storage-analysis-sites-removed'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(
                /* translators: %d: number of removed storage-analysis tasks. */
                __('Removed storage-analysis tasks for %d selected websites.', 'rrze-multisite-manager'),
                absint(wp_unslash($_GET['selected-storage-analysis-sites-removed']))
            )) . '</p></div>';
        }

        if (isset($_GET['selected-shortcode-block-analysis-sites-removed'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(
                /* translators: %d: number of removed shortcode and block analysis tasks. */
                __('Removed shortcode and block analysis tasks for %d selected websites.', 'rrze-multisite-manager'),
                absint(wp_unslash($_GET['selected-shortcode-block-analysis-sites-removed']))
            )) . '</p></div>';
        }

        if (!empty($_GET['monitoring-task-removal-confirmation-required'])) {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Please confirm the removal of the scheduled monitoring tasks before continuing.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['monitoring-reset'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('The monitoring process has been reset.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['site-storage-started'])) {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('The storage analysis has been scheduled and will start shortly.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['site-storage-running'])) {
            echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__('The storage analysis is already running for this website.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($_GET['site-storage-inactive'])) {
            echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__('Storage analysis is inactive for this website because its current website or monitoring status does not permit scheduled tasks.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (isset($_GET['batch-site-storage-aborted'])) {
            $aborted = $_GET['batch-site-storage-aborted'] === 'true';
            echo '<div class="notice ' . ($aborted ? 'notice-success' : 'notice-warning') . ' is-dismissible"><p>' . esc_html($aborted
                ? __('The website analysis was stopped. The next website in the shared batch can now continue.', 'rrze-multisite-manager')
                : __('This website is no longer the active analysis in a running shared batch.', 'rrze-multisite-manager')) . '</p></div>';
        }

        if (isset($_GET['individual-site-storage-aborted'])) {
            $aborted = $_GET['individual-site-storage-aborted'] === 'true';
            echo '<div class="notice ' . ($aborted ? 'notice-success' : 'notice-warning') . ' is-dismissible"><p>' . esc_html($aborted
                ? __('The individual storage analysis was stopped.', 'rrze-multisite-manager')
                : __('The individual storage analysis is no longer running.', 'rrze-multisite-manager')) . '</p></div>';
        }

        if (isset($_GET['storage-batch-stopped'])) {
            $stopped = sanitize_key((string)wp_unslash($_GET['storage-batch-stopped']));
            echo '<div class="notice ' . ($stopped !== 'false' ? 'notice-success' : 'notice-warning') . ' is-dismissible"><p>' . esc_html($stopped !== 'false'
                ? __('The shared storage-analysis batch was stopped and will not restart automatically.', 'rrze-multisite-manager')
                : __('The shared storage-analysis batch could not be stopped.', 'rrze-multisite-manager')) . '</p></div>';
        }

        if (isset($_GET['shortcode-block-batch-stopped'])) {
            $stopped = sanitize_key((string)wp_unslash($_GET['shortcode-block-batch-stopped']));
            echo '<div class="notice ' . ($stopped !== 'false' ? 'notice-success' : 'notice-warning') . ' is-dismissible"><p>' . esc_html($stopped !== 'false'
                ? __('The shared shortcode and block analysis batch was stopped and will not restart automatically.', 'rrze-multisite-manager')
                : __('The shared shortcode and block analysis batch could not be stopped.', 'rrze-multisite-manager')) . '</p></div>';
        }

        if (isset($_GET['network-monitoring-process-stopped'])) {
            $stopped = sanitize_key((string)wp_unslash($_GET['network-monitoring-process-stopped']));
            echo '<div class="notice ' . ($stopped !== 'false' ? 'notice-success' : 'notice-warning') . ' is-dismissible"><p>' . esc_html($stopped !== 'false'
                ? ($stopped === 'all'
                    ? __('All network-wide monitoring processes were stopped and their Cron tasks were removed.', 'rrze-multisite-manager')
                    : __('The network-wide monitoring process was stopped and its Cron tasks were removed.', 'rrze-multisite-manager'))
                : __('The network-wide monitoring process could not be stopped.', 'rrze-multisite-manager')) . '</p></div>';
        }

        if (isset($_GET['site-storage-schedules-initialized'])) {
            $processed = isset($_GET['site-storage-schedules-processed']) ? absint(wp_unslash($_GET['site-storage-schedules-processed'])) : 0;
            $total = isset($_GET['site-storage-schedules-total']) ? absint(wp_unslash($_GET['site-storage-schedules-total'])) : 0;
            $initialized = absint(wp_unslash($_GET['site-storage-schedules-initialized']));
            $complete = !empty($_GET['site-storage-schedules-complete']);
            $message = $processed > 0 || $total > 0
                /* translators: 1: processed websites, 2: total websites, 3: created tasks. */
                ? sprintf(__('Storage-analysis setup: %1$d of %2$d websites checked; %3$d tasks created.', 'rrze-multisite-manager'), $processed, $total, $initialized)
                /* translators: %d: number of active websites with initialized schedules. */
                : sprintf(__('Storage analysis schedules were initialized for %d active websites.', 'rrze-multisite-manager'), $initialized);
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($message) . '</p>';
            if (!$complete && $total > 0) {
                echo '<p>' . esc_html__('Use the same button to continue with the next batch.', 'rrze-multisite-manager') . '</p>';
            }
            echo '</div>';
        }

        $shortcodeBlockAnalysisRequested = isset($_GET['shortcode-block-analysis-requested'])
            ? sanitize_key((string)wp_unslash($_GET['shortcode-block-analysis-requested']))
            : '';
        if ($shortcodeBlockAnalysisRequested === 'individual-restart') {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('The failed shared analysis has been restarted as an individual task.', 'rrze-multisite-manager') . '</p></div>';
        } elseif ($shortcodeBlockAnalysisRequested === '1') {
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('The shortcode and block analysis has been scheduled and will start shortly.', 'rrze-multisite-manager') . '</p></div>';
        } elseif ($shortcodeBlockAnalysisRequested === 'running') {
            echo '<div class="notice notice-info is-dismissible"><p>' . esc_html__('The shortcode and block analysis is already running.', 'rrze-multisite-manager') . '</p></div>';
        } elseif ($shortcodeBlockAnalysisRequested === 'inactive') {
            echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__('The shortcode and block analysis cannot be scheduled for this inactive website.', 'rrze-multisite-manager') . '</p></div>';
        } elseif ($shortcodeBlockAnalysisRequested === 'failed') {
            echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('The shortcode and block analysis task could not be scheduled. Please check the error log.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (isset($_GET['shortcode-block-schedules-initialized'])) {
            $processed = isset($_GET['shortcode-block-schedules-processed']) ? absint(wp_unslash($_GET['shortcode-block-schedules-processed'])) : 0;
            $total = isset($_GET['shortcode-block-schedules-total']) ? absint(wp_unslash($_GET['shortcode-block-schedules-total'])) : 0;
            $initialized = absint(wp_unslash($_GET['shortcode-block-schedules-initialized']));
            $complete = !empty($_GET['shortcode-block-schedules-complete']);
            $message = $processed > 0 || $total > 0
                /* translators: 1: processed websites, 2: total websites, 3: created tasks. */
                ? sprintf(__('Shortcode/block-analysis setup: %1$d of %2$d websites checked; %3$d tasks created.', 'rrze-multisite-manager'), $processed, $total, $initialized)
                /* translators: %d: number of active websites with initialized schedules. */
                : sprintf(__('Shortcode and block analysis schedules were initialized for %d active websites.', 'rrze-multisite-manager'), $initialized);
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html($message) . '</p>';
            if (!$complete && $total > 0) {
                echo '<p>' . esc_html__('Use the same button to continue with the next batch.', 'rrze-multisite-manager') . '</p>';
            }
            echo '</div>';
        }

        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    protected function getMonitoringTablePage(string $parameter): int {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only: navigation, filter and notice parameters, each sanitized or checked against known values; at most one-time notices of the current user are removed. Changes go through admin-post/AJAX handlers with nonce checks.
        if (!in_array($parameter, ['storage_monitoring_page', 'storage_unassigned_monitoring_page', 'shortcode_monitoring_page', 'shortcode_unassigned_monitoring_page'], true)) {
            return 1;
        }

        return isset($_GET[$parameter]) ? max(1, absint(wp_unslash($_GET[$parameter]))) : 1;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    protected function getMonitoringWebsiteSearchTerm(string $parameter = 'monitoring_site_search'): string {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only: navigation, filter and notice parameters, each sanitized or checked against known values; at most one-time notices of the current user are removed. Changes go through admin-post/AJAX handlers with nonce checks.
        $search = isset($_GET[$parameter])
            ? trim(sanitize_text_field(wp_unslash($_GET[$parameter])))
            : '';

        return strlen($search) >= 3 ? $search : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    protected function renderMonitoringWebsiteSearchForm(string $search, string $fieldId, string $monitoringTab = 'storage', string $parameter = 'monitoring_site_search'): void {
        echo '<form method="get" action="' . esc_url(admin_url('admin.php')) . '" class="search-box rrze-msm-monitoring-site-search">';
        echo '<input type="hidden" name="page" value="' . esc_attr($this->getMonitoringSlug()) . '">';
        echo '<input type="hidden" name="monitoring_tab" value="' . esc_attr($monitoringTab) . '">';
        echo '<label class="screen-reader-text" for="' . esc_attr($fieldId) . '">' . esc_html__('Search websites:', 'rrze-multisite-manager') . '</label> ';
        echo '<input type="search" id="' . esc_attr($fieldId) . '" name="' . esc_attr($parameter) . '" value="' . esc_attr($search) . '" minlength="3" required> ';
        echo '<button type="submit" class="button">' . esc_html__('Search', 'rrze-multisite-manager') . '</button>';
        echo '</form>';
    }

    protected function renderSelectedSiteBulkActions(string $formId, string $position, string $actionValue = 'schedule', string $actionLabel = ''): void {
        $actionLabel = $actionLabel !== '' ? $actionLabel : __('Set up analyses', 'rrze-multisite-manager');

        echo '<div class="alignleft actions bulkactions">';
        echo '<label class="screen-reader-text" for="' . esc_attr($formId) . '-bulk-action-' . esc_attr($position) . '">' . esc_html__('Select bulk action', 'rrze-multisite-manager') . '</label>';
        echo '<select name="bulk_action_' . esc_attr($position) . '" id="' . esc_attr($formId) . '-bulk-action-' . esc_attr($position) . '" form="' . esc_attr($formId) . '">';
        echo '<option value="-1">' . esc_html__('Bulk actions', 'rrze-multisite-manager') . '</option>';
        echo '<option value="' . esc_attr($actionValue) . '">' . esc_html($actionLabel) . '</option>';
        echo '</select>';
        echo '<button type="submit" class="button action" form="' . esc_attr($formId) . '">' . esc_html__('Apply', 'rrze-multisite-manager') . '</button>';
        echo '</div>';
    }

    protected function renderMonitoringTablePagination(string $parameter, int $currentPage, int $totalItems, int $perPage, string $monitoringTab = 'storage'): void {
        $arguments = [
            'page' => $this->getMonitoringSlug(),
            'monitoring_tab' => $monitoringTab,
        ];

        foreach (['storage_monitoring_page', 'storage_unassigned_monitoring_page', 'shortcode_monitoring_page', 'shortcode_unassigned_monitoring_page'] as $pageParameter) {
            $page = $this->getMonitoringTablePage($pageParameter);

            if ($page > 1) {
                $arguments[$pageParameter] = $page;
            }
        }

        foreach (['monitoring_site_search', 'storage_unassigned_site_search', 'shortcode_unassigned_site_search'] as $searchParameter) {
            $search = $this->getMonitoringWebsiteSearchTerm($searchParameter);

            if ($search !== '') {
                $arguments[$searchParameter] = $search;
            }
        }

        $baseUrl = admin_url('admin.php');
        $totalItems = max(0, $totalItems);
        $totalPages = max(1, (int)ceil($totalItems / max(1, $perPage)));
        $currentPage = min(max(1, $currentPage), $totalPages);
        $getPageUrl = static function (int $page) use ($arguments, $parameter, $baseUrl): string {
            if ($page > 1) {
                $arguments[$parameter] = $page;
            } else {
                unset($arguments[$parameter]);
            }

            return add_query_arg($arguments, $baseUrl);
        };

        echo '<div class="tablenav bottom"><div class="tablenav-pages rrze-msm-site-table-pagination' . ($totalPages <= 1 ? ' one-page' : '') . '" aria-label="' . esc_attr__('Pagination', 'rrze-multisite-manager') . '">';
        /* translators: %s: number of websites. */
        echo '<span class="displaying-num">' . esc_html(sprintf(_n('%s website', '%s websites', $totalItems, 'rrze-multisite-manager'), number_format_i18n($totalItems))) . '</span>';
        echo '<span class="pagination-links">';

        if ($currentPage > 1) {
            echo '<a class="first-page button" href="' . esc_url($getPageUrl(1)) . '"><span class="screen-reader-text">' . esc_html__('First page', 'rrze-multisite-manager') . '</span><span aria-hidden="true">«</span></a>';
            echo '<a class="prev-page button" href="' . esc_url($getPageUrl($currentPage - 1)) . '"><span class="screen-reader-text">' . esc_html__('Previous page', 'rrze-multisite-manager') . '</span><span aria-hidden="true">‹</span></a>';
        } else {
            echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">«</span>';
            echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">‹</span>';
        }

        /* translators: 1: current page number, 2: total page count. */
        echo '<span class="paging-input"><span class="tablenav-paging-text">' . esc_html(sprintf(__('Page %1$s of %2$s', 'rrze-multisite-manager'), $currentPage, $totalPages)) . '</span></span>';

        if ($currentPage < $totalPages) {
            echo '<a class="next-page button" href="' . esc_url($getPageUrl($currentPage + 1)) . '"><span class="screen-reader-text">' . esc_html__('Next page', 'rrze-multisite-manager') . '</span><span aria-hidden="true">›</span></a>';
            echo '<a class="last-page button" href="' . esc_url($getPageUrl($totalPages)) . '"><span class="screen-reader-text">' . esc_html__('Last page', 'rrze-multisite-manager') . '</span><span aria-hidden="true">»</span></a>';
        } else {
            echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">›</span>';
            echo '<span class="tablenav-pages-navspan button disabled" aria-hidden="true">»</span>';
        }

        echo '</span></div></div>';
    }

    /**
     * Displays the allocated database footprint of the central analysis tables.
     * InnoDB row counts are estimates; data and index bytes are table metadata.
     *
     * @param array<int, string> $kinds
     */
    protected function renderAnalysisTableStorage(array $kinds, string $title = ''): void {
        global $wpdb;

        $store = new Analysis\AnalysisStore();
        $labels = [
            'runs' => __('Analysis runs and checkpoints (shared)', 'rrze-multisite-manager'),
            'shortcodes' => __('Shortcode findings', 'rrze-multisite-manager'),
            'blocks' => __('Block findings', 'rrze-multisite-manager'),
            'mediaindex' => __('Storage and media index', 'rrze-multisite-manager'),
            'dashboard_metrics' => __('Dashboard metric snapshots', 'rrze-multisite-manager'),
        ];
        $rows = [];
        $totalDataBytes = 0;
        $totalIndexBytes = 0;

        foreach ($kinds as $kind) {
            try {
                $table = $store->table($kind);
            } catch (\InvalidArgumentException) {
                continue;
            }

            $status = $wpdb->get_row($wpdb->prepare('SHOW TABLE STATUS LIKE %s', $wpdb->esc_like($table)));
            if (!$status || $wpdb->last_error) {
                continue;
            }

            $dataBytes = max(0, (int)($status->Data_length ?? 0));
            $indexBytes = max(0, (int)($status->Index_length ?? 0));
            $totalDataBytes += $dataBytes;
            $totalIndexBytes += $indexBytes;
            $rows[] = [
                'table' => $table,
                'label' => (string)($labels[$kind] ?? $kind),
                'data_bytes' => $dataBytes,
                'index_bytes' => $indexBytes,
                'rows' => max(0, (int)($status->Rows ?? 0)),
            ];
        }

        $title = $title !== '' ? $title : __('Central analysis database storage', 'rrze-multisite-manager');

        echo '<div class="rrze-msm-analysis-table-storage">';
        echo '<h3>' . esc_html($title) . '</h3>';
        echo '<p class="description">' . esc_html__('Allocated data and index size of the central analysis tables. InnoDB row counts are estimates.', 'rrze-multisite-manager') . '</p>';

        if (!$rows) {
            echo '<p>' . esc_html__('No central analysis table metadata is currently available.', 'rrze-multisite-manager') . '</p>';
            echo '</div>';
            return;
        }

        echo '<table class="striped rrze-msm-datatable"><caption class="screen-reader-text">' . esc_html($title) . '</caption><thead><tr>';
        echo '<th>' . esc_html__('Purpose', 'rrze-multisite-manager') . '</th>';
        echo '<th>' . esc_html__('Table', 'rrze-multisite-manager') . '</th>';
        echo '<th class="rrze-msm-col-numeric">' . esc_html__('Data', 'rrze-multisite-manager') . '</th>';
        echo '<th class="rrze-msm-col-numeric">' . esc_html__('Indexes', 'rrze-multisite-manager') . '</th>';
        echo '<th class="rrze-msm-col-numeric">' . esc_html__('Total', 'rrze-multisite-manager') . '</th>';
        echo '<th class="rrze-msm-col-numeric">' . esc_html__('Rows (estimated)', 'rrze-multisite-manager') . '</th>';
        echo '</tr></thead><tbody>';
        foreach ($rows as $row) {
            echo '<tr>';
            echo '<td>' . esc_html($row['label']) . '</td>';
            echo '<td><code>' . esc_html($row['table']) . '</code></td>';
            echo '<td class="rrze-msm-col-numeric">' . esc_html($this->formatDatabaseStorageMegabytes($row['data_bytes'])) . '</td>';
            echo '<td class="rrze-msm-col-numeric">' . esc_html($this->formatDatabaseStorageMegabytes($row['index_bytes'])) . '</td>';
            echo '<td class="rrze-msm-col-numeric">' . esc_html($this->formatDatabaseStorageMegabytes($row['data_bytes'] + $row['index_bytes'])) . '</td>';
            echo '<td class="rrze-msm-col-numeric">' . esc_html(number_format_i18n($row['rows'])) . '</td>';
            echo '</tr>';
        }
        echo '</tbody><tfoot><tr>';
        echo '<th scope="row" colspan="2"><strong>' . esc_html__('Displayed tables total', 'rrze-multisite-manager') . '</strong></th>';
        echo '<td class="rrze-msm-col-numeric"><strong>' . esc_html($this->formatDatabaseStorageMegabytes($totalDataBytes)) . '</strong></td>';
        echo '<td class="rrze-msm-col-numeric"><strong>' . esc_html($this->formatDatabaseStorageMegabytes($totalIndexBytes)) . '</strong></td>';
        echo '<td class="rrze-msm-col-numeric"><strong>' . esc_html($this->formatDatabaseStorageMegabytes($totalDataBytes + $totalIndexBytes)) . '</strong></td>';
        echo '<td class="rrze-msm-col-numeric"></td>';
        echo '</tr></tfoot></table>';
        echo '</div>';
    }

    /** Formats central database storage consistently in megabytes. */
    protected function formatDatabaseStorageMegabytes(int $bytes): string {
        return sprintf(
            /* translators: %s: localized storage size in megabytes. */
            _x('%s MB', 'database storage size', 'rrze-multisite-manager'),
            number_format_i18n(max(0, $bytes) / MB_IN_BYTES, 2)
        );
    }

    /** Displays the central table footprint grouped by its three monitoring areas. */
    /**
     * Section "MSM storage usage" of the System load page (formerly the
     * Monitoring tab of the same name): live workers, central analysis
     * tables, options and transients of the MSM.
     */
    public function renderMsmStorageUsageSection(): void {
        echo '<section id="rrze-msm-storage-usage" class="rrze-msm-widget rrze-msm-widget-span-12 rrze-msm-storage-usage-section">';
        echo '<header class="rrze-msm-widget-header"><h2>' . esc_html__('MSM storage usage', 'rrze-multisite-manager') . '</h2></header>';
        $this->renderLiveMsmWorkerDiagnostics();
        $this->renderAnalysisTableStorage(
            ['dashboard_metrics'],
            __('Dashboard metric data', 'rrze-multisite-manager')
        );
        $this->renderAnalysisTableStorage(
            ['runs', 'mediaindex'],
            __('Storage analysis data', 'rrze-multisite-manager')
        );
        $this->renderAnalysisTableStorage(
            ['runs', 'shortcodes', 'blocks'],
            __('Shortcode and block analysis data', 'rrze-multisite-manager')
        );
        $this->renderMsmOptionAndTransientStorage();
        echo '</section>';
    }

    /** Displays the live MSM workers independently from database process-list privileges. */
    protected function renderLiveMsmWorkerDiagnostics(): void {
        $workers = WorkerBudget::getActiveWorkers($this->config->getMaxConcurrentWorkers());

        echo '<div class="rrze-msm-analysis-table-storage">';
        echo '<h3>' . esc_html__('Live MSM workers', 'rrze-multisite-manager') . '</h3>';
        echo '<p class="description">' . esc_html__('Only currently executing MSM background workers are listed. Every row has a live MSM execution slot; stale records without their database lock are discarded. Other database connections require database process-list or audit privileges to identify.', 'rrze-multisite-manager') . '</p>';

        if (empty($workers)) {
            echo '<p>' . esc_html__('No MSM worker is currently executing.', 'rrze-multisite-manager') . '</p>';
            echo '</div>';
            return;
        }

        echo '<table class="striped rrze-msm-datatable"><caption class="screen-reader-text">' . esc_html__('Live MSM workers', 'rrze-multisite-manager') . '</caption><thead><tr>';
        echo '<th>' . esc_html__('Hook', 'rrze-multisite-manager') . '</th>';
        echo '<th>' . esc_html__('Website', 'rrze-multisite-manager') . '</th>';
        echo '<th>' . esc_html__('Started', 'rrze-multisite-manager') . '</th>';
        echo '<th>' . esc_html__('PHP host', 'rrze-multisite-manager') . '</th>';
        echo '<th>' . esc_html__('Execution slot', 'rrze-multisite-manager') . '</th>';
        echo '</tr></thead><tbody>';

        foreach ($workers as $worker) {
            $siteId = (int)($worker['site_id'] ?? 0);
            $site = $siteId > 0 ? get_site($siteId) : null;
            $siteLabel = $site instanceof \WP_Site
                ? sprintf(
                    /* translators: 1: site ID, 2: website URL. */
                    __('%1$d – %2$s', 'rrze-multisite-manager'),
                    $siteId,
                    get_home_url($siteId, '/')
                )
                : __('Network-wide process', 'rrze-multisite-manager');
            $startedAt = max(0, (int)($worker['started_at'] ?? 0));

            echo '<tr>';
            echo '<td><code>' . esc_html((string)($worker['hook'] ?? '')) . '</code></td>';
            echo '<td>' . esc_html($siteLabel) . '</td>';
            echo '<td>' . esc_html($startedAt > 0 ? wp_date(get_option('date_format') . ' ' . get_option('time_format'), $startedAt) : '-') . '</td>';
            echo '<td><code>' . esc_html((string)($worker['host'] ?? '')) . '</code></td>';
            echo '<td><code>' . esc_html((string)($worker['slot'] ?? '')) . '</code></td>';
            echo '</tr>';
        }

        echo '</tbody></table>';
        echo '</div>';
    }

    /**
     * Shows the owned options and transient rows that are intentionally kept
     * outside the central analysis tables. Payloads stay in the database; the
     * size query never loads serialized values into PHP.
     */
    protected function renderMsmOptionAndTransientStorage(): void {
        $usage = $this->getMsmOptionAndTransientStorageUsage();
        $labels = [
            'network_option' => __('Network options and task state', 'rrze-multisite-manager'),
            'network_transient' => __('Network transient values', 'rrze-multisite-manager'),
            'network_transient_timeout' => __('Network transient expiry entries', 'rrze-multisite-manager'),
            'site_option' => __('Website options and report data', 'rrze-multisite-manager'),
            'site_transient' => __('Website transient values', 'rrze-multisite-manager'),
            'site_transient_timeout' => __('Website transient expiry entries', 'rrze-multisite-manager'),
        ];
        $totalEntries = 0;
        $totalBytes = 0;

        echo '<div class="rrze-msm-analysis-table-storage">';
        echo '<h3>' . esc_html__('MSM options and transient caches', 'rrze-multisite-manager') . '</h3>';
        echo '<p class="description">' . esc_html__('Stored key and value bytes for MSM-owned options and transients. This does not include InnoDB table overhead or WordPress and third-party data. The aggregation is refreshed at most every five minutes.', 'rrze-multisite-manager') . '</p>';

        if (empty($usage)) {
            echo '<p>' . esc_html__('No MSM options or transient cache entries are currently stored.', 'rrze-multisite-manager') . '</p>';
            echo '</div>';
            return;
        }

        echo '<table class="striped rrze-msm-datatable"><caption class="screen-reader-text">' . esc_html__('MSM options and transient caches', 'rrze-multisite-manager') . '</caption><thead><tr>';
        echo '<th>' . esc_html__('Storage type', 'rrze-multisite-manager') . '</th>';
        echo '<th class="rrze-msm-col-numeric">' . esc_html__('Entries', 'rrze-multisite-manager') . '</th>';
        echo '<th class="rrze-msm-col-numeric">' . esc_html__('Stored key and value data', 'rrze-multisite-manager') . '</th>';
        echo '</tr></thead><tbody>';
        foreach ($labels as $bucket => $label) {
            $row = (array)($usage[$bucket] ?? []);
            $entries = max(0, (int)($row['entries'] ?? 0));
            $bytes = max(0, (int)($row['bytes'] ?? 0));

            if ($entries === 0) {
                continue;
            }

            $totalEntries += $entries;
            $totalBytes += $bytes;
            echo '<tr>';
            echo '<td>' . esc_html($label) . '</td>';
            echo '<td class="rrze-msm-col-numeric">' . esc_html(number_format_i18n($entries)) . '</td>';
            echo '<td class="rrze-msm-col-numeric">' . esc_html($this->formatDatabaseStorageMegabytes($bytes)) . '</td>';
            echo '</tr>';
        }
        echo '</tbody><tfoot><tr>';
        echo '<th scope="row">' . esc_html__('Options and transient caches total', 'rrze-multisite-manager') . '</th>';
        echo '<td class="rrze-msm-col-numeric"><strong>' . esc_html(number_format_i18n($totalEntries)) . '</strong></td>';
        echo '<td class="rrze-msm-col-numeric"><strong>' . esc_html($this->formatDatabaseStorageMegabytes($totalBytes)) . '</strong></td>';
        echo '</tr></tfoot></table>';
        echo '</div>';
    }

    /** @return array<string, array{entries: int, bytes: int}> */
    protected function getMsmOptionAndTransientStorageUsage(): array {
        global $wpdb;

        $cached = get_site_transient(self::DATABASE_USAGE_CACHE_KEY);
        if (is_array($cached)) {
            return $cached;
        }

        $usage = [];
        $networkId = get_current_network_id();
        $ownedOptionName = $this->config->getOptionName();
        $patterns = [
            'rrze_msm_',
            'rrze_multisite_manager_',
            '_site_transient_rrze_msm_',
            '_site_transient_rrze_multisite_manager_',
            '_site_transient_timeout_rrze_msm_',
            '_site_transient_timeout_rrze_multisite_manager_',
            '_transient_rrze_msm_',
            '_transient_rrze_multisite_manager_',
            '_transient_timeout_rrze_msm_',
            '_transient_timeout_rrze_multisite_manager_',
        ];
        $networkConditions = ['meta_key = %s'];
        $networkArguments = [$networkId, $ownedOptionName];

        foreach ($patterns as $pattern) {
            $networkConditions[] = 'meta_key LIKE %s';
            $networkArguments[] = $wpdb->esc_like($pattern) . '%';
        }

        $networkSql = "SELECT CASE
                WHEN meta_key LIKE '_site_transient_timeout_%' THEN 'network_transient_timeout'
                WHEN meta_key LIKE '_site_transient_%' THEN 'network_transient'
                ELSE 'network_option'
            END AS bucket,
            COUNT(*) AS entry_count,
            COALESCE(SUM(OCTET_LENGTH(meta_key) + OCTET_LENGTH(meta_value)), 0) AS byte_count
            FROM {$wpdb->sitemeta}
            WHERE site_id = %d AND (" . implode(' OR ', $networkConditions) . ')
            GROUP BY bucket';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- The table is a WordPress core table; the query template is built from fixed fragments and all values are prepared.
        $networkRows = (array)$wpdb->get_results($wpdb->prepare($networkSql, ...$networkArguments), ARRAY_A);
        $this->mergeMsmOptionStorageUsage($usage, $networkRows);

        $siteIds = get_sites([
            'network_id' => $networkId,
            'fields' => 'ids',
            'number' => 0,
        ]);
        $siteConditions = ['option_name = %s'];
        $siteArguments = [$ownedOptionName];

        foreach ($patterns as $pattern) {
            $siteConditions[] = 'option_name LIKE %s';
            $siteArguments[] = $wpdb->esc_like($pattern) . '%';
        }

        foreach ((array)$siteIds as $siteId) {
            $optionsTable = (string)$wpdb->get_blog_prefix((int)$siteId) . 'options';
            if (preg_match('/^[A-Za-z0-9_]+$/', $optionsTable) !== 1) {
                continue;
            }

            $siteSql = "SELECT CASE
                    WHEN option_name LIKE '_transient_timeout_%' THEN 'site_transient_timeout'
                    WHEN option_name LIKE '_transient_%' THEN 'site_transient'
                    ELSE 'site_option'
                END AS bucket,
                COUNT(*) AS entry_count,
                COALESCE(SUM(OCTET_LENGTH(option_name) + OCTET_LENGTH(option_value)), 0) AS byte_count
                FROM $optionsTable
                WHERE " . implode(' OR ', $siteConditions) . '
                GROUP BY bucket';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared -- The options table name comes from wpdb::get_blog_prefix() and is checked; the query template is built from fixed fragments and values are prepared.
            $siteRows = (array)$wpdb->get_results($wpdb->prepare($siteSql, ...$siteArguments), ARRAY_A);
            $this->mergeMsmOptionStorageUsage($usage, $siteRows);
        }

        set_site_transient(self::DATABASE_USAGE_CACHE_KEY, $usage, Config::DATABASE_USAGE_CACHE_TTL);

        return $usage;
    }

    /**
     * @param array<string, array{entries: int, bytes: int}> $usage
     * @param array<int, array<string, mixed>> $rows
     */
    protected function mergeMsmOptionStorageUsage(array &$usage, array $rows): void {
        foreach ($rows as $row) {
            $bucket = sanitize_key((string)($row['bucket'] ?? ''));
            if ($bucket === '') {
                continue;
            }

            if (!isset($usage[$bucket])) {
                $usage[$bucket] = [
                    'entries' => 0,
                    'bytes' => 0,
                ];
            }

            $usage[$bucket]['entries'] += max(0, (int)($row['entry_count'] ?? 0));
            $usage[$bucket]['bytes'] += max(0, (int)($row['byte_count'] ?? 0));
        }
    }

    protected function renderWebsiteStorageMonitoringTab(): void {
        $scheduler = new StorageAnalysisSchedulerService(new StorageAnalysisService(new MetricsService($this, $this->config)), $this->config);
        $process = [];
        $perPage = min(100, max(10, (int)$this->getOption('dashboard', 'activity_site_limit', 10)));
        $currentPage = $this->getMonitoringTablePage('storage_monitoring_page');
        $search = $this->getMonitoringWebsiteSearchTerm();
        $unassignedSearch = $this->getMonitoringWebsiteSearchTerm('storage_unassigned_site_search');
        $processPage = $scheduler->getSiteProcessesPage($currentPage, $perPage, $search);
        $processes = $processPage['processes'];
        $totalItems = (int)($processPage['total'] ?? 0);
        $unassignedPage = $scheduler->getUnscheduledActiveSiteProcessesPage(
            $this->getMonitoringTablePage('storage_unassigned_monitoring_page'),
            $perPage,
            $unassignedSearch
        );

        echo '<section class="rrze-msm-widget rrze-msm-widget-span-12">';
        echo '<header class="rrze-msm-widget-header">';
        echo '<h2>' . esc_html__('Website storage analyses', 'rrze-multisite-manager') . '</h2>';
        echo '</header>';

        if (empty($processes)) {
            echo '<div class="notice notice-info inline"><p>' . esc_html__('There are currently no scheduled storage analysis tasks.', 'rrze-multisite-manager') . '</p></div>';
        }

        if (!empty($processes)) {
            $selectionFormId = wp_unique_id('rrze-msm-remove-storage-sites-');
            echo '<form id="' . esc_attr($selectionFormId) . '" method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_remove_selected_storage_analysis_sites')) . '">';
            wp_nonce_field('rrze_multisite_manager_remove_selected_storage_analysis_sites');
            echo '</form>';
            echo '<div class="rrze-msm-site-table-wrap rrze-msm-server-paginated" data-table-id="monitoring-site-storage" data-sort-key="method" data-sort-direction="asc">';
            echo '<div class="tablenav top">';
            $this->renderSelectedSiteBulkActions($selectionFormId, 'top', 'remove', __('Remove selected tasks', 'rrze-multisite-manager'));
            echo '<div class="alignleft actions">';
            echo '</div><div class="alignright">';
            $this->renderMonitoringWebsiteSearchForm($search, 'rrze-msm-search-monitoring-site-storage');
            echo '</div><br class="clear"></div>';
            echo '<table class="widefat striped rrze-msm-table"><caption class="screen-reader-text">' . esc_html__('Website storage analyses', 'rrze-multisite-manager') . '</caption>';
            echo '<thead><tr>';
            echo '<th class="check-column"><label class="screen-reader-text" for="' . esc_attr($selectionFormId) . '-all">' . esc_html__('Select all visible websites', 'rrze-multisite-manager') . '</label><input type="checkbox" class="rrze-msm-select-visible-sites" id="' . esc_attr($selectionFormId) . '-all"></th>';
            echo '<th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="url" data-sort-direction="asc"><span>' . esc_html__('Site', 'rrze-multisite-manager') . '</span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>';
            echo '<th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="status" data-sort-direction="asc"><span>' . esc_html__('Status', 'rrze-multisite-manager') . '</span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>';
            echo '<th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="method" data-sort-direction="asc"><span>' . esc_html__('Method', 'rrze-multisite-manager') . '</span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>';
            echo '<th>' . esc_html__('Start', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('File index', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('Orphans', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('Metadata', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('Runtime', 'rrze-multisite-manager') . '</th>';
            echo '<th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="last-run" data-sort-direction="desc"><span>' . esc_html__('Last completed', 'rrze-multisite-manager') . '</span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>';
            echo '<th class="rrze-msm-col-numeric" title="' . esc_attr__('Media library entries counted after the last completed analysis; this number decides the shared batch.', 'rrze-multisite-manager') . '">' . esc_html_x('Media', 'monitoring column: number of media library entries counted for the batch assignment', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('Next run', 'rrze-multisite-manager') . '</th>';
            echo '<th class="rrze-msm-col-actions">' . esc_html__('Action', 'rrze-multisite-manager') . '</th>';
            echo '</tr></thead><tbody>';

            foreach ($processes as $process) {
                $siteId = (int)($process['site_id'] ?? 0);
                $statusKey = (string)($process['status_key'] ?? 'not_scheduled');
                $lastRun = (string)($process['last_run'] ?? '');
                $lastRunTimestamp = $lastRun !== '' ? (int)strtotime($lastRun . ' UTC') : 0;

                echo '<tr data-sort-name="' . esc_attr(strtolower((string)($process['name'] ?? ''))) . '" data-sort-url="' . esc_attr(strtolower((string)($process['url'] ?? ''))) . '" data-sort-status="' . esc_attr(strtolower((string)($process['status'] ?? ''))) . '" data-sort-method="' . esc_attr((string)($process['method_sort'] ?? '9-999999999999')) . '" data-sort-last-run="' . esc_attr((string)$lastRunTimestamp) . '" data-site-status="' . esc_attr((string)($process['website_status_key'] ?? 'inactive')) . '">';
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- getSiteSelectionCell() escapes all values.
                echo $this->getSiteSelectionCell($siteId, (string)($process['name'] ?? ($process['url'] ?? '')), $selectionFormId);
                echo '<td class="rrze-msm-monitoring-site-url">';
                echo '<div class="rrze-msm-monitoring-site-identity"><strong>' . esc_html((string)($process['name'] ?? ($process['url'] ?? ''))) . '</strong><br><span>' . esc_html((string)($process['url'] ?? '')) . '</span>';
                $scheduleMode = (string)($process['schedule_mode'] ?? '');
                $cronSiteId = in_array($scheduleMode, ['small-batch', 'medium-batch', 'large-batch'], true)
                ? (int)get_main_site_id(get_current_network_id())
                : $siteId;
                $this->renderMonitoringSiteHoverLinks($siteId, $this->getSiteStorageAnalysisPageUrl($siteId), __('Storage Analysis', 'rrze-multisite-manager'), $cronSiteId);
                echo '</div>';
                echo '</td>';
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderScheduledJobStatusHtml() escapes all values.
                echo '<td>' . $this->renderScheduledJobStatusHtml($process);
                if ($this->getStorageMonitoringNote($process) !== '') {
                    echo '<br><span>' . esc_html($this->getStorageMonitoringNote($process)) . '</span>';
                }
                if ($this->getStorageIndexProgressNote($process) !== '') {
                    echo '<br><small>' . esc_html($this->getStorageIndexProgressNote($process)) . '</small>';
                }
                echo '</td>';
                $assignment = $scheduleMode === 'small-batch'
                ? __('Small shared batch', 'rrze-multisite-manager')
                : ($scheduleMode === 'medium-batch' ? __('Medium shared batch', 'rrze-multisite-manager') : ($scheduleMode === 'large-batch' ? __('Large shared batch', 'rrze-multisite-manager') : __('Individual schedule', 'rrze-multisite-manager')));
                echo '<td>' . esc_html($assignment) . '</td>';
                echo '<td>' . esc_html($this->formatMonitoringTimestamp((string)($process['last_started_at'] ?? ''))) . '</td>';
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderAnalysisPhaseCell() escapes all values.
                echo $this->renderAnalysisPhaseCell((array)($process['phases'] ?? []), 'base', true);
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderAnalysisPhaseCell() escapes all values.
                echo $this->renderAnalysisPhaseCell((array)($process['phases'] ?? []), 'orphan', true);
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderAnalysisPhaseCell() escapes all values.
                echo $this->renderAnalysisPhaseCell((array)($process['phases'] ?? []), 'metadata', true);
                $durationSeconds = (int)($process['last_duration_seconds'] ?? 0);
                if (!empty($process['is_running'])) {
                    $durationLabel = __('-', 'rrze-multisite-manager');
                } elseif (!empty($process['last_was_aborted'])) {
                    $durationLabel = __('Aborted', 'rrze-multisite-manager');
                } elseif ($lastRun !== '' && $durationSeconds <= 0) {
                    $durationLabel = __('<1 sec.', 'rrze-multisite-manager');
                } else {
                    $durationLabel = $this->formatProcessDuration($durationSeconds);
                }
                echo '<td>' . esc_html($durationLabel) . '</td>';
                echo '<td>' . esc_html($this->formatMonitoringTimestamp($lastRun)) . '</td>';
                echo '<td class="rrze-msm-col-numeric">' . esc_html($this->getStorageMonitoringMediaCountLabel($process)) . '</td>';
                $batchRunState = (string)($process['batch_run_state'] ?? '');
                $canRestartBatchSite = !empty($process['can_restart_batch_site']);
                if ($canRestartBatchSite && !in_array($batchRunState, ['stopped', 'not_planned'], true)) {
                    $nextBatchTimestamp = (int)($process['next_run_timestamp'] ?? 0);
                    echo '<td>' . esc_html($nextBatchTimestamp > time()
                    ? $this->formatMonitoringScheduledTimestamp($nextBatchTimestamp)
                    : __('Next cycle', 'rrze-multisite-manager')) . '</td>';
                } elseif ($batchRunState === 'running') {
                    echo '<td>' . esc_html($this->getRunningBatchNextRunLabel($process)) . '</td>';
                } elseif ($batchRunState === 'stopped') {
                    echo '<td>' . esc_html__('Stopped', 'rrze-multisite-manager') . '</td>';
                } elseif ($batchRunState === 'not_planned') {
                    echo '<td>' . esc_html__('Not planned', 'rrze-multisite-manager') . '</td>';
                } elseif (!empty($process['is_waiting_for_current_batch'])) {
                    echo '<td>' . esc_html($this->formatMonitoringScheduledTimestamp((int)($process['next_run_timestamp'] ?? 0))) . '</td>';
                } else {
                    echo '<td>' . esc_html(!empty($process['is_due']) ? __('Waiting for cron', 'rrze-multisite-manager') : $this->formatMonitoringScheduledTimestamp((int)($process['next_run_timestamp'] ?? 0))) . '</td>';
                }
                echo '<td class="rrze-msm-col-actions">';

                if ($statusKey === 'inactive' || empty($process['is_eligible'])) {
                    echo '&mdash;';
                } elseif (!empty($process['is_running'])) {
                    if (in_array($scheduleMode, ['small-batch', 'medium-batch', 'large-batch'], true) && !empty($process['is_current_batch_site'])) {
                        echo '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_abort_batch_site_storage_analysis')) . '">';
                        echo '<input type="hidden" name="site_id" value="' . esc_attr((string)$siteId) . '">';
                        wp_nonce_field('rrze_multisite_manager_abort_batch_site_storage_analysis_' . $siteId);
                        echo '<button type="submit" class="button button-secondary">' . esc_html__('Stop this website', 'rrze-multisite-manager') . '</button>';
                        echo '</form>';
                    } elseif ($scheduleMode === 'site') {
                        echo '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_abort_individual_site_storage_analysis')) . '">';
                        echo '<input type="hidden" name="site_id" value="' . esc_attr((string)$siteId) . '">';
                        wp_nonce_field('rrze_multisite_manager_abort_individual_site_storage_analysis_' . $siteId);
                        echo '<button type="submit" class="button button-secondary">' . esc_html__('Stop individual task', 'rrze-multisite-manager') . '</button>';
                        echo '</form>';
                    } else {
                        echo esc_html__('Running', 'rrze-multisite-manager');
                    }
                } elseif (in_array($scheduleMode, ['small-batch', 'medium-batch', 'large-batch'], true)) {
                    if ($canRestartBatchSite) {
                        echo '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_start_site_storage_analysis')) . '">';
                        echo '<input type="hidden" name="site_id" value="' . esc_attr((string)$siteId) . '">';
                        wp_nonce_field('rrze_multisite_manager_start_site_storage_analysis_' . $siteId);
                        echo '<button type="submit" class="button button-secondary">' . esc_html__('Restart as individual task', 'rrze-multisite-manager') . '</button>';
                        echo '</form>';
                    } else {
                        echo '&mdash;';
                    }
                } else {
                    $hasSuccessfulRun = $statusKey === 'ok'
                    && (int)($process['next_run_timestamp'] ?? 0) > time();
                    echo '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_start_site_storage_analysis')) . '">';
                    echo '<input type="hidden" name="site_id" value="' . esc_attr((string)$siteId) . '">';
                    wp_nonce_field('rrze_multisite_manager_start_site_storage_analysis_' . $siteId);
                    echo '<button type="submit" class="button button-secondary">' . esc_html($hasSuccessfulRun ? __('Start now', 'rrze-multisite-manager') : __('Start', 'rrze-multisite-manager')) . '</button>';
                    echo '</form>';
                }

                echo '</td>';
                echo '</tr>';
            }

            echo '</tbody><tfoot><tr>';
            echo '<th class="check-column"><label class="screen-reader-text" for="' . esc_attr($selectionFormId) . '-all-bottom">' . esc_html__('Select all visible websites', 'rrze-multisite-manager') . '</label><input type="checkbox" class="rrze-msm-select-visible-sites" id="' . esc_attr($selectionFormId) . '-all-bottom"></th>';
            echo '<th>' . esc_html__('Site', 'rrze-multisite-manager') . '</th><th>' . esc_html__('Status', 'rrze-multisite-manager') . '</th><th>' . esc_html__('Method', 'rrze-multisite-manager') . '</th><th>' . esc_html__('Start', 'rrze-multisite-manager') . '</th><th>' . esc_html__('File index', 'rrze-multisite-manager') . '</th><th>' . esc_html__('Orphans', 'rrze-multisite-manager') . '</th><th>' . esc_html__('Metadata', 'rrze-multisite-manager') . '</th><th>' . esc_html__('Runtime', 'rrze-multisite-manager') . '</th><th>' . esc_html__('Last completed', 'rrze-multisite-manager') . '</th><th class="rrze-msm-col-numeric" title="' . esc_attr__('Media library entries counted after the last completed analysis; this number decides the shared batch.', 'rrze-multisite-manager') . '">' . esc_html_x('Media', 'monitoring column: number of media library entries counted for the batch assignment', 'rrze-multisite-manager') . '</th><th>' . esc_html__('Next run', 'rrze-multisite-manager') . '</th><th class="rrze-msm-col-actions">' . esc_html__('Action', 'rrze-multisite-manager') . '</th>';
            echo '</tr></tfoot></table>';
            echo '<div class="tablenav bottom">';
            $this->renderSelectedSiteBulkActions($selectionFormId, 'bottom', 'remove', __('Remove selected tasks', 'rrze-multisite-manager'));
            echo '<br class="clear"></div>';
            $this->renderMonitoringTablePagination('storage_monitoring_page', $currentPage, $totalItems, $perPage);
            echo '</div>';
            echo '<div class="rrze-msm-site-actions">';
            foreach (['small-batch', 'medium-batch', 'large-batch'] as $batchMode) {
                if ($scheduler->isBatchRunning($batchMode)) {
                    $this->renderStopStorageAnalysisBatchForm($batchMode);
                } elseif ($scheduler->canStartBatchNow($batchMode)) {
                    $this->renderStartSharedBatchForm('storage', $batchMode);
                }
            }
            $this->renderWebsiteAnalysisTaskRemovalForm('storage');
            echo '</div>';
        }
        echo '</section>';
        $this->renderUnscheduledStorageMonitoringTable($scheduler, $unassignedPage, $perPage, $unassignedSearch);
    }

    /** @param array{processes: array<int, array<string, mixed>>, total: int} $processPage */
    protected function renderUnscheduledStorageMonitoringTable(StorageAnalysisSchedulerService $scheduler, array $processPage, int $perPage, string $search): void {
        $processes = $processPage['processes'] ?? [];
        $totalItems = (int)($processPage['total'] ?? 0);
        $currentPage = $this->getMonitoringTablePage('storage_unassigned_monitoring_page');

        if (empty($processes) && $totalItems === 0 && $search === '') {
            return;
        }

        echo '<section class="rrze-msm-widget rrze-msm-widget-span-12">';
        echo '<header class="rrze-msm-widget-header"><h2>' . esc_html__('Websites without a scheduled storage analysis', 'rrze-multisite-manager') . '</h2></header>';

        if (empty($processes)) {
            echo '<div class="tablenav top"><div class="alignright">';
            $this->renderMonitoringWebsiteSearchForm($search, 'rrze-msm-search-unscheduled-storage-sites', 'storage', 'storage_unassigned_site_search');
            echo '</div><br class="clear"></div>';
            echo '<p>' . esc_html__('No active websites without a scheduled storage analysis were found.', 'rrze-multisite-manager') . '</p>';
        } else {
            $selectionFormId = wp_unique_id('rrze-msm-select-storage-sites-');
            echo '<form id="' . esc_attr($selectionFormId) . '" method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_schedule_selected_storage_analysis_sites')) . '">';
            wp_nonce_field('rrze_multisite_manager_schedule_selected_storage_analysis_sites');
            echo '</form>';
            echo '<div class="tablenav top"><div class="alignright">';
            $this->renderMonitoringWebsiteSearchForm($search, 'rrze-msm-search-unscheduled-storage-sites', 'storage', 'storage_unassigned_site_search');
            echo '</div>';
            $this->renderSelectedSiteBulkActions($selectionFormId, 'top');
            echo '</div>';
            echo '<table class="widefat striped rrze-msm-table"><caption class="screen-reader-text">' . esc_html__('Websites without a scheduled storage analysis', 'rrze-multisite-manager') . '</caption><thead><tr>';
            echo '<th class="check-column"><label class="screen-reader-text" for="' . esc_attr($selectionFormId) . '-all">' . esc_html__('Select all visible websites', 'rrze-multisite-manager') . '</label><input type="checkbox" class="rrze-msm-select-visible-sites" id="' . esc_attr($selectionFormId) . '-all"></th>';
            echo '<th>' . esc_html__('Site', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('Status', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('Expected execution', 'rrze-multisite-manager') . '</th>';
            echo '<th class="rrze-msm-col-actions">' . esc_html__('Action', 'rrze-multisite-manager') . '</th>';
            echo '</tr></thead><tbody>';

            foreach ($processes as $process) {
                $siteId = (int)($process['site_id'] ?? 0);
                $expectedAssignment = $scheduler->getInitialAssignmentMode($siteId);
                $expectedAssignmentLabel = $expectedAssignment === 'small-batch'
                    ? __('Small shared batch', 'rrze-multisite-manager')
                    : ($expectedAssignment === 'medium-batch'
                        ? __('Medium shared batch', 'rrze-multisite-manager')
                        : ($expectedAssignment === 'large-batch' ? __('Large shared batch', 'rrze-multisite-manager') : __('Individual schedule', 'rrze-multisite-manager')));
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- getSiteSelectionCell() escapes all values.
                echo '<tr>' . $this->getSiteSelectionCell($siteId, (string)($process['name'] ?? ($process['url'] ?? '')), $selectionFormId) . '<td class="rrze-msm-monitoring-site-url"><strong>' . esc_html((string)($process['name'] ?? ($process['url'] ?? ''))) . '</strong><br><span>' . esc_html((string)($process['url'] ?? '')) . '</span></td>';
                echo '<td><span class="rrze-msm-badge rrze-msm-badge-neutral">' . esc_html__('Not scheduled', 'rrze-multisite-manager') . '</span></td>';
                echo '<td>' . esc_html($expectedAssignmentLabel) . '</td>';
                echo '<td class="rrze-msm-col-actions"><form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_start_site_storage_analysis')) . '">';
                echo '<input type="hidden" name="site_id" value="' . esc_attr((string)$siteId) . '">';
                wp_nonce_field('rrze_multisite_manager_start_site_storage_analysis_' . $siteId);
                echo '<button type="submit" class="button button-secondary">' . esc_html__('Set up analysis', 'rrze-multisite-manager') . '</button>';
                echo '</form></td></tr>';
            }

            echo '</tbody><tfoot><tr>';
            echo '<th class="check-column"><label class="screen-reader-text" for="' . esc_attr($selectionFormId) . '-all-bottom">' . esc_html__('Select all visible websites', 'rrze-multisite-manager') . '</label><input type="checkbox" class="rrze-msm-select-visible-sites" id="' . esc_attr($selectionFormId) . '-all-bottom"></th>';
            echo '<th>' . esc_html__('Site', 'rrze-multisite-manager') . '</th><th>' . esc_html__('Status', 'rrze-multisite-manager') . '</th><th>' . esc_html__('Expected execution', 'rrze-multisite-manager') . '</th><th class="rrze-msm-col-actions">' . esc_html__('Action', 'rrze-multisite-manager') . '</th>';
            echo '</tr></tfoot></table>';
            echo '<div class="tablenav bottom">';
            $this->renderSelectedSiteBulkActions($selectionFormId, 'bottom');
            echo '<br class="clear"></div>';
            $this->renderMonitoringTablePagination('storage_unassigned_monitoring_page', $currentPage, $totalItems, $perPage);
        }

        echo '<div class="rrze-msm-site-actions">';
        $this->renderAnalysisScheduleInitializationDialog(
            'storage',
                __('Reschedule storage analysis tasks for websites without a schedule', 'rrze-multisite-manager'),
                __('Storage-analysis tasks will be created for all active websites that do not yet have a scheduled task.', 'rrze-multisite-manager'),
            __('I understand that analysis tasks will be scheduled for websites without a schedule.', 'rrze-multisite-manager')
        );
        echo '</div>';
        echo '<p class="description">' . esc_html__('Only active websites can be selected for analysis tasks.', 'rrze-multisite-manager') . '</p>';
        echo '</section>';
    }

    protected function renderWebsiteShortcodeBlockMonitoringTable(): void {
        $scheduler = new ShortcodeBlockAnalysisSchedulerService($this->config);
        $perPage = min(100, max(10, (int)$this->getOption('dashboard', 'activity_site_limit', 10)));
        $currentPage = $this->getMonitoringTablePage('shortcode_monitoring_page');
        $search = $this->getMonitoringWebsiteSearchTerm();
        $unassignedSearch = $this->getMonitoringWebsiteSearchTerm('shortcode_unassigned_site_search');
        $processPage = $scheduler->getSiteProcessesPage($currentPage, $perPage, $search);
        $processes = $processPage['processes'];
        $totalItems = (int)($processPage['total'] ?? 0);
        $unassignedPage = $scheduler->getUnassignedActiveSiteProcessesPage(
            $this->getMonitoringTablePage('shortcode_unassigned_monitoring_page'),
            $perPage,
            $unassignedSearch
        );
        $monitoringUrl = add_query_arg(
            [
                'page' => $this->getMonitoringSlug(),
                'monitoring_tab' => 'shortcode-block',
            ],
            admin_url('admin.php')
        );

        echo '<section class="rrze-msm-widget rrze-msm-widget-span-12">';
        echo '<header class="rrze-msm-widget-header"><h2>' . esc_html__('Website shortcode and block analyses', 'rrze-multisite-manager') . '</h2></header>';

        if (empty($processes)) {
            echo '<div class="notice notice-info inline"><p>' . esc_html__('There are currently no scheduled shortcode or block analysis tasks.', 'rrze-multisite-manager') . '</p></div>';
        } else {
            $selectionFormId = wp_unique_id('rrze-msm-remove-shortcode-block-sites-');
            echo '<form id="' . esc_attr($selectionFormId) . '" method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_remove_selected_shortcode_block_analysis_sites')) . '">';
            wp_nonce_field('rrze_multisite_manager_remove_selected_shortcode_block_analysis_sites');
            echo '</form>';
            echo '<div class="rrze-msm-site-table-wrap rrze-msm-server-paginated" data-table-id="monitoring-shortcode-block" data-sort-key="url" data-sort-direction="asc">';
            echo '<div class="tablenav top">';
            $this->renderSelectedSiteBulkActions($selectionFormId, 'top', 'remove', __('Remove selected tasks', 'rrze-multisite-manager'));
            echo '<div class="alignleft actions">';
            echo '</div><div class="alignright">';
            $this->renderMonitoringWebsiteSearchForm($search, 'rrze-msm-search-monitoring-shortcode-block', 'shortcode-block');
            echo '</div><br class="clear"></div>';
            echo '<table class="widefat striped rrze-msm-table"><caption class="screen-reader-text">' . esc_html__('Website shortcode and block analyses', 'rrze-multisite-manager') . '</caption><thead><tr>';
            echo '<th class="check-column"><label class="screen-reader-text" for="' . esc_attr($selectionFormId) . '-all">' . esc_html__('Select all visible websites', 'rrze-multisite-manager') . '</label><input type="checkbox" class="rrze-msm-select-visible-sites" id="' . esc_attr($selectionFormId) . '-all"></th>';
            echo '<th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="url" data-sort-direction="asc"><span>' . esc_html__('Site', 'rrze-multisite-manager') . '</span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>';
            echo '<th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="status" data-sort-direction="asc"><span>' . esc_html__('Status', 'rrze-multisite-manager') . '</span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>';
            echo '<th>' . esc_html__('Execution', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('Start', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('Shortcodes', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('Blocks', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('Runtime', 'rrze-multisite-manager') . '</th>';
            echo '<th><button type="button" class="rrze-msm-site-table-sort" data-sort-key="last-run" data-sort-direction="desc"><span>' . esc_html__('Last completed', 'rrze-multisite-manager') . '</span><span class="rrze-msm-site-table-sort-indicator" aria-hidden="true"></span></button></th>';
            echo '<th>' . esc_html__('Next run', 'rrze-multisite-manager') . '</th>';
            echo '<th class="rrze-msm-col-actions">' . esc_html__('Action', 'rrze-multisite-manager') . '</th>';
            echo '</tr></thead><tbody>';

            foreach ($processes as $process) {
                $siteId = (int)($process['site_id'] ?? 0);
                $statusKey = (string)($process['status_key'] ?? 'not_scheduled');
                $lastFinishedAt = (string)($process['last_finished_at'] ?? '');
                $lastRunTimestamp = $lastFinishedAt !== '' ? (int)strtotime($lastFinishedAt . ' UTC') : 0;
                echo '<tr data-sort-name="' . esc_attr(strtolower((string)($process['name'] ?? ''))) . '" data-sort-url="' . esc_attr(strtolower((string)($process['url'] ?? ''))) . '" data-sort-status="' . esc_attr(strtolower((string)($process['status'] ?? ''))) . '" data-sort-last-run="' . esc_attr((string)$lastRunTimestamp) . '" data-site-status="' . esc_attr((string)($process['website_status_key'] ?? 'inactive')) . '">';
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- getSiteSelectionCell() escapes all values.
                echo $this->getSiteSelectionCell($siteId, (string)($process['name'] ?? ($process['url'] ?? '')), $selectionFormId);
                echo '<td class="rrze-msm-monitoring-site-url">';
                echo '<div class="rrze-msm-monitoring-site-identity"><strong>' . esc_html((string)($process['name'] ?? ($process['url'] ?? ''))) . '</strong><br><span>' . esc_html((string)($process['url'] ?? '')) . '</span>';
                $cronSiteId = in_array(($process['assignment_mode'] ?? ''), ['small-batch', 'medium-batch', 'large-batch', 'batch'], true)
                    ? (int)get_main_site_id(get_current_network_id())
                    : $siteId;
                $cronHook = in_array(($process['assignment_mode'] ?? ''), ['small-batch', 'medium-batch', 'large-batch', 'batch'], true)
                    ? $this->config->getShortcodeBlockAnalysisBatchHook()
                    : $this->config->getShortcodeBlockAnalysisHook();
                $this->renderMonitoringSiteHoverLinks($siteId, $this->getSiteShortcodeBlockAnalysisPageUrl($siteId), __('Shortcodes and Blocks', 'rrze-multisite-manager'), $cronSiteId, $cronHook);
                echo '</div>';
                echo '</td>';
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderScheduledJobStatusHtml() escapes all values.
                echo '<td>' . $this->renderScheduledJobStatusHtml($process);
                if (!empty($process['last_error'])) {
                    echo '<br><span>' . esc_html((string)$process['last_error']) . '</span>';
                }
                echo '</td>';
                $assignmentMode = (string)($process['assignment_mode'] ?? 'unassigned');
                $assignmentLabel = $assignmentMode === 'small-batch'
                    ? __('Small shared batch', 'rrze-multisite-manager')
                    : ($assignmentMode === 'medium-batch'
                        ? __('Medium shared batch', 'rrze-multisite-manager')
                        : ($assignmentMode === 'large-batch'
                            ? __('Large shared batch', 'rrze-multisite-manager')
                            : ($assignmentMode === 'site'
                                ? __('Individual schedule', 'rrze-multisite-manager')
                                : __('Not assigned', 'rrze-multisite-manager'))));
                echo '<td>' . esc_html($assignmentLabel) . '</td>';
                echo '<td>' . esc_html($this->formatMonitoringTimestamp((string)($process['last_started_at'] ?? ''))) . '</td>';
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderAnalysisPhaseCell() escapes all values.
                echo $this->renderAnalysisPhaseCell((array)($process['phases'] ?? []), 'shortcodes', true);
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderAnalysisPhaseCell() escapes all values.
                echo $this->renderAnalysisPhaseCell((array)($process['phases'] ?? []), 'blocks', true);
                $runtimeSeconds = $process['last_runtime_seconds'] ?? null;
                $runtimeLabel = $runtimeSeconds === null || $lastFinishedAt === ''
                    ? __('-', 'rrze-multisite-manager')
                    : ((float)$runtimeSeconds < 1 ? __('<1 sec.', 'rrze-multisite-manager') : $this->formatProcessDuration((int)$runtimeSeconds));
                echo '<td>' . esc_html($runtimeLabel) . '</td>';
                echo '<td>' . esc_html($this->formatProcessTimestamp((string)($process['last_finished_at'] ?? ''))) . '</td>';
                $batchRunState = (string)($process['batch_run_state'] ?? '');
                echo '<td>' . esc_html($batchRunState === 'stopped'
                    ? __('Stopped', 'rrze-multisite-manager')
                    : $this->formatScheduledTimestamp((int)($process['next_run_timestamp'] ?? 0))) . '</td>';
                echo '<td class="rrze-msm-col-actions">';

                if (empty($process['is_active'])) {
                    echo '&mdash;';
                } elseif (!empty($process['is_running'])) {
                    echo esc_html__('Running', 'rrze-multisite-manager');
                } elseif ($assignmentMode === 'site') {
                    $hasSuccessfulRun = $statusKey === 'ok'
                        && (int)($process['next_run_timestamp'] ?? 0) > time();
                    echo '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_request_shortcode_block_analysis')) . '">';
                    echo '<input type="hidden" name="site_id" value="' . esc_attr((string)$siteId) . '">';
                    echo '<input type="hidden" name="redirect_to" value="' . esc_url($monitoringUrl) . '">';
                    wp_nonce_field('rrze_msm_request_shortcode_block_analysis_' . $siteId);
                    echo '<button type="submit" class="button button-secondary">' . esc_html($hasSuccessfulRun ? __('Start now', 'rrze-multisite-manager') : __('Start', 'rrze-multisite-manager')) . '</button>';
                    echo '</form>';
                } elseif (in_array($assignmentMode, ['small-batch', 'medium-batch', 'large-batch', 'batch'], true) && ($statusKey === 'error' || !empty($process['last_error']))) {
                    echo '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_request_shortcode_block_analysis')) . '">';
                    echo '<input type="hidden" name="site_id" value="' . esc_attr((string)$siteId) . '">';
                    echo '<input type="hidden" name="redirect_to" value="' . esc_url($monitoringUrl) . '">';
                    echo '<input type="hidden" name="restart_as_individual" value="1">';
                    wp_nonce_field('rrze_msm_request_shortcode_block_analysis_' . $siteId);
                    echo '<button type="submit" class="button button-secondary">' . esc_html__('Restart as individual task', 'rrze-multisite-manager') . '</button>';
                    echo '</form>';
                } else {
                    echo '&mdash;';
                }

                echo '</td></tr>';
            }

            echo '</tbody><tfoot><tr>';
            echo '<th class="check-column"><label class="screen-reader-text" for="' . esc_attr($selectionFormId) . '-all-bottom">' . esc_html__('Select all visible websites', 'rrze-multisite-manager') . '</label><input type="checkbox" class="rrze-msm-select-visible-sites" id="' . esc_attr($selectionFormId) . '-all-bottom"></th>';
            echo '<th>' . esc_html__('Site', 'rrze-multisite-manager') . '</th><th>' . esc_html__('Status', 'rrze-multisite-manager') . '</th><th>' . esc_html__('Execution', 'rrze-multisite-manager') . '</th><th>' . esc_html__('Start', 'rrze-multisite-manager') . '</th><th>' . esc_html__('Shortcodes', 'rrze-multisite-manager') . '</th><th>' . esc_html__('Blocks', 'rrze-multisite-manager') . '</th><th>' . esc_html__('Runtime', 'rrze-multisite-manager') . '</th><th>' . esc_html__('Last completed', 'rrze-multisite-manager') . '</th><th>' . esc_html__('Next run', 'rrze-multisite-manager') . '</th><th class="rrze-msm-col-actions">' . esc_html__('Action', 'rrze-multisite-manager') . '</th>';
            echo '</tr></tfoot></table>';
            echo '<div class="tablenav bottom">';
            $this->renderSelectedSiteBulkActions($selectionFormId, 'bottom', 'remove', __('Remove selected tasks', 'rrze-multisite-manager'));
            echo '<br class="clear"></div>';
            $this->renderMonitoringTablePagination('shortcode_monitoring_page', $currentPage, $totalItems, $perPage, 'shortcode-block');
            echo '</div>';
            echo '<div class="rrze-msm-site-actions">';
            foreach (['small-batch', 'medium-batch', 'large-batch'] as $batchMode) {
                if ($scheduler->isBatchRunning($batchMode)) {
                    $this->renderStopShortcodeBlockAnalysisBatchForm($batchMode);
                } elseif ($scheduler->canStartBatchNow($batchMode)) {
                    $this->renderStartSharedBatchForm('shortcode-block', $batchMode);
                }
            }
            $this->renderWebsiteAnalysisTaskRemovalForm('shortcode-block');
            echo '</div>';
        }

        echo '</section>';
        $this->renderUnassignedShortcodeBlockMonitoringTable($unassignedPage, $perPage, $unassignedSearch, $monitoringUrl);
    }

    /** @param array{processes: array<int, array<string, mixed>>, total: int} $processPage */
    protected function renderUnassignedShortcodeBlockMonitoringTable(array $processPage, int $perPage, string $search, string $monitoringUrl): void {
        $processes = $processPage['processes'] ?? [];
        $totalItems = (int)($processPage['total'] ?? 0);
        $currentPage = $this->getMonitoringTablePage('shortcode_unassigned_monitoring_page');

        if (empty($processes) && $totalItems === 0 && $search === '') {
            return;
        }

        echo '<section class="rrze-msm-widget rrze-msm-widget-span-12">';
        echo '<header class="rrze-msm-widget-header"><h2>' . esc_html__('Websites without a scheduled shortcode or block analysis', 'rrze-multisite-manager') . '</h2></header>';
        echo '<p>' . esc_html__('These active websites have no scheduled shortcode or block analysis. Setup assigns them to the small, medium, or large shared batch, or to an individual schedule, based on their post and page count; a completed runtime can move them to a higher class later.', 'rrze-multisite-manager') . '</p>';

        if (empty($processes)) {
            echo '<div class="tablenav top"><div class="alignright">';
            $this->renderMonitoringWebsiteSearchForm($search, 'rrze-msm-search-unscheduled-shortcode-block-sites', 'shortcode-block', 'shortcode_unassigned_site_search');
            echo '</div><br class="clear"></div>';
            echo '<p>' . esc_html__('No active websites without a scheduled shortcode or block analysis were found.', 'rrze-multisite-manager') . '</p>';
        } else {
            $selectionFormId = wp_unique_id('rrze-msm-select-shortcode-block-sites-');
            echo '<form id="' . esc_attr($selectionFormId) . '" method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_schedule_selected_shortcode_block_analysis_sites')) . '">';
            wp_nonce_field('rrze_multisite_manager_schedule_selected_shortcode_block_analysis_sites');
            echo '</form>';
            echo '<div class="tablenav top"><div class="alignright">';
            $this->renderMonitoringWebsiteSearchForm($search, 'rrze-msm-search-unscheduled-shortcode-block-sites', 'shortcode-block', 'shortcode_unassigned_site_search');
            echo '</div>';
            $this->renderSelectedSiteBulkActions($selectionFormId, 'top');
            echo '</div>';
            echo '<table class="widefat striped rrze-msm-table"><caption class="screen-reader-text">' . esc_html__('Websites without a scheduled shortcode or block analysis', 'rrze-multisite-manager') . '</caption><thead><tr>';
            echo '<th class="check-column"><label class="screen-reader-text" for="' . esc_attr($selectionFormId) . '-all">' . esc_html__('Select all visible websites', 'rrze-multisite-manager') . '</label><input type="checkbox" class="rrze-msm-select-visible-sites" id="' . esc_attr($selectionFormId) . '-all"></th>';
            echo '<th>' . esc_html__('Site', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('Assignment', 'rrze-multisite-manager') . '</th>';
            echo '<th class="rrze-msm-col-actions">' . esc_html__('Action', 'rrze-multisite-manager') . '</th>';
            echo '</tr></thead><tbody>';

            foreach ($processes as $process) {
                $siteId = (int)($process['site_id'] ?? 0);
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- getSiteSelectionCell() escapes all values.
                echo '<tr>' . $this->getSiteSelectionCell($siteId, (string)($process['name'] ?? ($process['url'] ?? '')), $selectionFormId) . '<td class="rrze-msm-monitoring-site-url"><strong>' . esc_html((string)($process['name'] ?? ($process['url'] ?? ''))) . '</strong><br><span>' . esc_html((string)($process['url'] ?? '')) . '</span></td>';
                echo '<td><span class="rrze-msm-badge rrze-msm-badge-neutral">' . esc_html__('Not scheduled', 'rrze-multisite-manager') . '</span></td>';
                echo '<td class="rrze-msm-col-actions"><form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_request_shortcode_block_analysis')) . '">';
                echo '<input type="hidden" name="site_id" value="' . esc_attr((string)$siteId) . '">';
                echo '<input type="hidden" name="redirect_to" value="' . esc_url($monitoringUrl) . '">';
                wp_nonce_field('rrze_msm_request_shortcode_block_analysis_' . $siteId);
                echo '<button type="submit" class="button button-secondary">' . esc_html__('Set up analysis', 'rrze-multisite-manager') . '</button>';
                echo '</form></td></tr>';
            }

            echo '</tbody><tfoot><tr>';
            echo '<th class="check-column"><label class="screen-reader-text" for="' . esc_attr($selectionFormId) . '-all-bottom">' . esc_html__('Select all visible websites', 'rrze-multisite-manager') . '</label><input type="checkbox" class="rrze-msm-select-visible-sites" id="' . esc_attr($selectionFormId) . '-all-bottom"></th>';
            echo '<th>' . esc_html__('Site', 'rrze-multisite-manager') . '</th><th>' . esc_html__('Assignment', 'rrze-multisite-manager') . '</th><th class="rrze-msm-col-actions">' . esc_html__('Action', 'rrze-multisite-manager') . '</th>';
            echo '</tr></tfoot></table>';
            echo '<div class="tablenav bottom">';
            $this->renderSelectedSiteBulkActions($selectionFormId, 'bottom');
            echo '<br class="clear"></div>';
            $this->renderMonitoringTablePagination('shortcode_unassigned_monitoring_page', $currentPage, $totalItems, $perPage, 'shortcode-block');
        }

        echo '<div class="rrze-msm-site-actions">';
        $this->renderAnalysisScheduleInitializationDialog(
            'shortcode-block',
                __('Reschedule shortcode and block analysis tasks for websites without a schedule', 'rrze-multisite-manager'),
                __('Shortcode and block analysis tasks will be created for all active websites that do not yet have a scheduled task.', 'rrze-multisite-manager'),
            __('I understand that analysis tasks will be scheduled for websites without a schedule.', 'rrze-multisite-manager')
        );
        echo '</div>';
        echo '<p class="description">' . esc_html__('Only active websites can be selected for analysis tasks.', 'rrze-multisite-manager') . '</p>';
        echo '</section>';
    }

    protected function renderMonitoringSiteHoverLinks(int $siteId, string $analysisUrl, string $analysisLabel, int $cronSiteId = 0, string $cronSearch = 'rrze_msm'): void {
        echo '<div class="row-actions">';
        echo '<span class="rrze-msm-row-action-dashboard"><a href="' . esc_url(get_admin_url($siteId)) . '">' . esc_html__('Dashboard', 'rrze-multisite-manager') . '</a></span>';
        echo ' | ';
        echo '<span class="rrze-msm-row-action-details"><a href="' . esc_url($this->getSiteDetailsPageUrl($siteId)) . '">' . esc_html__('Details', 'rrze-multisite-manager') . '</a></span>';
        echo ' | ';
        echo '<span class="rrze-msm-row-action-analysis"><a href="' . esc_url($analysisUrl) . '">' . esc_html($analysisLabel) . '</a></span>';
        $crontrolUrl = $this->getSiteCrontrolUrl($cronSiteId > 0 ? $cronSiteId : $siteId, $cronSearch);

        if ($crontrolUrl !== '') {
            echo ' | ';
            echo '<span class="rrze-msm-row-action-crontrol"><a href="' . esc_url($crontrolUrl) . '">' . esc_html__('WP Crontrol Events', 'rrze-multisite-manager') . '</a></span>';
        }

        echo '</div>';
    }

    protected function getSiteCrontrolUrl(int $siteId, string $search = 'rrze_msm'): string {
        $pluginFile = 'wp-crontrol/wp-crontrol.php';
        $networkPlugins = get_site_option('active_sitewide_plugins', []);
        $networkActive = (function_exists('is_plugin_active_for_network') && is_plugin_active_for_network($pluginFile))
            || (is_array($networkPlugins) && array_key_exists($pluginFile, $networkPlugins));

        if (!$networkActive && !in_array($pluginFile, (array)get_blog_option($siteId, 'active_plugins', []), true)) {
            return '';
        }

        return add_query_arg(
            [
                'page' => 'wp-crontrol',
                's' => sanitize_text_field($search),
            ],
            get_admin_url($siteId, 'tools.php')
        );
    }

    protected function renderWebsiteAnalysisTaskRemovalForm(string $analysisType): void {
        $isStorage = $analysisType === 'storage';
        $label = $isStorage
            ? __('Remove all storage-analysis tasks', 'rrze-multisite-manager')
            : __('Remove all shortcode and block analysis tasks', 'rrze-multisite-manager');
        $warning = $isStorage
            ? __('All scheduled storage-analysis tasks and their temporary central analysis data will be removed. Stored report results remain available.', 'rrze-multisite-manager')
            : __('All scheduled shortcode and block analysis tasks and their stored analysis results will be removed.', 'rrze-multisite-manager');
        $this->renderAnalysisTaskRemovalAjaxDialog($analysisType, $label, $warning);
    }

    protected function renderAnalysisTaskRemovalAjaxDialog(string $analysisType, string $label, string $warning, bool $useToolSwitch = false): void {
        $modalId = wp_unique_id('rrze-msm-analysis-task-removal-');
        if ($useToolSwitch) {
            $this->renderMonitoringToolSwitch($label, 'button', 'rrze-msm-open-analysis-task-removal-dialog', ['data-dialog-id' => $modalId]);
        } else {
            echo '<button type="button" class="button button-secondary rrze-msm-open-analysis-task-removal-dialog" data-dialog-id="' . esc_attr($modalId) . '">' . esc_html($label) . '</button>';
        }
        echo '<dialog class="rrze-msm-task-removal-dialog rrze-msm-analysis-task-removal-dialog" id="' . esc_attr($modalId) . '" data-analysis-type="' . esc_attr($analysisType) . '" data-ajax-url="' . esc_url(admin_url('admin-ajax.php')) . '" data-nonce="' . esc_attr(wp_create_nonce('rrze_msm_analysis_task_removal')) . '" data-running-text="' . esc_attr__('Cleanup in progress.', 'rrze-multisite-manager') . '" data-completed-text="' . esc_attr__('Cleanup completed.', 'rrze-multisite-manager') . '" data-failed-text="' . esc_attr__('The cleanup request failed. You can reopen this dialog to continue.', 'rrze-multisite-manager') . '" aria-labelledby="' . esc_attr($modalId) . '-title">';
        echo '<h3 id="' . esc_attr($modalId) . '-title">' . esc_html($label) . '</h3><p class="rrze-msm-modal-text">' . esc_html($warning) . '</p>';
        echo '<p class="rrze-msm-modal-text" data-analysis-task-removal-status></p>';
        echo '<p data-analysis-task-removal-progress hidden><strong>' . esc_html__('Processed websites:', 'rrze-multisite-manager') . '</strong> <span data-analysis-task-removal-processed>0</span> / <span data-analysis-task-removal-total>0</span><br><strong>' . esc_html__('Removed tasks:', 'rrze-multisite-manager') . '</strong> <span data-analysis-task-removal-removed>0</span></p>';
        echo '<label class="rrze-msm-modal-checkbox" data-analysis-task-removal-confirmation><input type="checkbox" data-analysis-task-removal-confirm><span>' . esc_html__('I understand that the scheduled tasks will be removed.', 'rrze-multisite-manager') . '</span></label>';
        echo '<div class="rrze-msm-modal-actions"><button type="button" class="button button-secondary" data-analysis-task-removal-close onclick="' . esc_attr("document.getElementById('{$modalId}').close();") . '">' . esc_html__('Cancel', 'rrze-multisite-manager') . '</button><button type="button" class="button button-secondary rrze-msm-button-danger" data-analysis-task-removal-start disabled>' . esc_html($label) . '</button><button type="button" class="button button-secondary" data-analysis-task-removal-reload hidden>' . esc_html__('Reload page', 'rrze-multisite-manager') . '</button></div></dialog>';
    }

    protected function renderStartSharedBatchForm(string $analysisType, string $batchMode = ''): void {
        $modalId = wp_unique_id('rrze-msm-start-shared-batch-');
        $isClassifiedBatch = in_array($batchMode, ['small-batch', 'medium-batch', 'large-batch'], true);
        $label = $isClassifiedBatch
            ? ($batchMode === 'large-batch'
                ? __('Start large shared batch', 'rrze-multisite-manager')
                : ($batchMode === 'medium-batch' ? __('Start medium shared batch', 'rrze-multisite-manager') : __('Start small shared batch', 'rrze-multisite-manager')))
            : __('Start shared batches early', 'rrze-multisite-manager');
        $warning = $isClassifiedBatch
            ? ($batchMode === 'large-batch'
                ? __('Start the large shared batch now for all websites assigned to it?', 'rrze-multisite-manager')
                : ($batchMode === 'medium-batch' ? __('Start the medium shared batch now for all websites assigned to it?', 'rrze-multisite-manager') : __('Start the small shared batch now for all websites assigned to it?', 'rrze-multisite-manager')))
            : __('Start the shared batch now for all websites assigned to it?', 'rrze-multisite-manager');
        echo '<button type="button" class="button button-secondary" onclick="' . esc_attr("document.getElementById('{$modalId}').showModal();") . '">' . esc_html($label) . '</button>';
        echo '<dialog class="rrze-msm-task-removal-dialog" id="' . esc_attr($modalId) . '"><h3>' . esc_html($label) . '</h3><p class="rrze-msm-modal-text">' . esc_html($warning) . '</p>';
        echo '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_start_shared_analysis_batch')) . '"><input type="hidden" name="analysis_type" value="' . esc_attr($analysisType) . '"><input type="hidden" name="batch_mode" value="' . esc_attr($batchMode) . '">';
        wp_nonce_field('rrze_multisite_manager_start_shared_analysis_batch_' . $analysisType . '_' . $batchMode);
        echo '<label class="rrze-msm-modal-checkbox"><input type="checkbox" name="confirm_start_shared_batch" value="1" required><span>' . esc_html__('I understand that all websites in the shared batch will be started now.', 'rrze-multisite-manager') . '</span></label>';
        echo '<div class="rrze-msm-modal-actions"><button type="button" class="button button-secondary" onclick="' . esc_attr("document.getElementById('{$modalId}').close();") . '">' . esc_html__('Cancel', 'rrze-multisite-manager') . '</button><button type="submit" class="button button-secondary">' . esc_html($label) . '</button></div></form></dialog>';
    }

    protected function renderStopStorageAnalysisBatchForm(string $batchMode): void {
        $label = $batchMode === 'large-batch'
            ? __('Stop large shared batch', 'rrze-multisite-manager')
            : ($batchMode === 'medium-batch' ? __('Stop medium shared batch', 'rrze-multisite-manager') : __('Stop small shared batch', 'rrze-multisite-manager'));
        $modalId = wp_unique_id('rrze-msm-stop-storage-batch-');
        echo '<button type="button" class="button button-secondary" onclick="' . esc_attr("document.getElementById('{$modalId}').showModal();") . '">' . esc_html($label) . '</button>';
        echo '<dialog class="rrze-msm-task-removal-dialog" id="' . esc_attr($modalId) . '"><h3>' . esc_html($label) . '</h3><p class="rrze-msm-modal-text">' . esc_html__('Stops the current website, clears the queued continuation, and removes this batch’s recurring Cron event. The website assignment remains available so you can start the batch again later.', 'rrze-multisite-manager') . '</p>';
        echo '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_stop_storage_analysis_batch')) . '"><input type="hidden" name="batch_mode" value="' . esc_attr($batchMode) . '">';
        wp_nonce_field('rrze_multisite_manager_stop_storage_analysis_batch_' . $batchMode);
        echo '<label class="rrze-msm-modal-checkbox"><input type="checkbox" name="confirm_stop_storage_batch" value="1" required><span>' . esc_html__('I understand that this shared batch will not restart automatically.', 'rrze-multisite-manager') . '</span></label>';
        echo '<div class="rrze-msm-modal-actions"><button type="button" class="button button-secondary" onclick="' . esc_attr("document.getElementById('{$modalId}').close();") . '">' . esc_html__('Cancel', 'rrze-multisite-manager') . '</button><button type="submit" class="button button-secondary rrze-msm-button-danger">' . esc_html($label) . '</button></div></form></dialog>';
    }

    protected function renderStopShortcodeBlockAnalysisBatchForm(string $batchMode): void {
        $label = $batchMode === 'large-batch'
            ? __('Stop large shared batch', 'rrze-multisite-manager')
            : ($batchMode === 'medium-batch' ? __('Stop medium shared batch', 'rrze-multisite-manager') : __('Stop small shared batch', 'rrze-multisite-manager'));
        $modalId = wp_unique_id('rrze-msm-stop-shortcode-block-batch-');
        echo '<button type="button" class="button button-secondary" onclick="' . esc_attr("document.getElementById('{$modalId}').showModal();") . '">' . esc_html($label) . '</button>';
        echo '<dialog class="rrze-msm-task-removal-dialog" id="' . esc_attr($modalId) . '"><h3>' . esc_html($label) . '</h3><p class="rrze-msm-modal-text">' . esc_html__('Stops the active website analysis, clears queued continuations, and removes this batch’s recurring Cron event. Website assignments remain available so you can start the batch again later.', 'rrze-multisite-manager') . '</p>';
        echo '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_stop_shortcode_block_analysis_batch')) . '"><input type="hidden" name="batch_mode" value="' . esc_attr($batchMode) . '">';
        wp_nonce_field('rrze_multisite_manager_stop_shortcode_block_analysis_batch_' . $batchMode);
        echo '<label class="rrze-msm-modal-checkbox"><input type="checkbox" name="confirm_stop_shortcode_block_batch" value="1" required><span>' . esc_html__('I understand that this shared batch will not restart automatically.', 'rrze-multisite-manager') . '</span></label>';
        echo '<div class="rrze-msm-modal-actions"><button type="button" class="button button-secondary" onclick="' . esc_attr("document.getElementById('{$modalId}').close();") . '">' . esc_html__('Cancel', 'rrze-multisite-manager') . '</button><button type="submit" class="button button-secondary rrze-msm-button-danger">' . esc_html($label) . '</button></div></form></dialog>';
    }

    protected function renderAnalysisScheduleInitializationDialog(string $analysisType, string $label, string $warning, string $confirmationText): void {
        $modalId = wp_unique_id('rrze-msm-schedule-initialization-');
        $openDialog = "document.getElementById('{$modalId}').showModal();";
        $closeDialog = "document.getElementById('{$modalId}').close();";

        echo '<button type="button" class="button button-secondary rrze-msm-open-schedule-initialization-dialog" data-dialog-id="' . esc_attr($modalId) . '">' . esc_html($label) . '</button>';
        echo '<dialog class="rrze-msm-task-removal-dialog rrze-msm-schedule-initialization-dialog" id="' . esc_attr($modalId) . '" data-analysis-type="' . esc_attr($analysisType) . '" data-ajax-url="' . esc_url(admin_url('admin-ajax.php')) . '" data-nonce="' . esc_attr(wp_create_nonce('rrze_msm_analysis_schedule_initialization')) . '" data-running-text="' . esc_attr__('Setup in progress.', 'rrze-multisite-manager') . '" data-completed-text="' . esc_attr__('Setup completed.', 'rrze-multisite-manager') . '" data-failed-text="' . esc_attr__('The setup request failed. You can reopen this dialog to continue.', 'rrze-multisite-manager') . '" aria-labelledby="' . esc_attr($modalId) . '-title">';
        echo '<h3 id="' . esc_attr($modalId) . '-title">' . esc_html($label) . '</h3>';
        echo '<p class="rrze-msm-modal-text">' . esc_html($warning) . '</p>';
        echo '<p class="rrze-msm-modal-text">' . esc_html__('The complete network is processed in groups of 25 websites. The setup batches are not run via Cron.', 'rrze-multisite-manager') . '</p>';
        echo '<div class="rrze-msm-schedule-initialization-progress" hidden aria-live="polite">';
        echo '<p data-schedule-initialization-status></p>';
        echo '<p><strong>' . esc_html__('Processed websites:', 'rrze-multisite-manager') . '</strong> <span data-schedule-initialization-processed>0</span> / <span data-schedule-initialization-total>0</span><br><strong>' . esc_html__('Created tasks:', 'rrze-multisite-manager') . '</strong> <span data-schedule-initialization-created>0</span></p>';
        echo '</div>';
        echo '<label class="rrze-msm-modal-checkbox" data-schedule-initialization-confirmation><input type="checkbox" data-schedule-initialization-confirm><span>' . esc_html($confirmationText) . '</span></label>';
        echo '<div class="rrze-msm-modal-actions">';
        echo '<button type="button" class="button button-secondary" data-schedule-initialization-close data-close-label="' . esc_attr__('Close', 'rrze-multisite-manager') . '" onclick="' . esc_attr($closeDialog) . '">' . esc_html__('Cancel', 'rrze-multisite-manager') . '</button>';
        echo '<button type="button" class="button button-secondary" data-schedule-initialization-start disabled>' . esc_html__('Start setup', 'rrze-multisite-manager') . '</button>';
        echo '<button type="button" class="button button-secondary" data-schedule-initialization-reload hidden>' . esc_html__('Reload page', 'rrze-multisite-manager') . '</button>';
        echo '</div></dialog>';
    }

    protected function renderTaskRemovalForm(string $action, string $confirmation, string $label, string $warning, string $redirectUrl = '', string $confirmationText = '', bool $isDestructive = true): void {
        $modalId = wp_unique_id('rrze-msm-task-removal-modal-');

        $openDialog = "document.getElementById('{$modalId}').showModal();";
        $closeDialog = "document.getElementById('{$modalId}').close();";

        $this->renderMonitoringToolSwitch($label, 'button', '', ['onclick' => $openDialog]);
        echo '<dialog class="rrze-msm-task-removal-dialog" id="' . esc_attr($modalId) . '" aria-labelledby="' . esc_attr($modalId) . '-title">';
        echo '<h3 id="' . esc_attr($modalId) . '-title">' . esc_html($label) . '</h3>';
        echo '<p class="rrze-msm-modal-text">' . esc_html($warning) . '</p>';
        echo '<form method="post" action="' . esc_url($this->getAdminPostActionUrl($action)) . '">';
        if ($redirectUrl !== '') {
            echo '<input type="hidden" name="redirect_to" value="' . esc_url($redirectUrl) . '">';
        }
        wp_nonce_field($action);
        echo '<label class="rrze-msm-modal-checkbox">';
        echo '<input type="checkbox" name="' . esc_attr($confirmation) . '" value="1" required>';
        echo '<span>' . esc_html($confirmationText !== '' ? $confirmationText : __('I understand that the scheduled tasks will be removed.', 'rrze-multisite-manager')) . '</span>';
        echo '</label>';
        echo '<div class="rrze-msm-modal-actions">';
        echo '<button type="button" class="button button-secondary" onclick="' . esc_attr($closeDialog) . '">' . esc_html__('Cancel', 'rrze-multisite-manager') . '</button>';
        echo '<button type="submit" class="button button-secondary' . ($isDestructive ? ' rrze-msm-button-danger' : '') . '">' . esc_html($label) . '</button>';
        echo '</div></form></dialog>';
    }

    /** @param array<string, string> $attributes */
    protected function renderMonitoringToolSwitch(string $label, string $type, string $classes = '', array $attributes = []): void {
        $labelId = wp_unique_id('rrze-msm-tool-switch-label-');
        $classNames = trim('button button-secondary rrze-msm-tool-switch ' . $classes);

        echo '<div class="rrze-msm-tool-switch-action">';
        echo '<button type="' . esc_attr($type) . '" class="' . esc_attr($classNames) . '" aria-labelledby="' . esc_attr($labelId) . '"';
        foreach ($attributes as $name => $value) {
            if (preg_match('/^(?:data-[a-z0-9-]+|onclick)$/', $name) === 1) {
                echo ' ' . esc_attr($name) . '="' . esc_attr($value) . '"';
            }
        }
        echo '><span class="rrze-msm-tool-switch-light" aria-hidden="true"></span><span class="rrze-msm-tool-switch-dots" aria-hidden="true"></span><span class="rrze-msm-tool-switch-characters" aria-hidden="true"></span><span class="rrze-msm-tool-switch-shine" aria-hidden="true"></span><span class="rrze-msm-tool-switch-shadow" aria-hidden="true"></span></button>';
        echo '<span class="rrze-msm-tool-switch-label" id="' . esc_attr($labelId) . '">' . esc_html($label) . '</span>';
        echo '</div>';
    }

    protected function renderMonitoringToolsTab(): void {
        echo '<section class="rrze-msm-tools-section rrze-msm-tools-section-general">';
        echo '<header class="rrze-msm-tools-section-header"><h2>' . esc_html__('General tools', 'rrze-multisite-manager') . '</h2></header>';
        echo '<div class="rrze-msm-tools-grid">';
        $this->renderWebsiteStatusReportSection();
        echo '</div>';
        echo '</section>';

        echo '<section class="rrze-msm-tools-section">';
        echo '<header class="rrze-msm-tools-section-header"><h2>' . esc_html__('Monitoring and Multisite Manager storage management', 'rrze-multisite-manager') . '</h2></header>';
        echo '<div class="rrze-msm-tools-grid">';
        $this->renderFullDataCleanupSection(new MetricsService($this, $this->config));
        $this->renderDashboardMetricStatisticsCleanupSection();
        $this->renderNetworkMonitoringTaskRemovalSection();
        $this->renderWebsiteAnalysisTaskRemovalSection();
        echo '</div>';
        echo '</section>';
    }

    protected function renderWebsiteStatusReportSection(): void {
        echo '<section class="rrze-msm-widget rrze-msm-tool-card">';
        echo '<header class="rrze-msm-widget-header"><h2>' . esc_html__('Send website status report', 'rrze-multisite-manager') . '</h2></header>';
        echo '<p>' . esc_html__('Creates and sends the website status report immediately. This also works while scheduled reporting is disabled.', 'rrze-multisite-manager') . '</p>';
        echo '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_send_website_status_report')) . '">';
        wp_nonce_field('rrze_multisite_manager_send_website_status_report');
        $this->renderMonitoringToolSwitch(__('Send report email now', 'rrze-multisite-manager'), 'submit');
        echo '</form>';
        echo '</section>';
    }

    protected function renderNetworkMonitoringTaskRemovalSection(): void {
        $actions = [
            [
                'title' => __('Stop dashboard metrics', 'rrze-multisite-manager'),
                'description' => __('Stops the current dashboard-metrics process, removes all of its Cron entries, and disables automatic scheduling. Start it manually under Network-wide to enable it again.', 'rrze-multisite-manager'),
                'action' => 'rrze_multisite_manager_remove_dashboard_metrics_tasks',
                'nonce' => 'rrze_multisite_manager_remove_dashboard_metrics_tasks',
                'confirmation' => 'confirm_dashboard_metrics_task_removal',
                'label' => __('Stop dashboard metrics and remove tasks', 'rrze-multisite-manager'),
            ],
            [
                'title' => __('Stop website availability checks', 'rrze-multisite-manager'),
                'description' => __('Stops the current website-availability process, removes all of its Cron entries, and disables automatic scheduling. Start it manually under Network-wide to enable it again.', 'rrze-multisite-manager'),
                'action' => 'rrze_multisite_manager_remove_monitoring_tasks',
                'nonce' => 'rrze_multisite_manager_remove_monitoring_tasks',
                'confirmation' => 'confirm_monitoring_task_removal',
                'label' => __('Stop availability checks and remove tasks', 'rrze-multisite-manager'),
            ],
        ];

        foreach ($actions as $action) {
            echo '<section class="rrze-msm-widget rrze-msm-tool-card">';
            echo '<header class="rrze-msm-widget-header"><h2>' . esc_html((string)$action['title']) . '</h2></header>';
            echo '<p>' . esc_html((string)$action['description']) . '</p>';
            $this->renderTaskRemovalForm(
                (string)$action['action'],
                (string)$action['confirmation'],
                (string)$action['label'],
                __('This stops the process, removes its scheduled tasks, and keeps automatic scheduling disabled until it is started manually again.', 'rrze-multisite-manager')
            );
            echo '</section>';
        }
    }

    protected function renderWebsiteAnalysisTaskRemovalSection(): void {
        $storageScheduler = new StorageAnalysisSchedulerService(new StorageAnalysisService(new MetricsService($this, $this->config)), $this->config);
        $shortcodeScheduler = new ShortcodeBlockAnalysisSchedulerService($this->config);
        $cleanupStates = [
            __('Storage-analysis task cleanup', 'rrze-multisite-manager') => $storageScheduler->getScheduledTaskRemovalState(),
            __('Shortcode and block analysis task cleanup', 'rrze-multisite-manager') => $shortcodeScheduler->getScheduledTaskRemovalState(),
        ];

        foreach ($cleanupStates as $label => $state) {
            if (empty($state['running'])) {
                continue;
            }

            echo '<section class="rrze-msm-widget rrze-msm-tool-card"><header class="rrze-msm-widget-header"><h2>' . esc_html($label) . '</h2></header>';
            echo '<p>' . esc_html(sprintf(
                /* translators: 1: processed websites, 2: total websites, 3: removed tasks, 4: failed websites. */
                __('Cleanup in progress: %1$d / %2$d websites processed, %3$d tasks removed, %4$d website errors.', 'rrze-multisite-manager'),
                absint($state['processed'] ?? 0),
                absint($state['total'] ?? 0),
                absint($state['removed'] ?? 0),
                absint($state['failed'] ?? 0)
            )) . '</p></section>';
        }

        $actions = [
            [
                'title' => __('Remove storage-analysis tasks', 'rrze-multisite-manager'),
                'description' => __('Removes every scheduled storage-analysis Cron entry and temporary central analysis data for every website. Stored storage reports remain available.', 'rrze-multisite-manager'),
                'action' => 'rrze_multisite_manager_remove_storage_analysis_tasks',
                'nonce' => 'rrze_multisite_manager_remove_storage_analysis_tasks',
                'confirmation' => 'confirm_storage_task_removal',
                'label' => __('Remove all storage-analysis tasks', 'rrze-multisite-manager'),
            ],
            [
                'title' => __('Remove shortcode and block analysis tasks', 'rrze-multisite-manager'),
                'description' => __('Removes every scheduled shortcode and block analysis Cron entry and all stored shortcode and block findings for every website.', 'rrze-multisite-manager'),
                'action' => 'rrze_multisite_manager_remove_shortcode_block_analysis_tasks',
                'nonce' => 'rrze_multisite_manager_remove_shortcode_block_analysis_tasks',
                'confirmation' => 'confirm_shortcode_block_task_removal',
                'label' => __('Remove all shortcode and block analysis tasks', 'rrze-multisite-manager'),
            ],
        ];

        foreach ($actions as $action) {
            echo '<section class="rrze-msm-widget rrze-msm-tool-card">';
            echo '<header class="rrze-msm-widget-header"><h2>' . esc_html((string)$action['title']) . '</h2></header>';
            echo '<p>' . esc_html((string)$action['description']) . '</p>';
            $this->renderAnalysisTaskRemovalAjaxDialog(
                (string)($action['action'] === 'rrze_multisite_manager_remove_storage_analysis_tasks' ? 'storage' : 'shortcode-block'),
                (string)$action['label'],
                (string)$action['description'],
                true
            );
            echo '</section>';
        }
    }

    protected function renderMonitoringOverviewSections(): void {
        $monitoringService = new MonitoringService($this->plugin, $this->config);
        $metricsService = new MetricsService($this, $this->config);
        $processes = array_merge($monitoringService->getProcessesOverview(), $metricsService->getProcessesOverview());
        $runHistory = $monitoringService->getRunHistory();
        $recentEvents = $this->collectMonitoringRecentEvents($runHistory);
        $process = [];
        $run = [];
        $event = [];
        $websiteCount = (int)get_sites(['count' => true]);
        $activeWebsiteCount = (int)get_sites([
            'count' => true,
            'archived' => 0,
            'spam' => 0,
            'deleted' => 0,
        ]);
        $batchSizes = array_values(array_filter(array_map(static fn(array $process): int => (int)($process['batch_size'] ?? 0), $processes)));
        $showProgressColumns = !empty($batchSizes) && $websiteCount > min($batchSizes);

        echo '<section class="rrze-msm-widget rrze-msm-widget-span-12">';
        echo '<header class="rrze-msm-widget-header">';
        echo '<h2>' . esc_html__('Monitoring processes', 'rrze-multisite-manager') . '</h2>';
        echo '</header>';

        if (!empty($processes)) {
            echo '<table class="widefat striped rrze-msm-table"><caption class="screen-reader-text">' . esc_html__('Monitoring processes', 'rrze-multisite-manager') . '</caption>';
            echo '<thead><tr>';
            echo '<th rowspan="2">' . esc_html__('Process', 'rrze-multisite-manager') . '</th>';
            echo '<th rowspan="2">' . esc_html__('Description', 'rrze-multisite-manager') . '</th>';
            echo '<th class="rrze-msm-col-numeric" rowspan="2">' . esc_html__('Sites', 'rrze-multisite-manager') . '</th>';
            echo '<th rowspan="2">' . esc_html__('Status', 'rrze-multisite-manager') . '</th>';
            if ($showProgressColumns) {
                echo '<th class="rrze-msm-col-numeric" rowspan="2">' . esc_html__('Progress', 'rrze-multisite-manager') . '</th>';
            }
            echo '<th colspan="3">' . esc_html__('Last active', 'rrze-multisite-manager') . '</th>';
            echo '<th rowspan="2">' . esc_html__('Next run', 'rrze-multisite-manager') . '</th>';
            echo '<th rowspan="2">' . esc_html__('Action', 'rrze-multisite-manager') . '</th>';
            echo '</tr><tr>';
            echo '<th>' . esc_html__('Start', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('End', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('Duration', 'rrze-multisite-manager') . '</th>';
            echo '</tr></thead><tbody>';

            foreach ($processes as $process) {
                echo '<tr>';
                echo '<td>' . esc_html((string)($process['title'] ?? '')) . '</td>';
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderProcessDescriptionHtml() escapes all values.
                echo '<td>' . $this->renderProcessDescriptionHtml($process) . '</td>';
                $siteCount = isset($process['target_site_count'])
                    ? (int)$process['target_site_count']
                    : (int)($process['last_site_count'] ?? 0);
                echo '<td class="rrze-msm-col-numeric">' . esc_html(number_format_i18n($siteCount)) . '</td>';
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderProcessStatusHtml() escapes all values.
                echo '<td>' . $this->renderProcessStatusHtml($process) . '</td>';
                if ($showProgressColumns) {
                    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderProcessProgressHtml() escapes all values.
                    echo '<td>' . $this->renderProcessProgressHtml($process) . '</td>';
                }
                $finishedAt = (string)($process['finished_at'] ?? '');
                echo '<td>' . esc_html($this->formatProcessTimestamp((string)($process['started_at'] ?? ''))) . '</td>';
                echo '<td>' . esc_html($finishedAt === '' ? '-' : $this->formatProcessTimestamp($finishedAt)) . '</td>';
                echo '<td>' . esc_html($this->formatNetworkProcessDuration($process, $finishedAt !== '')) . '</td>';
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderProcessNextRunHtml() escapes all values.
                echo '<td>' . $this->renderProcessNextRunHtml($process) . '</td>';
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderProcessActionsHtml() escapes all values.
                echo '<td>' . $this->renderProcessActionsHtml($process, $this->getMonitoringPageUrl()) . '</td>';
                echo '</tr>';
            }

            echo '</tbody></table>';
            echo '<div class="rrze-msm-site-actions">';
            $this->renderStopNetworkMonitoringProcessForm('all', __('Stop all network-wide processes', 'rrze-multisite-manager'));
            echo '</div>';
        } else {
            echo '<p>' . esc_html__('There are currently no monitoring processes registered.', 'rrze-multisite-manager') . '</p>';
        }

        $mainSiteId = (int)get_main_site_id(get_current_network_id());
        $crontrolUrl = $this->getSiteCrontrolUrl($mainSiteId);

        echo '<p>' . esc_html__('Total number of websites in the multisite:', 'rrze-multisite-manager') . ' <strong>';
        echo esc_html(sprintf(
            /* translators: 1: total website count, 2: active website count. */
            __('%1$s, of which %2$s are active', 'rrze-multisite-manager'),
            number_format_i18n($websiteCount),
            number_format_i18n($activeWebsiteCount)
        ));
        echo '</strong>.<br>';
        echo esc_html__('Website availability includes all websites unless their status is selected under “Ignore websites” in the availability settings.', 'rrze-multisite-manager');

        if ($crontrolUrl !== '') {
            $crontrolUrl = add_query_arg(
                [
                    'page' => 'wp-crontrol',
                    's' => 'msm',
                ],
                get_admin_url($mainSiteId, 'tools.php')
            );
            echo '<br><a href="' . esc_url($crontrolUrl) . '">' . esc_html__('Check Cron events.', 'rrze-multisite-manager') . '</a>';
        }

        echo '</p>';

        echo '</section>';

        echo '<section class="rrze-msm-widget rrze-msm-widget-span-12">';
        echo '<header class="rrze-msm-widget-header">';
        echo '<h2>' . esc_html__('Last monitoring runs', 'rrze-multisite-manager') . '</h2>';
        echo '<p>' . esc_html__('This is the run log of the last complete monitoring passes, including notable status changes and technical issues.', 'rrze-multisite-manager') . '</p>';
        echo '</header>';

        if (!empty($runHistory)) {
            echo '<table class="widefat striped rrze-msm-table"><caption class="screen-reader-text">' . esc_html__('Last monitoring runs', 'rrze-multisite-manager') . '</caption>';
            echo '<thead><tr>';
            echo '<th>' . esc_html__('Start', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('End', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('Duration', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('Trigger', 'rrze-multisite-manager') . '</th>';
            echo '<th class="rrze-msm-col-numeric">' . esc_html__('Sites checked', 'rrze-multisite-manager') . '</th>';
            echo '<th class="rrze-msm-col-numeric">' . esc_html__('Status change', 'rrze-multisite-manager') . '</th>';
            echo '<th class="rrze-msm-col-numeric">' . esc_html__('DNS issues', 'rrze-multisite-manager') . '</th>';
            echo '<th class="rrze-msm-col-numeric">' . esc_html__('HTTP problems', 'rrze-multisite-manager') . '</th>';
            echo '<th class="rrze-msm-col-numeric">' . esc_html__('DNS missing', 'rrze-multisite-manager') . '</th>';
            echo '<th class="rrze-msm-col-numeric">' . esc_html__('Not reachable', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('Details', 'rrze-multisite-manager') . '</th>';
            echo '</tr></thead><tbody>';

            foreach ($runHistory as $run) {
                echo '<tr>';
                echo '<td>' . esc_html($this->formatProcessTimestamp((string)($run['started_at'] ?? ''))) . '</td>';
                echo '<td>' . esc_html($this->formatProcessTimestamp((string)($run['finished_at'] ?? ''))) . '</td>';
                echo '<td>' . esc_html($this->formatProcessDuration($this->calculateTimestampDuration((string)($run['started_at'] ?? ''), (string)($run['finished_at'] ?? '')))) . '</td>';
                echo '<td>' . esc_html((string)($run['trigger'] ?? '')) . '</td>';
                echo '<td class="rrze-msm-col-numeric">' . esc_html(number_format_i18n((int)($run['checked_sites'] ?? 0))) . '</td>';
                echo '<td class="rrze-msm-col-numeric">' . esc_html(number_format_i18n((int)($run['status_changes'] ?? 0))) . '</td>';
                echo '<td class="rrze-msm-col-numeric">' . esc_html(number_format_i18n((int)($run['dns_issues'] ?? 0))) . '</td>';
                echo '<td class="rrze-msm-col-numeric">' . esc_html(number_format_i18n((int)($run['http_issues'] ?? 0))) . '</td>';
                echo '<td class="rrze-msm-col-numeric">' . esc_html(number_format_i18n((int)($run['dns_missing_sites'] ?? 0))) . '</td>';
                echo '<td class="rrze-msm-col-numeric">' . esc_html(number_format_i18n((int)($run['unreachable_sites'] ?? 0))) . '</td>';
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderMonitoringRunDetailsHtml() escapes all values.
                echo '<td>' . $this->renderMonitoringRunDetailsHtml($run) . '</td>';
                echo '</tr>';
            }

            echo '</tbody></table>';
        } else {
            echo '<p>' . esc_html__('No complete monitoring run has been logged yet.', 'rrze-multisite-manager') . '</p>';
        }

        echo '</section>';

        echo '<section class="rrze-msm-widget rrze-msm-widget-span-12">';
        echo '<header class="rrze-msm-widget-header">';
        echo '<h2>' . esc_html__('Most recently detected issues', 'rrze-multisite-manager') . '</h2>';
        echo '<p>' . esc_html__('Compact history of the latest status changes and technical issues logged by monitoring.', 'rrze-multisite-manager') . '</p>';
        echo '</header>';

        if (!empty($recentEvents)) {
            echo '<table class="widefat striped rrze-msm-table"><caption class="screen-reader-text">' . esc_html__('Most recently detected issues', 'rrze-multisite-manager') . '</caption>';
            echo '<thead><tr>';
            echo '<th>' . esc_html__('Timestamp', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('Website', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('Event', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('Status', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('DNS', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('HTTP', 'rrze-multisite-manager') . '</th>';
            echo '<th>' . esc_html__('Run', 'rrze-multisite-manager') . '</th>';
            echo '</tr></thead><tbody>';

            foreach ($recentEvents as $event) {
                echo '<tr>';
                echo '<td>' . esc_html($this->formatProcessTimestamp((string)($event['checked_at'] ?? ''))) . '</td>';
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- renderMonitoringEventSiteHtml() escapes all values.
                echo '<td>' . $this->renderMonitoringEventSiteHtml($event) . '</td>';
                echo '<td>' . esc_html($this->getMonitoringEventTypeLabel((string)($event['type'] ?? ''))) . '</td>';
                echo '<td>' . esc_html($this->formatMonitoringEventStatus($event)) . '</td>';
                echo '<td>' . esc_html($this->formatMonitoringStatusValue((string)($event['dns_status'] ?? ''), (string)($event['dns_status_detail'] ?? ''))) . '</td>';
                echo '<td>' . esc_html($this->formatMonitoringStatusValue((string)($event['http_status'] ?? ''), (string)($event['http_status_detail'] ?? ''), (int)($event['http_status_code'] ?? 0))) . '</td>';
                echo '<td>' . esc_html($this->formatProcessTimestamp((string)($event['run_finished_at'] ?? ''))) . '</td>';
                echo '</tr>';
            }

            echo '</tbody></table>';
        } else {
            echo '<p>' . esc_html__('No notable monitoring events have been logged yet.', 'rrze-multisite-manager') . '</p>';
        }

        echo '</section>';

    }

    protected function renderViewsTab(): void {
        $viewManager = new ViewManager();
        $widgets = $this->getWidgetInstances();
        $views = $viewManager->getViews(array_keys($widgets));
        $widgetOptions = $this->getWidgetOptions($widgets);
        $view = [];
        $widgetOption = [];

        echo '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_save_views')) . '" class="rrze-msm-views-form">';
        wp_nonce_field('rrze_multisite_manager_save_views');
        echo '<input type="hidden" name="settings_tab" value="views">';

        echo '<section class="rrze-msm-settings-group">';
        echo '<header class="rrze-msm-settings-group-header">';
        echo '<h2>' . esc_html__('Create new view', 'rrze-multisite-manager') . '</h2>';
        echo '<p>' . esc_html__('New views start with all widgets. You can then narrow the selection directly below.', 'rrze-multisite-manager') . '</p>';
        echo '</header>';
        echo '<div class="rrze-msm-settings-group-content">';
        echo '<input type="text" class="regular-text" name="new_view_name" value="" placeholder="' . esc_attr__('Name of the new view', 'rrze-multisite-manager') . '">';
        echo '</div>';
        echo '</section>';

        foreach ($views as $view) {
            echo '<section class="rrze-msm-settings-group rrze-msm-view-editor">';
            echo '<header class="rrze-msm-settings-group-header">';
            echo '<h2>' . esc_html((string)$view['label']) . '</h2>';
            echo '<p><code>' . esc_html((string)$view['slug']) . '</code></p>';
            echo '</header>';
            echo '<div class="rrze-msm-settings-group-content">';

            if (!empty($view['system'])) {
                echo '<input type="hidden" name="views[' . esc_attr((string)$view['slug']) . '][label]" value="' . esc_attr((string)$view['label']) . '">';

                if (!empty($view['extension'])) {
                    echo '<p class="description">' . esc_html__('View of an extension plugin: name is fixed, widget assignment can be adjusted. Widgets the plugin adds later are added to the view.', 'rrze-multisite-manager') . '</p>';
                } elseif ((string)$view['slug'] === 'all_widgets') {
                    echo '<p class="description">' . esc_html__('System view: always contains all available widgets; only the widget widths can be adjusted.', 'rrze-multisite-manager') . '</p>';
                } else {
                    echo '<p class="description">' . esc_html__('System view: name is fixed, widget assignment can be adjusted.', 'rrze-multisite-manager') . '</p>';
                }
            } else {
                echo '<p>';
                echo '<label>';
                echo '<span class="screen-reader-text">' . esc_html__('Name', 'rrze-multisite-manager') . '</span>';
                echo '<input type="text" class="regular-text" name="views[' . esc_attr((string)$view['slug']) . '][label]" value="' . esc_attr((string)$view['label']) . '">';
                echo '</label> ';
                echo '<label class="rrze-msm-delete-toggle">';
                echo '<input type="checkbox" name="views[' . esc_attr((string)$view['slug']) . '][delete]" value="1"> ';
                echo esc_html__('Delete view', 'rrze-multisite-manager');
                echo '</label>';
                echo '</p>';
            }

            echo '<div class="rrze-msm-widget-selector">';
            echo '<input type="hidden" name="views[' . esc_attr((string)$view['slug']) . '][widgets_present]" value="1">';

            foreach ($widgetOptions as $widgetOption) {
                $this->renderViewWidgetOption($view, $widgetOption);
            }

            echo '</div>';
            echo '</div>';
            echo '</section>';
        }

        submit_button(__('Save views', 'rrze-multisite-manager'));
        echo '</form>';
    }

    protected function getWidgetInstances(): array {
        $processActivity = new ProcessActivityService(
            $this->plugin,
            $this->config,
            new StorageAnalysisSchedulerService(new StorageAnalysisService(new MetricsService($this, $this->config)), $this->config),
            new ShortcodeBlockAnalysisSchedulerService($this->config)
        );

        $widgets = [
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
            'storage_analysis_monitoring' => new StorageAnalysisMonitoringWidget(
                $this->plugin,
                $this->config,
                new StorageAnalysisSchedulerService(new StorageAnalysisService(new MetricsService($this, $this->config)), $this->config)
            ),
            'storage_analysis_batch_performance' => new StorageAnalysisBatchPerformanceWidget(
                $this->plugin,
                $this->config,
                new StorageAnalysisSchedulerService(new StorageAnalysisService(new MetricsService($this, $this->config)), $this->config)
            ),
            'shortcode_block_monitoring' => new ShortcodeBlockMonitoringWidget(
                $this->plugin,
                $this->config,
                new ShortcodeBlockAnalysisSchedulerService($this->config)
            ),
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
            'running_processes' => new RunningProcessesWidget($this->plugin, $this->config, $processActivity),
            'waiting_processes' => new WaitingProcessesWidget($this->plugin, $this->config, $processActivity),
        ];

        // Widgets of subplugins (Extension interface); MSM IDs take precedence.
        return $widgets + Extension\Registry::getWidgets($this->plugin, $this->config, array_keys($widgets));
    }

    protected function getWidgetOptions(array $widgets): array {
        $options = [];
        $widgetId = '';

        foreach ($widgets as $widgetId => $widget) {
            $options[] = [
                'id' => $widgetId,
                'label' => $widget->getTitle(),
                'content_type' => Widgets::getContentTypeLabel($widget->getContentType()),
                'widths' => $widget->getAvailableWidths(),
                'default_width' => $widget->resolveWidth(),
            ];
        }

        return $options;
    }

    /**
     * One widget of a view: checkbox for the assignment and the width the
     * widget gets in this view (a selection only if the widget has more than
     * one width).
     */
    protected function renderViewWidgetOption(array $view, array $widgetOption): void {
        $slug = (string)$view['slug'];
        $widgetId = (string)$widgetOption['id'];
        $widths = (array)($widgetOption['widths'] ?? ['full']);
        $defaultWidth = (string)($widgetOption['default_width'] ?? 'full');
        $selectedWidth = (string)($view['widths'][$widgetId] ?? '');
        $width = '';

        if (!in_array($selectedWidth, $widths, true)) {
            $selectedWidth = $defaultWidth;
        }

        echo '<div class="rrze-msm-widget-check">';
        echo '<label class="rrze-msm-widget-check-label">';
        echo '<input type="checkbox" name="views[' . esc_attr($slug) . '][widgets][]" value="' . esc_attr($widgetId) . '" ' . checked(in_array($widgetId, $view['widgets'], true), true, false) . ' ' . disabled($slug === 'all_widgets', true, false) . '>';
        // What the widget shows (chart, table, key figures) follows the title
        // in brackets, inside the same text so it wraps with it: information
        // for choosing widgets, not part of the title itself (user decision
        // 11.12.2026).
        echo '<span>' . esc_html((string)$widgetOption['label']);
        if ((string)($widgetOption['content_type'] ?? '') !== '') {
            echo ' <span class="rrze-msm-widget-check-type">' . esc_html('(' . (string)$widgetOption['content_type'] . ')') . '</span>';
        }
        echo '</span>';
        echo '</label>';

        if (count($widths) > 1) {
            echo '<label class="rrze-msm-widget-check-width">';
            echo '<span class="screen-reader-text">' . esc_html(sprintf(
                /* translators: %s: widget title. */
                __('Width of %s', 'rrze-multisite-manager'),
                (string)$widgetOption['label']
            )) . '</span>';
            echo '<select name="views[' . esc_attr($slug) . '][widths][' . esc_attr($widgetId) . ']">';

            foreach ($widths as $width) {
                echo '<option value="' . esc_attr((string)$width) . '" ' . selected($selectedWidth, (string)$width, false) . '>' . esc_html(Widgets::getWidthLabel((string)$width)) . '</option>';
            }

            echo '</select>';
            echo '</label>';
        } else {
            echo '<span class="rrze-msm-widget-check-width" title="' . esc_attr__('This widget is only available in this width.', 'rrze-multisite-manager') . '">' . esc_html(Widgets::getWidthLabel($selectedWidth)) . '</span>';
        }

        echo '</div>';
    }

    /**
     * Note below the status pill. While a run is active, its last message is
     * only a transient wait (lock, slots, maintenance) that is retried
     * automatically; the "Running" pill already says enough. Errors of a
     * failed run are kept, because the run then no longer counts as running.
     */
    protected function getStorageMonitoringNote(array $process): string {
        return !empty($process['is_running']) ? '' : (string)($process['last_error'] ?? '');
    }

    /**
     * Progress of the attachment index while the file-index phase runs, shown
     * below the status pill (formerly inside the phase cell).
     */
    protected function getStorageIndexProgressNote(array $process): string {
        $phase = is_array($process['phases']['base'] ?? null) ? $process['phases']['base'] : [];
        $progress = is_array($process['base_progress'] ?? null) ? $process['base_progress'] : [];

        if ((string)($phase['status'] ?? '') !== 'running' || !empty($progress['attachment_index_complete']) || (int)($progress['attachment_index_last_id'] ?? 0) <= 0) {
            return '';
        }

        return sprintf(
            /* translators: 1: last indexed attachment ID, 2: number of index segments awaiting storage. */
            __('Attachment ID %1$s; %2$s index segments pending', 'rrze-multisite-manager'),
            number_format_i18n((int)$progress['attachment_index_last_id']),
            number_format_i18n((int)($progress['pending_index_buckets'] ?? 0))
        );
    }

    /**
     * Media library entries counted after the last completed analysis: the
     * number the batch thresholds compare. "-" until a run has recorded it.
     */
    protected function getStorageMonitoringMediaCountLabel(array $process): string {
        return isset($process['media_count'])
            ? number_format_i18n((int)$process['media_count'])
            : '-';
    }

    /**
     * "Next run" while the shared batch runs: the next date is set only when
     * the batch has finished, so only the website in progress shows "Running".
     */
    protected function getRunningBatchNextRunLabel(array $process): string {
        if (!empty($process['is_running'])) {
            return __('Running', 'rrze-multisite-manager');
        }

        if (!empty($process['is_waiting_for_current_batch'])) {
            return __('In this batch run', 'rrze-multisite-manager');
        }

        return __('Not yet set', 'rrze-multisite-manager');
    }

    /**
     * Tooltip of a phase cell: the cell itself shows only the end time of a
     * completed phase, so start and end are named explicitly (end only once
     * the phase ended). No tooltip when both fall into the same minute.
     */
    protected function getAnalysisPhaseTimesText(array $phase): string {
        $parts = [];
        $startedAt = (string)($phase['started_at'] ?? '');
        $finishedAt = (string)($phase['finished_at'] ?? '');

        if ($startedAt !== '' && $startedAt !== '0000-00-00 00:00:00') {
            /* translators: %s: date and time a phase of the analysis started. */
            $parts[] = sprintf(__('Started: %s', 'rrze-multisite-manager'), $this->formatMonitoringTimestamp($startedAt));
        }

        // Start and end in the same minute: the visible time says it all.
        if ($finishedAt !== '' && $finishedAt !== '0000-00-00 00:00:00' && $this->formatMonitoringTimestamp($finishedAt) === $this->formatMonitoringTimestamp($startedAt)) {
            return '';
        }

        if ($finishedAt !== '' && $finishedAt !== '0000-00-00 00:00:00') {
            /* translators: %s: date and time a phase of the analysis ended. */
            $parts[] = sprintf(__('Ended: %s', 'rrze-multisite-manager'), $this->formatMonitoringTimestamp($finishedAt));
        }

        return implode(' · ', $parts);
    }

    /**
     * Phase cell: icon plus the time the phase finished. A running or planned
     * phase has no end yet and shows only its icon; the start is in the tooltip.
     */
    protected function renderAnalysisPhaseCell(array $phases, string $phaseKey, bool $timeOnly = false): string {
        $phase = is_array($phases[$phaseKey] ?? null) ? $phases[$phaseKey] : [];
        $state = (string)($phase['status'] ?? 'idle');
        $iconClass = 'dashicons-minus';
        $iconStateClass = 'rrze-msm-phase-icon-idle';
        $iconLabel = __('Not started', 'rrze-multisite-manager');

        if ($state === 'complete') {
            $iconClass = 'dashicons-yes';
            $iconStateClass = 'rrze-msm-phase-icon-complete';
            $iconLabel = __('Completed', 'rrze-multisite-manager');
        } elseif ($state === 'running') {
            $iconClass = 'dashicons-update';
            $iconStateClass = 'rrze-msm-phase-icon-running';
            $iconLabel = __('Running', 'rrze-multisite-manager');
        } elseif ($state === 'scheduled') {
            $iconClass = 'dashicons-backup';
            $iconStateClass = 'rrze-msm-phase-icon-scheduled';
            $iconLabel = __('Scheduled', 'rrze-multisite-manager');
        }

        $times = $this->getAnalysisPhaseTimesText($phase);
        $visibleTime = $state === 'complete' ? $this->formatMonitoringTimestamp((string)($phase['finished_at'] ?? ''), $timeOnly) : '';

        return '<td class="rrze-msm-phase-timestamp"' . ($times !== '' ? ' title="' . esc_attr($times) . '"' : '') . '><span class="dashicons ' . esc_attr($iconClass) . ' ' . esc_attr($iconStateClass) . '" aria-hidden="true"></span><span class="screen-reader-text">' . esc_html($iconLabel . ($times !== '' ? '. ' . $times : '')) . '</span> ' . esc_html($visibleTime) . '</td>';
    }

    protected function formatMonitoringTimestamp(string $timestamp, bool $timeOnly = false): string {
        if ($timestamp === '' || $timestamp === '0000-00-00 00:00:00') {
            return '-';
        }

        return get_date_from_gmt($timestamp, $timeOnly ? 'H:i' : 'd.m.Y H:i');
    }

    protected function formatMonitoringScheduledTimestamp(int $timestamp): string {
        if ($timestamp <= 0) {
            return '-';
        }

        return wp_date('d.m.Y H:i', $timestamp);
    }

    protected function formatProcessTimestamp(string $timestamp): string {
        if ($timestamp === '' || $timestamp === '0000-00-00 00:00:00') {
            return __('Not run yet', 'rrze-multisite-manager');
        }

        return get_date_from_gmt($timestamp, 'd.m.Y H:i');
    }

    protected function formatScheduledTimestamp(int $timestamp): string {
        if ($timestamp <= 0) {
            return __('Not scheduled', 'rrze-multisite-manager');
        }

        return wp_date('d.m.Y H:i', $timestamp);
    }

    protected function formatProcessDuration(int $seconds, bool $treatZeroAsEmpty = true): string {
        $hours = 0;
        $minutes = 0;
        $remainingSeconds = 0;
        $parts = [];

        if ($seconds <= 0) {
            return $treatZeroAsEmpty ? __('-', 'rrze-multisite-manager') : __('0 sec.', 'rrze-multisite-manager');
        }

        $hours = (int)floor($seconds / HOUR_IN_SECONDS);
        $minutes = (int)floor(($seconds % HOUR_IN_SECONDS) / MINUTE_IN_SECONDS);
        $remainingSeconds = $seconds % MINUTE_IN_SECONDS;

        if ($hours > 0) {
            /* translators: %d: number of hours. */
            $parts[] = sprintf(_n('%d hr.', '%d hr.', $hours, 'rrze-multisite-manager'), $hours);
        }

        if ($minutes > 0) {
            /* translators: %d: number of minutes. */
            $parts[] = sprintf(_n('%d min.', '%d min.', $minutes, 'rrze-multisite-manager'), $minutes);
        }

        if ($remainingSeconds > 0 || empty($parts)) {
            /* translators: %d: number of seconds. */
            $parts[] = sprintf(_n('%d sec.', '%d sec.', $remainingSeconds, 'rrze-multisite-manager'), $remainingSeconds);
        }

        return implode(' ', $parts);
    }

    /**
     * While a run is active, its own duration is not known yet. Show the
     * duration of the last completed run instead, marked as such, so that the
     * remaining time can be estimated.
     *
     * @param array<string, mixed> $process
     */
    protected function formatNetworkProcessDuration(array $process, bool $hasFinished): string {
        $seconds = max(0, (int)($process['last_duration_seconds'] ?? 0));

        if ($hasFinished || empty($process['is_running']) || $seconds <= 0) {
            return $this->formatProcessDurationInMinutes($seconds, $hasFinished);
        }

        return sprintf(
            /* translators: %s: duration of the last completed run, e.g. "12 min.". */
            __('%s (last run)', 'rrze-multisite-manager'),
            $this->formatProcessDurationInMinutes($seconds, true)
        );
    }

    protected function formatProcessDurationInMinutes(int $seconds, bool $hasFinished): string {
        if (!$hasFinished) {
            return '-';
        }

        $minutes = (int)floor($seconds / MINUTE_IN_SECONDS);

        if ($minutes <= 0) {
            return sprintf(
                /* translators: %d: number of seconds. */
                _n('%d sec.', '%d sec.', $seconds, 'rrze-multisite-manager'),
                $seconds
            );
        }

        return sprintf(
            /* translators: %d: number of minutes. */
            _n('%d min.', '%d min.', $minutes, 'rrze-multisite-manager'),
            $minutes
        );
    }

    protected function formatProcessProgress(array $process): string {
        $checkedSites = (int)($process['checked_sites'] ?? 0);
        $batchTotal = (int)($process['batch_total'] ?? 0);
        $progressPercent = (int)($process['progress_percent'] ?? 0);

        if ($batchTotal > 0) {
            if (empty($process['is_running']) && !empty($process['hide_completed_progress_bar'])) {
                return sprintf(
                    /* translators: 1: checked websites, 2: total websites. */
                    __('%1$s / %2$s', 'rrze-multisite-manager'),
                    number_format_i18n($checkedSites),
                    number_format_i18n($batchTotal)
                );
            }

            return sprintf(
                /* translators: 1: checked websites, 2: total websites, 3: completion percentage. */
                __('%1$s / %2$s (%3$d%%)', 'rrze-multisite-manager'),
                number_format_i18n($checkedSites),
                number_format_i18n($batchTotal),
                $progressPercent
            );
        }

        if ((int)($process['last_site_count'] ?? 0) > 0) {
            return sprintf(
                /* translators: 1: checked websites, 2: total websites. */
                __('%1$s / %2$s', 'rrze-multisite-manager'),
                number_format_i18n($checkedSites),
                number_format_i18n((int)($process['last_site_count'] ?? 0))
            );
        }

        return __('-', 'rrze-multisite-manager');
    }

    protected function getProcessStatusLabel(array $process): string {
        if (!empty($process['run_state']['is_composing'])) {
            return __('Composition pending', 'rrze-multisite-manager');
        }

        if (!empty($process['is_running'])) {
            return __('Running', 'rrze-multisite-manager');
        }

        if (($process['status_key'] ?? '') === 'error') {
            return __('Error', 'rrze-multisite-manager');
        }

        if (($process['status_key'] ?? '') === 'aborted') {
            return __('Aborted', 'rrze-multisite-manager');
        }

        if (($process['status_key'] ?? '') === 'stopped' || ($process['batch_run_state'] ?? '') === 'stopped') {
            return __('Stopped', 'rrze-multisite-manager');
        }

        if (!empty($process['is_waiting_for_current_batch']) || $this->isWaitingForCron($process)) {
            return __('Waiting', 'rrze-multisite-manager');
        }

        if ((int)($process['next_run_timestamp'] ?? 0) <= 0) {
            return __('Not scheduled', 'rrze-multisite-manager');
        }

        return $this->hasPreviousProcessResult($process)
            ? __('Ok', 'rrze-multisite-manager')
            : __('Scheduled', 'rrze-multisite-manager');
    }

    /**
     * Same case as "Waiting for cron" in the "Next run" column: the run is
     * due, but no Cron request has started it yet.
     */
    protected function isWaitingForCron(array $process): bool {
        return !empty($process['is_due'])
            && empty($process['is_running'])
            && !in_array((string)($process['batch_run_state'] ?? ''), ['running', 'stopped', 'not_planned'], true)
            && empty($process['can_restart_batch_site']);
    }

    protected function renderScheduledJobStatusHtml(array $process): string {
        $label = $this->getProcessStatusLabel($process);
        $className = 'rrze-msm-badge rrze-msm-badge-neutral';

        if (!empty($process['is_running'])) {
            $className = 'rrze-msm-badge rrze-msm-badge-info';
        } elseif (in_array((string)($process['status_key'] ?? ''), ['error', 'aborted'], true)) {
            $className = 'rrze-msm-badge rrze-msm-badge-danger';
        } elseif (!empty($process['is_waiting_for_current_batch']) || $this->isWaitingForCron($process)) {
            $className = 'rrze-msm-badge rrze-msm-badge-scheduled';
        } elseif ((int)($process['next_run_timestamp'] ?? 0) > 0) {
            $className = $this->hasPreviousProcessResult($process)
                ? 'rrze-msm-badge rrze-msm-badge-positive'
                : 'rrze-msm-badge rrze-msm-badge-scheduled';
        }

        return '<span class="' . esc_attr($className) . '">' . esc_html($label) . '</span>';
    }

    protected function hasPreviousProcessResult(array $process): bool {
        foreach (['last_run', 'last_finished_at', 'finished_at'] as $field) {
            $timestamp = (string)($process[$field] ?? '');

            if ($timestamp !== '' && $timestamp !== '0000-00-00 00:00:00') {
                return true;
            }
        }

        return false;
    }

    protected function renderProcessDescriptionHtml(array $process): string {
        $description = (string)($process['description'] ?? '');
        $meta = [];

        if ((int)($process['batch_size'] ?? 0) > 0) {
            $meta[] = sprintf(
                /* translators: %s: batch size. */
                __('Batch size: %s', 'rrze-multisite-manager'),
                number_format_i18n((int)($process['batch_size'] ?? 0))
            );
        }

        if ((int)($process['checked_sites'] ?? 0) > 0) {
            $meta[] = sprintf(
                /* translators: %s: number of processed websites. */
                __('Last processed: %s sites', 'rrze-multisite-manager'),
                number_format_i18n((int)($process['checked_sites'] ?? 0))
            );
        }

        $html = '<div class="rrze-msm-process-description">';
        $html .= '<div>' . esc_html($description) . '</div>';

        $cronHook = (string)($process['cron_hook'] ?? '');
        if ($cronHook !== '') {
            $cronUrl = $this->getSiteCrontrolUrl((int)get_main_site_id(get_current_network_id()), $cronHook);
            if ($cronUrl !== '') {
                $html .= '<div class="rrze-msm-process-meta"><a href="' . esc_url($cronUrl) . '">' . esc_html__('View Cron event', 'rrze-multisite-manager') . '</a></div>';
            }
        }

        if (!empty($meta)) {
            $html .= '<div class="rrze-msm-process-meta">' . esc_html(implode(' | ', $meta)) . '</div>';
        }

        $html .= '</div>';

        return $html;
    }

    protected function renderProcessStatusHtml(array $process): string {
        $label = $this->getProcessStatusLabel($process);
        $warning = $this->getProcessWarningLabel($process);
        $statusMessage = (string)($process['status_message'] ?? '');
        $className = 'rrze-msm-badge rrze-msm-badge-neutral';
        $html = '';

        if ($warning !== '') {
            $className = 'rrze-msm-badge rrze-msm-badge-danger';
        } elseif ($statusMessage === '') {
            return '<div class="rrze-msm-process-status">' . $this->renderScheduledJobStatusHtml($process) . '</div>';
        } else {
            $className = 'rrze-msm-badge rrze-msm-badge-info';
        }

        $html .= '<div class="rrze-msm-process-status">';
        $html .= '<span class="' . esc_attr($className) . '">' . esc_html($label) . '</span>';

        if ($warning !== '') {
            $html .= '<div class="rrze-msm-process-warning">' . esc_html($warning) . '</div>';
        } elseif ($statusMessage !== '') {
            $html .= '<div class="rrze-msm-process-meta">' . esc_html($statusMessage) . '</div>';
        }

        $html .= '</div>';

        return $html;
    }

    protected function renderProcessNextRunHtml(array $process): string {
        $timestamp = (int)($process['next_run_timestamp'] ?? 0);
        $nextStepLabel = (string)($process['next_step_label'] ?? '');

        if ($nextStepLabel === '') {
            return esc_html($this->formatScheduledTimestamp($timestamp));
        }

        $html = '<div class="rrze-msm-process-next-run">';
        $html .= '<div class="rrze-msm-process-meta">' . esc_html($nextStepLabel) . '</div>';
        $html .= '<div>' . esc_html($this->formatScheduledTimestamp($timestamp)) . '</div>';
        $html .= '</div>';

        return $html;
    }

    protected function renderProcessProgressHtml(array $process): string {
        $label = $this->formatProcessProgress($process);
        $progressPercent = max(0, min(100, (int)($process['progress_percent'] ?? 0)));
        $html = '<div class="rrze-msm-process-progress">';
        $html .= '<div class="rrze-msm-process-progress-label">' . esc_html($label) . '</div>';

        $showProgressBar = (int)($process['batch_total'] ?? 0) > 0
            && (!empty($process['is_running']) || empty($process['hide_completed_progress_bar']));
        if ($showProgressBar) {
            $html .= '<div class="rrze-msm-process-progress-bar" aria-hidden="true">';
            $html .= '<span class="rrze-msm-process-progress-fill" style="width:' . esc_attr((string)$progressPercent) . '%;"></span>';
            $html .= '</div>';
        }

        $html .= '</div>';

        return $html;
    }

    protected function renderProcessActionsHtml(array $process, string $redirectTo = ''): string {
        $processId = (string)($process['id'] ?? '');
        $scheduleActionState = (string)($process['schedule_action_state'] ?? 'create');
        $html = '<div class="rrze-msm-process-actions">';

        if (in_array($processId, ['site-availability', 'dashboard-metrics', 'dashboard-metrics-history', 'plugin-theme-usage'], true)) {
            $html .= $this->getStopNetworkMonitoringProcessFormHtml($processId, __('Stop task', 'rrze-multisite-manager'), $redirectTo);
        }

        if ($processId === 'plugin-theme-usage' && (!empty($process['is_running']) || $scheduleActionState === 'running')) {
            $html .= '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_cancel_plugin_theme_usage')) . '">';
            if ($redirectTo !== '') {
                $html .= '<input type="hidden" name="redirect_to" value="' . esc_attr($redirectTo) . '">';
            }
            $html .= wp_nonce_field('rrze_multisite_manager_cancel_plugin_theme_usage', '_wpnonce', true, false);
            $html .= '<button type="submit" class="button button-secondary">' . esc_html__('Cancel', 'rrze-multisite-manager') . '</button>';
            $html .= '</form>';
            $html .= '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_cancel_plugin_theme_usage')) . '">';
            $html .= '<input type="hidden" name="restart" value="1">';
            if ($redirectTo !== '') {
                $html .= '<input type="hidden" name="redirect_to" value="' . esc_attr($redirectTo) . '">';
            }
            $html .= wp_nonce_field('rrze_multisite_manager_cancel_plugin_theme_usage', '_wpnonce', true, false);
            $html .= '<button type="submit" class="button button-secondary">' . esc_html__('Cancel and restart', 'rrze-multisite-manager') . '</button>';
            $html .= '</form>';
            $html .= '</div>';

            return $html;
        }

        if (!empty($process['is_running']) || $scheduleActionState === 'running') {
            $html .= '<span aria-hidden="true">—</span>';
            $html .= '</div>';

            return $html;
        }

        $actionLabel = $scheduleActionState === 'start'
            ? __('Start early now', 'rrze-multisite-manager')
            : __('Create task', 'rrze-multisite-manager');

        if ($processId === 'dashboard-metrics') {
            $html .= '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_refresh_metrics')) . '">';
            if ($redirectTo !== '') {
                $html .= '<input type="hidden" name="redirect_to" value="' . esc_attr($redirectTo) . '">';
            }
            $html .= wp_nonce_field('rrze_multisite_manager_refresh_metrics', '_wpnonce', true, false);
            $html .= '<button type="submit" class="button button-secondary">' . esc_html($actionLabel) . '</button>';
            $html .= '</form>';

            if (!empty($process['is_stale'])) {
                $html .= '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_reset_metrics')) . '">';
                if ($redirectTo !== '') {
                    $html .= '<input type="hidden" name="redirect_to" value="' . esc_attr($redirectTo) . '">';
                }
                $html .= wp_nonce_field('rrze_multisite_manager_reset_metrics', '_wpnonce', true, false);
                $html .= '<button type="submit" class="button button-secondary">' . esc_html__('Reset', 'rrze-multisite-manager') . '</button>';
                $html .= '</form>';
                $html .= '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_reset_metrics')) . '">';
                $html .= '<input type="hidden" name="restart" value="1">';
                if ($redirectTo !== '') {
                    $html .= '<input type="hidden" name="redirect_to" value="' . esc_attr($redirectTo) . '">';
                }
                $html .= wp_nonce_field('rrze_multisite_manager_reset_metrics', '_wpnonce', true, false);
                $html .= '<button type="submit" class="button button-secondary">' . esc_html__('Reset and restart', 'rrze-multisite-manager') . '</button>';
                $html .= '</form>';
            }
        } elseif ($processId === 'plugin-theme-usage') {
            $html .= '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_refresh_plugin_theme_usage')) . '">';
            if ($redirectTo !== '') {
                $html .= '<input type="hidden" name="redirect_to" value="' . esc_attr($redirectTo) . '">';
            }
            $html .= wp_nonce_field('rrze_multisite_manager_refresh_plugin_theme_usage', '_wpnonce', true, false);
            $html .= '<button type="submit" class="button button-secondary">' . esc_html($actionLabel) . '</button>';
            $html .= '</form>';
        } elseif ($processId === 'dashboard-metrics-history') {
            $html .= '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_run_dashboard_metric_statistics')) . '">';
            if ($redirectTo !== '') {
                $html .= '<input type="hidden" name="redirect_to" value="' . esc_attr($redirectTo) . '">';
            }
            $html .= wp_nonce_field('rrze_multisite_manager_run_dashboard_metric_statistics', '_wpnonce', true, false);
            $html .= '<button type="submit" class="button button-secondary">' . esc_html__('Start early now', 'rrze-multisite-manager') . '</button>';
            $html .= '</form>';
        } else {
            $html .= '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_run_monitoring')) . '">';
            if ($redirectTo !== '') {
                $html .= '<input type="hidden" name="redirect_to" value="' . esc_attr($redirectTo) . '">';
            }
            $html .= wp_nonce_field('rrze_multisite_manager_run_monitoring', '_wpnonce', true, false);
            $html .= '<button type="submit" class="button button-secondary">' . esc_html($actionLabel) . '</button>';
            $html .= '</form>';

            if (!empty($process['is_stale'])) {
                $html .= '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_reset_monitoring')) . '">';
                if ($redirectTo !== '') {
                    $html .= '<input type="hidden" name="redirect_to" value="' . esc_attr($redirectTo) . '">';
                }
                $html .= wp_nonce_field('rrze_multisite_manager_reset_monitoring', '_wpnonce', true, false);
                $html .= '<button type="submit" class="button button-secondary">' . esc_html__('Reset', 'rrze-multisite-manager') . '</button>';
                $html .= '</form>';
                $html .= '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_reset_monitoring')) . '">';
                $html .= '<input type="hidden" name="restart" value="1">';
                if ($redirectTo !== '') {
                    $html .= '<input type="hidden" name="redirect_to" value="' . esc_attr($redirectTo) . '">';
                }
                $html .= wp_nonce_field('rrze_multisite_manager_reset_monitoring', '_wpnonce', true, false);
                $html .= '<button type="submit" class="button button-secondary">' . esc_html__('Reset and restart', 'rrze-multisite-manager') . '</button>';
                $html .= '</form>';
            }
        }

        $html .= '</div>';

        return $html;
    }

    protected function renderStopNetworkMonitoringProcessForm(string $processId, string $label): void {
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- getStopNetworkMonitoringProcessFormHtml() escapes all values.
        echo $this->getStopNetworkMonitoringProcessFormHtml($processId, $label, $this->getMonitoringPageUrl());
    }

    protected function getStopNetworkMonitoringProcessFormHtml(string $processId, string $label, string $redirectTo = ''): string {
        $modalId = wp_unique_id('rrze-msm-stop-network-process-');
        $warning = $processId === 'all'
            ? __('Stops all network-wide monitoring processes, removes their Cron tasks, and prevents automatic restarts until each process is started manually again.', 'rrze-multisite-manager')
            : ($processId === 'dashboard-metrics-history'
                ? __('Stops dashboard metrics and their statistics, removes their Cron tasks, and prevents automatic restart until dashboard metrics are started manually again.', 'rrze-multisite-manager')
                : __('Stops this monitoring process, removes its Cron tasks, and prevents automatic restart until it is started manually again.', 'rrze-multisite-manager'));
        $html = '<button type="button" class="button button-secondary rrze-msm-button-danger" onclick="' . esc_attr("document.getElementById('{$modalId}').showModal();") . '">' . esc_html($label) . '</button>';
        $html .= '<dialog class="rrze-msm-task-removal-dialog" id="' . esc_attr($modalId) . '"><h3>' . esc_html($label) . '</h3><p class="rrze-msm-modal-text">' . esc_html($warning) . '</p>';
        $html .= '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_stop_network_monitoring_process')) . '"><input type="hidden" name="process_id" value="' . esc_attr($processId) . '">';
        if ($redirectTo !== '') {
            $html .= '<input type="hidden" name="redirect_to" value="' . esc_attr($redirectTo) . '">';
        }
        $html .= wp_nonce_field('rrze_multisite_manager_stop_network_monitoring_process_' . $processId, '_wpnonce', true, false);
        $html .= '<label class="rrze-msm-modal-checkbox"><input type="checkbox" name="confirm_stop_network_monitoring_process" value="1" required><span>' . esc_html__('I understand that the process will not restart automatically.', 'rrze-multisite-manager') . '</span></label>';
        $html .= '<div class="rrze-msm-modal-actions"><button type="button" class="button button-secondary" onclick="' . esc_attr("document.getElementById('{$modalId}').close();") . '">' . esc_html__('Cancel', 'rrze-multisite-manager') . '</button><button type="submit" class="button button-secondary rrze-msm-button-danger">' . esc_html($label) . '</button></div></form></dialog>';

        return $html;
    }

    protected function getMonitoringPageUrl(): string {
        return add_query_arg(
            [
                'page' => $this->getMonitoringSlug(),
            ],
            admin_url('admin.php')
        );
    }

    protected function getProcessWarningLabel(array $process): string {
        $isRunning = !empty($process['is_running']);
        $isComposing = !empty($process['run_state']['is_composing']);
        $currentDurationSeconds = (int)($process['current_duration_seconds'] ?? 0);
        $nextRunTimestamp = (int)($process['next_run_timestamp'] ?? 0);
        $lastRun = (string)($process['last_run'] ?? '');
        $thresholdSeconds = $this->getProcessWarningThresholdSeconds($process);

        if (!empty($process['run_state']['has_composition_error'])) {
            $compositionError = trim((string)($process['run_state']['composition_error'] ?? ''));

            if ($compositionError === '') {
                return __('Dashboard metrics could not be assembled. Reset and restart the process.', 'rrze-multisite-manager');
            }

            return sprintf(
                /* translators: %s: cause reported by the failed composition step. */
                __('Dashboard metrics could not be assembled. Cause: %s Reset and restart the process; details are in the error log.', 'rrze-multisite-manager'),
                $compositionError
            );
        }

        if ($isRunning && !$isComposing && $currentDurationSeconds > $thresholdSeconds) {
            return __('Run is taking unusually long', 'rrze-multisite-manager');
        }

        if (!$isRunning && $nextRunTimestamp > 0 && $nextRunTimestamp < (time() - 300)) {
            return __('Next run is overdue', 'rrze-multisite-manager');
        }

        if (!$isRunning && $lastRun === '' && empty($process['run_state']['has_data'])) {
            return __('No completed process data is available yet', 'rrze-multisite-manager');
        }

        return '';
    }

    protected function getProcessWarningThresholdSeconds(array $process): int {
        $intervalHours = (int)($process['interval_hours'] ?? 0);

        if ($intervalHours > 0) {
            return max(900, (int)floor(($intervalHours * HOUR_IN_SECONDS) / 2));
        }

        return 900;
    }

    protected function renderFullDataCleanupSection(MetricsService $metricsService): void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Display only: navigation, filter and notice parameters, each sanitized or checked against known values; at most one-time notices of the current user are removed. Changes go through admin-post/AJAX handlers with nonce checks.
        $status = $metricsService->getFullDataCleanupStatus();
        $isRunning = MetricsService::isFullDataCleanupInProgress();
        $showStatus = $isRunning || !empty($_GET['full-data-cleanup-started']);
        $siteOffset = max(0, (int)($status['site_offset'] ?? 0));
        $siteTotal = max(0, (int)($status['site_total'] ?? 0));
        $statusMessage = (string)($status['message'] ?? '');

        if (($status['status'] ?? '') === 'complete') {
            $statusMessage = __('Cleanup completed. Storage, shortcode and block analyses, and dashboard metrics can now be started manually again.', 'rrze-multisite-manager');
        }

        echo '<section class="rrze-msm-widget rrze-msm-tool-card" id="rrze-msm-full-data-cleanup" data-auto-run="' . esc_attr($isRunning ? '1' : '0') . '">';
        echo '<header class="rrze-msm-widget-header">';
        echo '<h2>' . esc_html__('Delete MSM analysis and metrics data', 'rrze-multisite-manager') . '</h2>';
        echo '</header>';
        echo '<p>' . esc_html__('Deletes central shortcode, block, media-index and analysis-run data; current and historical dashboard metrics; and all MSM-owned website options and transient caches. Network-wide plugin settings and the cleanup status are retained. This cannot be undone.', 'rrze-multisite-manager') . '</p>';

        if ($showStatus && !empty($status)) {
            echo '<p role="status"><strong>' . esc_html__('Status:', 'rrze-multisite-manager') . '</strong> <span data-full-cleanup-status>' . esc_html($statusMessage) . '</span></p>';
            echo '<p data-full-cleanup-progress>' . esc_html(sprintf(
                /* translators: 1: processed websites, 2: total websites. */
                __('Websites processed: %1$s of %2$s', 'rrze-multisite-manager'),
                number_format_i18n(min($siteOffset, $siteTotal)),
                number_format_i18n($siteTotal)
            )) . '</p>';
            echo '<p>' . esc_html(sprintf(
                /* translators: 1: transient row count, 2: data size. */
                __('Transient rows found at start: %1$s (%2$s)', 'rrze-multisite-manager'),
                number_format_i18n((int)($status['found_transient_rows'] ?? 0)),
                size_format(max(0, (int)($status['found_transient_bytes'] ?? 0)))
            )) . '</p>';
            echo '<p data-full-cleanup-deleted>' . esc_html(sprintf(
                /* translators: 1: transient value rows, 2: timeout rows, 3: website options. */
                __('Deleted so far: %1$s transient values, %2$s timeout rows, %3$s website options.', 'rrze-multisite-manager'),
                number_format_i18n((int)($status['deleted_transient_values'] ?? 0)),
                number_format_i18n((int)($status['deleted_transient_timeouts'] ?? 0)),
                number_format_i18n((int)($status['deleted_site_options'] ?? 0))
            )) . '</p>';
        }

        if (!$isRunning) {
            echo '<form method="post" action="' . esc_url($this->getAdminPostActionUrl('rrze_multisite_manager_start_full_data_cleanup')) . '">';
            echo '<input type="hidden" name="redirect_to" value="' . esc_attr(add_query_arg(['monitoring_tab' => 'tools'], $this->getMonitoringPageUrl())) . '">';
            wp_nonce_field('rrze_multisite_manager_start_full_data_cleanup');
            echo '<label><input type="checkbox" name="confirm_cleanup" value="1"> ' . esc_html__('I understand that all stored analyses, metrics, and MSM transient caches will be permanently deleted.', 'rrze-multisite-manager') . '</label><br>';
            $this->renderMonitoringToolSwitch(__('Start complete data cleanup', 'rrze-multisite-manager'), 'submit');
            echo '</form>';
        }

        echo '</section>';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    protected function renderDashboardMetricStatisticsCleanupSection(): void {
        echo '<section class="rrze-msm-widget rrze-msm-tool-card">';
        echo '<header class="rrze-msm-widget-header"><h2>' . esc_html__('Delete dashboard metric statistics', 'rrze-multisite-manager') . '</h2></header>';
        echo '<p>' . esc_html__('Deletes only historical dashboard metric statistics. The current dashboard snapshot for every website remains available. If the statistics cycle is active, a later cycle creates a new first statistic from the current snapshots.', 'rrze-multisite-manager') . '</p>';
        $this->renderTaskRemovalForm(
            'rrze_multisite_manager_delete_dashboard_metric_statistics',
            'confirm_dashboard_metric_statistics_deletion',
            __('Delete dashboard metric statistics', 'rrze-multisite-manager'),
            __('This permanently deletes all historical dashboard metric statistics while retaining current snapshots.', 'rrze-multisite-manager'),
            add_query_arg(['monitoring_tab' => 'tools'], $this->getMonitoringPageUrl()),
            __('I understand that all historical dashboard metric statistics will be permanently deleted.', 'rrze-multisite-manager')
        );
        echo '</section>';
    }

    protected function renderMonitoringRunDetailsHtml(array $run): string {
        $statusChanges = isset($run['changed_sites']) && is_array($run['changed_sites']) ? $run['changed_sites'] : [];
        $issueSites = isset($run['issue_sites']) && is_array($run['issue_sites']) ? $run['issue_sites'] : [];
        $parts = [];

        if (!empty($statusChanges)) {
            $parts[] = '<div><strong>' . esc_html__('Status change', 'rrze-multisite-manager') . '</strong></div><ul>' . $this->renderMonitoringRunEventListItems($statusChanges) . '</ul>';
        }

        if (!empty($issueSites)) {
            $parts[] = '<div><strong>' . esc_html__('Technical issues', 'rrze-multisite-manager') . '</strong></div><ul>' . $this->renderMonitoringRunEventListItems($issueSites) . '</ul>';
        }

        if (empty($parts)) {
            return esc_html__('No notable issues have been logged.', 'rrze-multisite-manager');
        }

        return implode('', $parts);
    }

    protected function renderMonitoringRunEventListItems(array $events): string {
        $html = '';
        $event = [];

        foreach ($events as $event) {
            if (!is_array($event)) {
                continue;
            }

            $html .= '<li>' . $this->renderMonitoringEventSummaryHtml($event) . '</li>';
        }

        return $html;
    }

    protected function renderMonitoringEventSummaryHtml(array $event): string {
        $siteHtml = $this->renderMonitoringEventSiteHtml($event);
        $summary = $this->formatMonitoringEventStatus($event);
        $details = [];

        if (!empty($event['dns_status'])) {
            $details[] = sprintf(
                /* translators: %s: DNS status. */
                __('DNS: %s', 'rrze-multisite-manager'),
                $this->formatMonitoringStatusValue(
                    (string)$event['dns_status'],
                    (string)($event['dns_status_detail'] ?? '')
                )
            );
        }

        if (!empty($event['http_status'])) {
            $details[] = sprintf(
                /* translators: %s: HTTP status. */
                __('HTTP: %s', 'rrze-multisite-manager'),
                $this->formatMonitoringStatusValue(
                    (string)$event['http_status'],
                    (string)($event['http_status_detail'] ?? ''),
                    (int)($event['http_status_code'] ?? 0)
                )
            );
        }

        return $siteHtml . ' - ' . esc_html($summary . (!empty($details) ? ' (' . implode(', ', $details) . ')' : ''));
    }

    protected function collectMonitoringRecentEvents(array $runHistory): array {
        $events = [];
        $run = [];
        $entry = [];
        $limit = $this->getMonitoringRecentEventLimit();

        foreach ($runHistory as $run) {
            if (!is_array($run)) {
                continue;
            }

            foreach (['changed_sites', 'issue_sites'] as $key) {
                if (empty($run[$key]) || !is_array($run[$key])) {
                    continue;
                }

                foreach ($run[$key] as $entry) {
                    if (!is_array($entry)) {
                        continue;
                    }

                    $entry['run_finished_at'] = (string)($run['finished_at'] ?? '');
                    $events[] = $entry;

                    if (count($events) >= $limit) {
                        break 3;
                    }
                }
            }
        }

        return $events;
    }

    protected function getMonitoringRecentEventLimit(): int {
        return max(10, min(500, (int)$this->getOption('monitoring', 'recent_event_entries', 30)));
    }

    protected function renderMonitoringEventSiteHtml(array $event): string {
        $siteId = (int)($event['site_id'] ?? 0);
        $label = trim((string)($event['site_label'] ?? ''));
        $siteUrl = trim((string)($event['site_url'] ?? ''));
        $detailsUrl = $this->getSiteDetailsPageUrl($siteId);
        $text = $label !== '' ? $label : $siteUrl;

        if ($text === '') {
            $text = sprintf(/* translators: %d: site ID. */ __('Site %d', 'rrze-multisite-manager'), $siteId);
        }

        $html = $detailsUrl !== ''
            ? '<a href="' . esc_url($detailsUrl) . '">' . esc_html($text) . '</a>'
            : esc_html($text);

        if ($siteUrl !== '') {
            $html .= '<div><code>' . esc_html(untrailingslashit($siteUrl)) . '</code></div>';
        }

        return $html;
    }

    protected function formatMonitoringEventStatus(array $event): string {
        $previous = (string)($event['previous_status'] ?? '');
        $current = (string)($event['status'] ?? '');

        if (!empty($event['status_changed']) && $previous !== '' && $current !== '') {
            return sprintf(
                /* translators: 1: previous status, 2: current status. */
                __('%1$s -> %2$s', 'rrze-multisite-manager'),
                $this->getOperationalStatusLabel($previous),
                $this->getOperationalStatusLabel($current)
            );
        }

        if ($current !== '') {
            return $this->getOperationalStatusLabel($current);
        }

        return __('-', 'rrze-multisite-manager');
    }

    protected function getMonitoringEventTypeLabel(string $type): string {
        if ($type === 'status_change') {
            return __('Status change', 'rrze-multisite-manager');
        }

        if ($type === 'dns_issue') {
            return __('DNS issue', 'rrze-multisite-manager');
        }

        if ($type === 'http_issue') {
            return __('HTTP issue', 'rrze-multisite-manager');
        }

        return __('Monitoring event', 'rrze-multisite-manager');
    }

    protected function formatMonitoringStatusValue(string $status, string $detail = '', int $code = 0): string {
        return $this->statusFormatter->formatMonitoringValue($status, $detail, $code, __('-', 'rrze-multisite-manager'));
    }

    protected function getOperationalStatusLabel(string $status): string {
        if ($status === 'healthy') {
            return __('Technically reachable', 'rrze-multisite-manager');
        }

        if ($status === 'provisioning') {
            return __('Provisioning phase', 'rrze-multisite-manager');
        }

        if ($status === 'dns_missing') {
            return __('DNS missing', 'rrze-multisite-manager');
        }

        if ($status === 'unreachable') {
            return __('HTTP unreachable', 'rrze-multisite-manager');
        }

        if ($status === 'retired') {
            return __('Decommissioned', 'rrze-multisite-manager');
        }

        return $status !== '' ? $status : __('-', 'rrze-multisite-manager');
    }

    protected function getSiteDetailsPageUrl(int $siteId): string {
        if ($siteId <= 0) {
            return '';
        }

        return add_query_arg(
            [
                'page' => (string)($this->config->getMenuSettings()['site_details_slug'] ?? 'rrze-multisite-manager-site-details'),
                'site_id' => $siteId,
            ],
            admin_url('admin.php')
        );
    }

    protected function getSiteStorageAnalysisPageUrl(int $siteId): string {
        if ($siteId <= 0) {
            return '';
        }

        return add_query_arg(
            [
                'page' => (string)($this->config->getMenuSettings()['site_storage_analysis_slug'] ?? 'rrze-multisite-manager-site-storage-analysis'),
                'site_id' => $siteId,
            ],
            admin_url('admin.php')
        );
    }

    protected function getSiteShortcodeBlockAnalysisPageUrl(int $siteId): string {
        if ($siteId <= 0) {
            return '';
        }

        return add_query_arg(
            [
                'page' => (string)($this->config->getMenuSettings()['shortcode_block_analysis_slug'] ?? 'rrze-multisite-manager-shortcodes-blocks'),
                'site_id' => $siteId,
            ],
            admin_url('admin.php')
        );
    }

    protected function calculateTimestampDuration(string $startedAt, string $finishedAt): int {
        $startedTimestamp = ($startedAt !== '' && $startedAt !== '0000-00-00 00:00:00')
            ? (int)strtotime($startedAt . ' GMT')
            : 0;
        $finishedTimestamp = ($finishedAt !== '' && $finishedAt !== '0000-00-00 00:00:00')
            ? (int)strtotime($finishedAt . ' GMT')
            : 0;

        if ($startedTimestamp <= 0 || $finishedTimestamp <= 0 || $finishedTimestamp < $startedTimestamp) {
            return 0;
        }

        return $finishedTimestamp - $startedTimestamp;
    }
}
