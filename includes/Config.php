<?php

namespace RRZE\MultisiteManager;

defined('ABSPATH') || exit;

class Config {
    // Shared limit for heavy background requests. Each one occupies a PHP
    // worker and a database connection; 16 keeps the upper bound well below
    // typical PHP-FPM pool and max_connections sizes.
    public const DEFAULT_MAX_CONCURRENT_WORKERS = 3;
    public const MAX_CONCURRENT_WORKERS_LIMIT = 16;
    // Storage analyses and temporary media indexes per task type (individual,
    // small/medium/large batch) at the same time; the shared limit
    // max_concurrent_workers also applies. Fixed since 1.4.15-36 (formerly
    // the setting storage_analysis_max_concurrent_runs, 4–8).
    public const STORAGE_ANALYSIS_CONCURRENT_RUNS = 4;
    // Soft time budget of one storage-analysis slice (one Cron request) in
    // seconds; afterwards the slice saves its state and the next Cron request
    // continues. 60 s for shared batches and individual tasks (until
    // 1.4.15-36: 5 s for both; until 1.4.15-49: 20 s in shared batches, raised
    // after the log of 15.12.2026 showed medium-batch slices ending on time).
    public const STORAGE_ANALYSIS_BATCH_REQUEST_BUDGET_SECONDS = 60;
    public const STORAGE_ANALYSIS_INDIVIDUAL_REQUEST_BUDGET_SECONDS = 60;
    // Memory brake of one storage-analysis slice: the slice yields once its
    // allocated memory grew by this much (minus the safety margin), or reaches
    // 70 % of memory_limit. With memory_limit -1 in the Cron CLI the growth cap
    // is the only bound. Until 1.4.15-48: 32 MB with 16 MB margin, which
    // stopped medium-batch slices after about 4 s (log 15.12.2026).
    public const STORAGE_ANALYSIS_SLICE_MEMORY_GROWTH_MB = 256;
    public const STORAGE_ANALYSIS_SLICE_MEMORY_MARGIN_MB = 16;
    // Slots scanned for reservations, including those of the former
    // setting's upper limit, so that old reservations are still cleaned up.
    public const STORAGE_ANALYSIS_MAX_CONCURRENT_RUNS = 8;
    // The "Plugin" column of the shortcode results is hidden while
    // KNOWN_SHORTCODES only lists WordPress Core and cannot be edited.
    public const SHOW_SHORTCODE_PROVIDER_COLUMN = false;
    // Shortcodes whose provider is known. Shortcode analysis results show the
    // plugin for these names; every other name is shown as unknown. "file" is
    // the plugin file relative to the plugin directory (empty for WordPress Core).
    public const KNOWN_SHORTCODES = [
        'audio' => ['plugin' => 'WordPress', 'file' => ''],
        'caption' => ['plugin' => 'WordPress', 'file' => ''],
        'embed' => ['plugin' => 'WordPress', 'file' => ''],
        'gallery' => ['plugin' => 'WordPress', 'file' => ''],
        'playlist' => ['plugin' => 'WordPress', 'file' => ''],
        'video' => ['plugin' => 'WordPress', 'file' => ''],
        'wp_caption' => ['plugin' => 'WordPress', 'file' => ''],
    ];

    // Colours of the storage pie charts (NetworkStorageUsageWidget,
    // SystemStorageUsageWidget). Colours follow the entity, not its rank.
    // - network_sites: eight-slot categorical palette for the individually
    //   shown websites, in order of size; checked with the dataviz validator
    //   for colour-vision deficiencies (adjacent pairs). At most this many
    //   websites are shown individually, a colour is never reused.
    // - system_categories: own palette of the system widget, one fixed colour
    //   per category. Set by the user: WordPress core blue. The other slots
    //   were chosen with the validator against all pairs (the order changes
    //   with the sizes) on a white surface; worst colour-vision distance 6.1
    //   (uploads/themes) needs secondary encoding, which legend and slice
    //   percentages provide. Not validated for the dark mode.
    // - other_websites, volume_other, free: neutral greys from dark to light;
    //   free storage uses the same grey in both widgets.
    // Pie charts of the dashboard (Widgets::renderPieChart()), PieChart of the
    // RRZE WordPress Design System, variant "donut" (ring): 192px viewBox,
    // inner radius 60 % of the outer radius, share inside a slice from 8 %
    // on the middle of the ring. Deliberately NOT adopted
    // (decision of the user, 10.12.2026): the limit of the design system to
    // four series colours; the widgets keep their own colours and number of
    // slices, because telling more than four parts apart matters more.
    public const PIE_CHART_LAYOUT = [
        'size' => 192,
        'radius' => 94,
        'inner_radius' => 0.6,
        'label_radius' => 0.8,
        'label_min_percent' => 8,
    ];
    // "other": colour of the combined row "Other" of the shared renderer
    // (rrze-dv-series-other, rrze-gray-600) as [light, dark]. Text inside a
    // slice uses the design system text colour with the higher contrast
    // (gray-900 or white).
    public const PIE_CHART_COLORS = [
        'other' => ['#949494', '#949494'],
        'ink_dark' => '#1e1e1e',
        'ink_light' => '#ffffff',
    ];
    // Categorical colours of the dashboard pie charts for categories without
    // a status meaning (theme usage, plugin usage distribution, editor usage).
    // Ranked distributions take the slots in order of size; editor usage
    // names its slot per entity (series-1 Block Editor, series-2 Classic
    // Editor). Never cycled: categories beyond the eighth slot are added to
    // "Other". Light: the eight-slot palette of the network storage widget
    // (dataviz validator, white surface, adjacent pairs: CVD ΔE >= 9.1,
    // normal vision >= 19.6; yellow, aqua and pink below 3:1, relieved by
    // legend and slice percentages). Dark: the same hues stepped for the
    // black surface (reference palette of the dataviz skill; validator on
    // #000000: CVD ΔE >= 10.1, normal vision >= 21.1, all >= 3:1), because
    // the light yellow and pink leave the lightness band on black.
    // Validated 16.12.2026.
    public const CATEGORY_CHART_COLORS = [
        'light' => ['#2a78d6', '#eb6834', '#1baf7a', '#eda100', '#e87ba4', '#008300', '#6250d6', '#e34948'],
        'dark' => ['#338ced', '#e76624', '#00a888', '#d28e05', '#e24d8b', '#0aac23', '#9887ef', '#eb6263'],
    ];
    // Ring charts "Monitoring storage analyses" and "Monitoring shortcodes and
    // blocks": how the active websites are scheduled. The three shared
    // batches are ordered by size and use the sequential blue scale of the
    // design system (light: small = light, large = dark; dark mode reversed,
    // because the dark steps disappear on black). Individual schedules get a
    // categorical aqua, websites without a schedule keep the danger red.
    // Dataviz validator 16.12.2026: the scale passes the ordinal checks
    // (monotone, steps >= 0.06, one hue) on white and black; the neighbours
    // large batch / individual / none / small batch pass CVD (>= 8.3 light,
    // >= 9.3 dark) and normal vision (>= 20.7); aqua is below 3:1 on white,
    // relieved by legend and slice percentages.
    public const MONITORING_ASSIGNMENT_COLORS = [
        'small-batch' => ['light' => '#4394e5', 'dark' => '#0066cc'],
        'medium-batch' => ['light' => '#0066cc', 'dark' => '#4394e5'],
        'large-batch' => ['light' => '#003366', 'dark' => '#92c5f9'],
        'site' => ['light' => '#1baf7a', 'dark' => '#00a888'],
        'unassigned' => ['light' => '#dc3545', 'dark' => '#dc3545'],
    ];
    public const STORAGE_CHART_COLORS = [
        'network_sites' => ['#eb6834', '#1baf7a', '#eda100', '#e87ba4', '#008300', '#6250d6', '#e34948'],
        'system_categories' => [
            'core' => '#2a78d6',
            'plugins' => '#c25d00',
            'themes' => '#1baf7a',
            'logs' => '#eda100',
            'uploads' => '#e87ba4',
            'content_other' => '#5b3f8c',
        ],
        'volume_other' => '#98a2b3',
        'free' => '#d0d5dd',
    ];
    // Size classes of the network storage chart (user decision 11.12.2026):
    // the ring shows how much of the storage used by all websites lies in
    // websites of each size, so that it stays readable with hundreds of
    // websites. Lower bound in bytes, largest class first. Ordered classes
    // use the sequential scale of the design system, dark = large
    // (rrze-dv-seq-70 … seq-40); in dark mode light = large, because the dark
    // steps disappear on the black surface.
    public const NETWORK_STORAGE_SIZE_CLASSES = [
        ['min_bytes' => 5368709120, 'color' => '#003366', 'color_dark' => '#b9dafc'],
        ['min_bytes' => 1073741824, 'color' => '#004d99', 'color_dark' => '#92c5f9'],
        ['min_bytes' => 104857600, 'color' => '#0066cc', 'color_dark' => '#4394e5'],
        ['min_bytes' => 0, 'color' => '#4394e5', 'color_dark' => '#0066cc'],
    ];
    // Websites with more than this share of the storage used by all websites
    // get their own slice in the network storage ring, at most as many as
    // there are colours in STORAGE_CHART_COLORS['network_sites']; all
    // others are grouped into the size classes above. The site colours are
    // categorical hues without blue, so they stay apart from the blue scale
    // of the classes (the former validated eight-colour palette without its
    // blue).
    public const NETWORK_STORAGE_SITE_SHARE_THRESHOLD = 0.05;
    // Longest website URL in the legend of the network storage ring.
    public const NETWORK_STORAGE_URL_MAX_LENGTH = 40;
    // Default of the network setting "Editor access" (monitoring option
    // local_analysis_editor_access): editors (upload_files and
    // edit_others_posts) reach the storage analysis and the shortcode/block
    // analysis of their website under Tools, see only media library
    // categories, delete only attachments they may delete (delete_post) and
    // only read the shortcode/block results. Released 15.12.2026 (task 1.1.5).
    public const LOCAL_ANALYSIS_EDITOR_ACCESS = true;
    // Storage analysis page: number of rows in the overview widgets
    // (largest folders, largest files).
    public const STORAGE_OVERVIEW_TOP_ROWS = 5;
    // Longest list of the site table widgets (archived, blocked, deleted,
    // recent, recently updated, inactive websites); the table pages through
    // it on the server.
    public const SITE_TABLE_MAX_ROWS = 100;
    // Default of the dashboard setting "Months until inactivity highlight".
    public const INACTIVE_HIGHLIGHT_MONTHS = 6;
    // Ranked bar widgets (design system RankedBars): number of websites
    // shown, and the longest website URL as name (in characters); longer
    // URLs are shortened in the middle.
    public const RANKED_SITES_LIMIT = 8;
    public const RANKED_SITES_URL_MAX_LENGTH = 40;
    // Stacked bars (Presentation\StackedBarChart): a value stands in its
    // segment only if the segment is at least this share of the longest
    // bar; the script also hides values that do not fit with a margin
    // (design system StackedBarChart: values only where they fit).
    public const STACKED_BAR_LABEL_MIN_SHARE = 0.12;
    // Rows per page offered by Api::renderFilterTable() after the default
    // (setting "Default number of rows in output tables"); the steps of the
    // MSM tables (Widgets::getSiteTablePerPageOptions()).
    public const EXTENSION_TABLE_PER_PAGE_OPTIONS = [10, 30, 50, 100];
    // Colour steps of the ranked bars (user decision 11.12.2026): the
    // sequential blue scale of the design system by the bar's share of the
    // largest value (min_share), dark = large (rrze-dv-seq-70 … seq-40). In
    // dark mode light = large, because the dark steps disappear on black.
    public const RANKED_BARS_SCALE = [
        ['min_share' => 0.75, 'color' => '#003366', 'color_dark' => '#b9dafc'],
        ['min_share' => 0.5, 'color' => '#004d99', 'color_dark' => '#92c5f9'],
        ['min_share' => 0.25, 'color' => '#0066cc', 'color_dark' => '#4394e5'],
        ['min_share' => 0, 'color' => '#4394e5', 'color_dark' => '#0066cc'],
    ];
    // Content types of the segmented bars, in fixed order: design system
    // series 1–3 (blue, green, violet). In dark mode series 3 is replaced by a
    // light violet, as in METRICS_HISTORY_CHART_COLORS.
    public const CONTENT_TYPE_CHART_COLORS = [
        'pages' => ['light' => '#4394e5', 'dark' => '#4394e5'],
        'posts' => ['light' => '#63993d', 'dark' => '#63993d'],
        'media' => ['light' => '#5e40be', 'dark' => '#c9bdf2'],
    ];
    // Segments of the "Media library by type" bars on the storage analysis
    // page, in fixed order: rest (in use or not checked), media library files
    // without detected use ("Use unclear"), image sizes no longer used ("No
    // use found"). Same validated series as METRICS_HISTORY_CHART_COLORS
    // (blue, violet with light violet in dark mode, brown).
    public const STORAGE_MEDIA_TYPE_SEGMENT_COLORS = [
        'rest' => ['light' => '#4394e5', 'dark' => '#4394e5'],
        'unclear' => ['light' => '#5e40be', 'dark' => '#c9bdf2'],
        'unused' => ['light' => '#9e4a06', 'dark' => '#9e4a06'],
    ];
    // Widths of the dashboard widgets: key => columns of the 12-column grid.
    // Each widget names the widths it can be shown in
    // (Widgets::getAvailableWidths()); the user picks one per widget with the
    // width icons (cookie per view), the view settings set it per view.
    // Thirds instead of 30 %, so three widgets fill a row without a gap.
    public const WIDGET_WIDTHS = [
        'full' => 12,
        'half' => 6,
        'third' => 4,
        'quarter' => 3,
    ];
    // Shortest search term of the website search above website tables
    // (SiteOverviewWidget); shorter terms are ignored.
    public const SITE_TABLE_SEARCH_MIN_LENGTH = 3;
    // History charts of the dashboard (WebsiteStatusHistoryWidget,
    // StorageHistoryWidget, Presentation\LineChart). They show only statistic
    // rows of the metric history, at most this many of the most recent ones
    // (two years with the weekly cycle).
    public const METRICS_HISTORY_CHART_MAX_POINTS = 104;
    // The charts also show the current snapshot of the network as their most
    // recent value, so one value (the actual state) is already enough for a
    // chart; with fewer the widgets show an explanation instead.
    public const METRICS_HISTORY_CHART_MIN_POINTS = 1;
    // Scheduled events count as overdue this many seconds after their due
    // time (System load diagnostics of the main site, widget "Overdue Cron
    // events" for all websites). The widget lists at most
    // OVERDUE_CRON_EVENTS_MAX_ROWS rows, reads the Cron option of
    // OVERDUE_CRON_EVENTS_SITE_BATCH websites per query and keeps the result
    // for OVERDUE_CRON_EVENTS_CACHE_SECONDS in a network transient.
    public const CRON_OVERDUE_SECONDS = 300;
    public const OVERDUE_CRON_EVENTS_MAX_ROWS = 50;
    public const OVERDUE_CRON_EVENTS_SITE_BATCH = 50;
    public const OVERDUE_CRON_EVENTS_CACHE_SECONDS = 300;
    // Lifetime of the result notice (deleted files, errors) of a file deletion
    // on the storage analysis page; per user and website, read once after
    // the redirect.
    public const ORPHAN_FILE_NOTICE_SECONDS = 300;
    // Storage analysis scheduler: lifetime of the lock while the schedule is
    // set up, object cache lifetime of the batch performance summary, and the
    // wall-clock limit of one analysis run (aborted or not resumed after it,
    // independently of the active runtime limit per assignment mode).
    public const STORAGE_ANALYSIS_SETUP_LOCK_SECONDS = 300;
    public const STORAGE_ANALYSIS_PERFORMANCE_CACHE_SECONDS = 300;
    public const STORAGE_ANALYSIS_MAX_WALL_SECONDS = 604800;
    // Cookie of the light/dark mode of the MSM pages, written by the admin
    // script (getColorModeCookieName()) and read by Dashboard and Settings.
    public const COLOR_MODE_COOKIE = 'rrze_msm_color_mode';
    // Third-party search pages, opened only by a click in the browser
    // (README "External services", doc/integrations.md).
    public const TINEYE_SEARCH_URL = 'https://tineye.com/search';
    public const GOOGLE_SEARCH_URL = 'https://www.google.com/search';
    // Largest Cron option of a website the widget decodes (SafeSerializedValue,
    // no objects). Larger or invalid options are skipped and logged; 4 MB is
    // far above the Cron arrays seen on the large instance.
    public const OVERDUE_CRON_OPTION_MAX_BYTES = 4194304;
    // The widgets "Running processes" and "Waiting processes" list at most
    // this many rows each; further rows are only counted.
    public const PROCESS_ACTIVITY_MAX_ROWS = 30;
    // Bulk deletion on the storage analysis page: entries per AJAX step (each
    // runs the full check of the single deletion), and after how many days
    // an analysis counts as outdated, so that "select all matches" is locked
    // until the next analysis (selecting single rows stays possible).
    public const STORAGE_BULK_DELETE_STEP_SIZE = 25;
    public const STORAGE_ANALYSIS_STALE_DAYS = 14;
    // Plugin deletion (uninstall.php) removes all central MSM data: tables,
    // network options and site transients, site meta and user meta. Kept are
    // the manual website status records (archived/deleted/spam since, status
    // note, editing user, monitoring note) listed here, and the options in the
    // options table of each website (see doc/runtime-state.md, "Plugin
    // deletion"); those are removed beforehand with the full data cleanup.
    public const UNINSTALL_RETAINED_SITE_META = [
        'rrze_msm_archived_at',
        'rrze_msm_deleted_at',
        'rrze_msm_spam_at',
        'rrze_msm_status_note',
        'rrze_msm_status_user_id',
        'rrze_msm_monitoring_note',
    ];
    // Share of the statistics cycle (daily, weekly, monthly) by which the
    // last dashboard run may come early and still become a new statistic
    // row; 0.25 = six hours with the daily cycle. At most 0.5.
    public const METRICS_HISTORY_COMPACTION_TOLERANCE_RATIO = 0.25;
    // Geometry of the trend charts in CSS pixels, as in the LineChart of the
    // RRZE WordPress Design System. The script draws the SVG at the real
    // width of the widget, so the text stays at its size.
    // plot_height: height of the plot area; grid_lines: horizontal lines
    // above the zero line (round steps); date_gap: minimum free space
    // between two date labels (their width is measured in the browser); label_gap: minimum vertical distance between
    // two line end labels; dot_radius: point on the crosshair.
    public const METRICS_HISTORY_CHART_LAYOUT = [
        'plot_height' => 200,
        'grid_lines' => 3,
        'date_gap' => 24,
        'label_gap' => 14,
        'dot_radius' => 4,
    ];
    // Line colours (light / dark mode) from the data series of the RRZE
    // WordPress Design System (rrze-dv-series-1 … 5, PatternFly), fixed per
    // entity, never by rank. Checked with a colour-vision simulation
    // (Machado 2009, OKLab distance, all pairs): series 4 (#b98412) is left
    // out, it is too close to series 2 (protanopia 3.1, deuteranopia 5.0).
    // Dark mode: series 3 (#5e40be) has only 2.95:1 on the black surface and
    // is replaced by a light violet (#c9bdf2); all pairs then reach at least
    // 8, only blue/green under tritanopia stays at 7.9, which the end labels
    // compensate.
    public const METRICS_HISTORY_CHART_COLORS = [
        'website_status' => [
            'active' => ['light' => '#4394e5', 'dark' => '#4394e5'],
            'archived' => ['light' => '#63993d', 'dark' => '#63993d'],
            'blocked' => ['light' => '#5e40be', 'dark' => '#c9bdf2'],
            'deleted' => ['light' => '#9e4a06', 'dark' => '#9e4a06'],
        ],
        'storage' => [
            'filesystem' => ['light' => '#4394e5', 'dark' => '#4394e5'],
            'database' => ['light' => '#63993d', 'dark' => '#63993d'],
        ],
    ];
    // Time limit per website for WordPress' get_dirsize() in the dashboard
    // metric run (SiteSpaceUsageService).
    public const SITE_SPACE_USAGE_TIME_LIMIT_SECONDS = 5.0;
    // Timing of the system storage measurement (SystemStorageScanService):
    // time budget per Cron step, delay after the metric run, pause between
    // steps, retry when no worker slot is free, and the age after which a
    // stored scan state is discarded (one day).
    public const SYSTEM_STORAGE_SCAN = [
        'step_seconds' => 10.0,
        'start_delay_seconds' => 30,
        'continuation_delay_seconds' => 15,
        'busy_retry_seconds' => 120,
        'stale_state_seconds' => 86400,
    ];
    // Folders that plugins create in the uploads directory for their own files
    // (first level below the upload base directory, e.g. uploads/ws-form or
    // uploads/sites/7/ws-form). The storage analysis does not list their
    // files as unused but assigns them to the plugin; a folder may only be
    // deleted while its plugin is not active on the website. Default of the
    // network setting "Plugin folders in the uploads directory": exactly one
    // plugin directory (slug) per folder. Editions of the same plugin count
    // as the plugin, too: "ws-form" also covers "ws-form-pro", "wpforms"
    // also "wpforms-lite" (PluginUploadFolderService::matchesPluginSlug()).
    public const STORAGE_PLUGIN_UPLOAD_FOLDER_DEFAULTS = [
        ['folder' => 'ws-form', 'plugin' => 'ws-form'],
        ['folder' => 'elementor', 'plugin' => 'elementor'],
        ['folder' => 'wpforms', 'plugin' => 'wpforms'],
        ['folder' => 'gravity_forms', 'plugin' => 'gravityforms'],
        ['folder' => 'wpcf7_uploads', 'plugin' => 'contact-form-7'],
        ['folder' => 'woocommerce_uploads', 'plugin' => 'woocommerce'],
        ['folder' => 'wc-logs', 'plugin' => 'woocommerce'],
    ];
    // Upload folders that must never be assigned to a plugin: "sites" holds
    // the uploads of all other websites on the main site.
    public const STORAGE_PLUGIN_UPLOAD_FOLDER_RESERVED = ['sites', '.', '..'];
    // Upload folders in which a plugin keeps media library attachments that it
    // protects (folder => plugin directory). rrze-ac moves protected
    // attachments to uploads/_protected and serves them through rewrite
    // rules. The storage analysis marks these folders and warns if their
    // plugin is not active; they are never deletable as a whole and cannot
    // be assigned as plugin folders.
    public const STORAGE_PROTECTED_UPLOAD_FOLDERS = ['_protected' => 'rrze-ac'];
    // Time budget for deleting a plugin folder in one request; a larger folder
    // is deleted in several requests.
    public const STORAGE_PLUGIN_UPLOAD_FOLDER_DELETE_SECONDS = 20.0;
    // Log files for the system storage measurement (SystemStorageScanService).
    // "directories" are relative to WP_CONTENT_DIR; everything below them
    // counts as logs. "files" are case-insensitive fnmatch() patterns for file
    // names anywhere in the scanned WordPress directories. The file named in
    // WP_DEBUG_LOG is always added.
    public const SYSTEM_STORAGE_LOG_PATTERNS = [
        'directories' => ['log', 'logs'],
        'files' => [
            'debug.log',
            'error_log',
            'php_error.log',
            'php_errors.log',
            'error.log',
            'access.log',
            '*.log',
            '*.log.[0-9]*',
            '*.log.gz',
        ],
    ];

    // Limits, time limits and step sizes of the background processes and
    // caches (moved from the classes, 16.12.2026). Byte values are raw bytes.
    // Safety bound only: the time and memory budgets normally stop a slice; this bounds zero-cost loops.
    public const STORAGE_ANALYSIS_MAX_BATCHES_PER_REQUEST = 1000;
    // Seconds after which a network run slot of the storage analysis without refresh counts as free.
    public const STORAGE_ANALYSIS_REQUEST_LOCK_TTL = 120;
    // Seconds a storage analysis waits for a free resource slot (one day plus five minutes).
    public const STORAGE_ANALYSIS_RESOURCE_WAIT_TIMEOUT = 86700;
    // Posts per slice of the shortcode and block analysis. A database checkpoint is written after every slice; the request and finding-byte budgets remain the hard limits for large websites.
    public const SHORTCODE_BLOCK_ANALYSIS_BATCH_SIZE = 50;
    // Slices per request in shared batches.
    public const SHORTCODE_BLOCK_ANALYSIS_BATCH_MAX_SLICES_PER_REQUEST = 12;
    // Slices per request in individual schedules.
    public const SHORTCODE_BLOCK_ANALYSIS_INDIVIDUAL_MAX_SLICES_PER_REQUEST = 20;
    // Time budget of one request in shared batches.
    public const SHORTCODE_BLOCK_ANALYSIS_BATCH_REQUEST_BUDGET_SECONDS = 20;
    // Time budget of one request in individual schedules.
    public const SHORTCODE_BLOCK_ANALYSIS_INDIVIDUAL_REQUEST_BUDGET_SECONDS = 60;
    // Delay before the next request of a running analysis.
    public const SHORTCODE_BLOCK_ANALYSIS_CONTINUATION_DELAY_SECONDS = 5;
    // A batch run without progress for this long (two hours) counts as stale.
    public const SHORTCODE_BLOCK_ANALYSIS_BATCH_RUN_STALE_AFTER_SECONDS = 7200;
    // Cumulative stored finding payload per phase (4 MiB). Sized so that the configurable entry limit (up to 5,000) remains the effective bound.
    public const SHORTCODE_BLOCK_ANALYSIS_RESULT_MAX_BYTES = 4194304;
    // Sources listed as omitted at most.
    public const SHORTCODE_BLOCK_ANALYSIS_OMITTED_SOURCE_LIMIT = 10;
    // Seconds the monitoring run lock is held.
    public const MONITORING_LOCK_TTL = 900;
    // Monitoring history entries kept per website.
    public const MONITORING_MAX_SITE_HISTORY_ENTRIES = 10;
    // Events kept per kind in the monitoring run state.
    public const MONITORING_MAX_RUN_EVENT_ENTRIES = 12;
    // A DNS lookup starts only with at least this much request time left.
    public const MONITORING_DNS_LOOKUP_MINIMUM_REMAINING_SECONDS = 5;
    // Stored storage analysis result per website (2 MiB).
    public const STORAGE_ANALYSIS_RESULT_MAX_BYTES = 2097152;
    // Stored media metadata result per website (2 MiB).
    public const MEDIA_METADATA_RESULT_MAX_BYTES = 2097152;
    // Result metadata (16 KiB).
    public const STORAGE_ANALYSIS_RESULT_META_MAX_BYTES = 16384;
    // Attachment index of one analysis (32 MiB).
    public const STORAGE_ANALYSIS_INDEX_MAX_BYTES = 33554432;
    // One hash bucket of the attachment index (128 KiB).
    public const STORAGE_ANALYSIS_INDEX_BUCKET_MAX_BYTES = 131072;
    // Run state of one analysis (1 MiB).
    public const STORAGE_ANALYSIS_STATE_MAX_BYTES = 1048576;
    // Attachments per step of the media metadata analysis.
    public const MEDIA_METADATA_ANALYSIS_BATCH_SIZE = 50;
    // Stored rows per result category of the media metadata analysis.
    public const MEDIA_METADATA_ANALYSIS_RESULT_LIMIT = 500;
    // Websites per step when storage analysis data of earlier versions is removed.
    public const STORAGE_ANALYSIS_CLEANUP_BATCH_SIZE = 25;
    // Rows per DELETE statement for the transients of that cleanup.
    public const STORAGE_ANALYSIS_TRANSIENT_CLEANUP_BATCH_SIZE = 250;
    // Websites per step of the complete data cleanup.
    public const FULL_DATA_CLEANUP_BATCH_SIZE = 25;
    // Rows per DELETE statement for transients in the complete data cleanup.
    public const FULL_DATA_CLEANUP_TRANSIENT_BATCH_SIZE = 250;
    // Seconds the sections of the website details page stay cached.
    public const DETAIL_CACHE_TTL = 900;
    // Rows per section of the website details page.
    public const DETAIL_SECTION_MAX_ROWS = 250;
    // Longest option value loaded on the website details page (16 KiB).
    public const DETAIL_OPTION_VALUE_MAX_BYTES = 16384;
    // Largest files kept per storage analysis.
    public const STORAGE_LARGEST_FILES_LIMIT = 200;
    // Attachments per step of the attachment statistics in the storage analysis.
    public const STORAGE_ANALYSIS_BATCH_SIZE = 250;
    // Directory entries read per step.
    public const STORAGE_ANALYSIS_DIRECTORY_ENTRY_BATCH_SIZE = 250;
    // Attachments per step while the attachment index is built (start value; the run adapts it between 5 and 100).
    public const STORAGE_ANALYSIS_ATTACHMENT_INDEX_BATCH_SIZE = 25;
    // Index buckets written per step (start value; the run adapts it between 4 and 32).
    public const STORAGE_ANALYSIS_INDEX_WRITE_BATCH_SIZE = 16;
    // Index buckets kept in memory. Hash-bucket lookups are effectively random during a filesystem walk; 32 segments avoid a database read for nearly every file while retaining a strict 4 MiB serialized upper bound.
    public const STORAGE_ANALYSIS_INDEX_CACHE_BUCKETS = 32;
    // Files without attachment processed per step of the storage analysis.
    public const STORAGE_ORPHAN_ANALYSIS_BATCH_SIZE = 10;
    // Rows per query while the storage analysis reads posts and attachment metadata.
    public const STORAGE_MEDIA_METADATA_BATCH_SIZE = 50;
    // Longest content or meta value searched for file references (256 KiB).
    public const STORAGE_ANALYSIS_REFERENCE_VALUE_MAX_BYTES = 262144;
    // Seconds the dashboard metrics lock is held.
    public const DASHBOARD_METRICS_LOCK_TTL = 900;
    // Attempts to compose the dashboard record from the batch results.
    public const DASHBOARD_COMPOSITION_MAX_ATTEMPTS = 3;
    // Checkpoint of one analysis run (1 MiB).
    public const ANALYSIS_CHECKPOINT_MAX_BYTES = 1048576;
    // One stored finding (8 KiB).
    public const ANALYSIS_FINDING_MAX_BYTES = 8192;
    // Findings per page of the analysis results.
    public const ANALYSIS_STORE_PAGE_SIZE = 50;
    // Seconds the database usage shown in the settings stays cached.
    public const DATABASE_USAGE_CACHE_TTL = 300;
    // Default rows per page of the network user list.
    public const NETWORK_USERS_PER_PAGE = 10;
    // Contexts kept in the worker runtime statistics.
    public const WORKER_RUNTIME_STATS_MAX_CONTEXTS = 10;
    // Hooks kept in the worker runtime statistics.
    public const WORKER_RUNTIME_STATS_MAX_HOOKS = 40;
    // Longest serialized value that is unserialized (1 MiB).
    public const SAFE_SERIALIZED_VALUE_MAX_BYTES = 1048576;
    // Upper bounds of the response time classes in milliseconds; one more class above the last. Changing them makes stored statistics incomparable.
    public const RESPONSE_TIME_BUCKETS_MS = [250, 500, 1000, 2000, 5000];
    // Most recent samples kept.
    public const RESPONSE_TIME_MAX_RECENT = 100;
    // Selectable sampling durations in days.
    public const RESPONSE_TIME_SAMPLING_DAYS = [1, 3, 7];
    // Seconds after which a network cron cleanup without progress counts as stopped (15 minutes).
    public const NETWORK_CRON_CLEANUP_LEASE_SECONDS = 900;
    // Queries per database latency measurement.
    public const DATABASE_LATENCY_QUERIES = 20;
    // Database latency measurements kept.
    public const DATABASE_LATENCY_MAX_RUNS = 20;

    // Extension interface for subplugins (doc/extension-api.md). Version of
    // the interface, semantic versioning: a new major version breaks
    // subplugins, a minor version only adds.
    // 1.1.0: sections (sub tabs) of extension settings tabs
    // (SettingsTabSectionsInterface) and Api::getSettingsTabUrl().
    // 1.2.0: documented markup classes for widget content
    // (Config::EXTENSION_WIDGET_CLASSES).
    // 1.3.0: saved dashboard views as data (Extension\Views, Api::getViews()).
    // 1.4.0: key figures and website states of the last dashboard run
    // (Inventory::getDashboardFigures()), documented stat tile classes and
    // status key classes (Config::EXTENSION_STATUS_KEY_CLASSES).
    // 1.5.0: segmented bars drawn by the MSM (Api::renderSegmentedBars())
    // and the colours of the website states (Api::getSiteStatusColors()).
    // 1.6.0: colours of file system and database (Api::getStorageColors()).
    // 1.7.0: stacked bars with tooltip and table (Api::renderStackedBars()).
    // 1.8.0: ring chart of the MSM widgets (Api::renderPieChart()).
    // 1.9.0: table with filter, rows per page and pagination (Api::renderFilterTable()).
    // 1.10.0: links to plugin and theme details (Api::getPluginDetailsUrl(),
    // Api::getThemeDetailsUrl()), link of the first cell in renderFilterTable().
    // 1.11.0: status icons (StatusIndicator of the design system) and hidden
    // column labels in renderFilterTable().
    // 1.12.0: action rrze_msm_extension_enqueue_assets (Extension\AssetsAction),
    // Api::getDashboardViewUrl() with jump to a widget (Api::getWidgetAnchor()).
    // 1.13.0: optional table caption (caption) in renderFilterTable().
    public const EXTENSION_API_VERSION = '1.13.0';
    // Allowed IDs of extension widgets, page slugs and lock keys: lower case,
    // digits, "_" and "-", 3 to 64 characters, starting with a letter.
    public const EXTENSION_ID_PATTERN = '/^[a-z][a-z0-9_-]{2,63}$/';
    // Page slugs with this prefix belong to the MSM; extensions may not use them.
    public const EXTENSION_RESERVED_SLUG_PREFIX = 'rrze-multisite-manager';
    // Prefix of the lock keys of extensions, separates them from MSM locks.
    public const EXTENSION_LOCK_PREFIX = 'extension_';
    // Most statistic rows Inventory::getNetworkHistory() returns.
    public const EXTENSION_HISTORY_MAX_ROWS = 400;
    // Columns of a website snapshot that Inventory::getSites() passes on.
    public const EXTENSION_SITE_FIELDS = [
        'site_status',
        'recorded_at',
        'media_bytes',
        'space_used_bytes',
        'database_bytes',
        'plugin_count',
        'theme_count',
        'user_count',
        'page_count',
        'post_count',
        'media_count',
        'custom_post_type_count',
    ];
    // Tabs of the MSM settings page; extension settings tabs may not use these slugs.
    public const EXTENSION_RESERVED_SETTINGS_TABS = ['general', 'monitoring', 'reporting', 'views'];
    // Query parameter and form field with the section of an extension
    // settings tab (SettingsTabSectionsInterface).
    public const EXTENSION_SECTION_PARAM = 'extension_section';
    // Extension\Views: most views and widgets per view taken from data of
    // another network, and the option with the views before the last
    // Views::replace() (removed on uninstall by its prefix).
    public const EXTENSION_VIEWS_MAX = 50;
    public const EXTENSION_VIEW_WIDGETS_MAX = 200;
    public const EXTENSION_VIEWS_BACKUP_OPTION = 'rrze_multisite_manager_dashboard_views_backup';
    // CSS classes the MSM promises for the content of extension widgets
    // (doc/extension-api.md, "Markup of widget content"). Renaming one is a
    // major change of the interface; tests/Standalone/extension-api.php
    // checks that each still has styles.
    public const EXTENSION_WIDGET_CLASSES = [
        'rrze-msm-notice',
        'rrze-msm-notice-content',
        'rrze-msm-notice-actions',
        'rrze-msm-table',
        'rrze-msm-widget-footnote',
        'rrze-msm-stat-tiles',
        'rrze-msm-stat-tile',
        'rrze-msm-stat-label',
        'rrze-msm-stat-key',
        'rrze-msm-stat-value',
        'rrze-msm-stat-detail',
    ];
    // Colour key of a website state in a stat tile (Widgets::
    // getSiteStatusCssClass(); since interface 1.4.0 also for extension
    // widgets, together with rrze-msm-stat-key): state key => CSS class.
    // Keys as in Inventory::getDashboardFigures().
    public const EXTENSION_STATUS_KEY_CLASSES = [
        'active_public' => 'rrze-msm-status-active',
        'active_private' => 'rrze-msm-status-active-nobots',
        'archived' => 'rrze-msm-status-archive',
        'blocked' => 'rrze-msm-status-blocked',
        'deleted' => 'rrze-msm-status-deleted',
        'automatic' => 'rrze-msm-status-automatic',
        'technically_reachable' => 'rrze-msm-status-reachable',
        'provisioning' => 'rrze-msm-status-provisioning',
        'dns_missing' => 'rrze-msm-status-dns-missing',
        'technically_unreachable' => 'rrze-msm-status-unreachable',
        'out_of_service' => 'rrze-msm-status-out-of-service',
    ];
    // States of an extension process in the monitoring.
    public const EXTENSION_PROCESS_STATES = ['running', 'waiting'];

    private array $config = [];

    public function __construct() {
        $network = function_exists('get_network') ? get_network() : null;
        $serverDomain = $network instanceof \WP_Network ? $network->domain : '';
        $websiteStatusReportSubject = 'MSM Report: Website-Status ' . $serverDomain;
        $schedulerFrequencies = [
            'weekly' => ['hours' => 168, 'label' => __('Once weekly', 'rrze-multisite-manager')],
            'twiceweekly' => ['hours' => 84, 'label' => __('Twice weekly', 'rrze-multisite-manager')],
            'daily' => ['hours' => 24, 'label' => __('Once daily', 'rrze-multisite-manager')],
            'twicedaily' => ['hours' => 12, 'label' => __('Twice daily', 'rrze-multisite-manager')],
            'fourtimesdaily' => ['hours' => 6, 'label' => __('Four times daily', 'rrze-multisite-manager')],
        ];
        $schedulerFrequencyChoices = array_map(
            static fn(array $frequency): string => (string)$frequency['label'],
            $schedulerFrequencies
        );

        $this->config = [
            'option_name' => 'rrze-multisite-manager',
            'constants' => [
                'plugin_name' => __('RRZE Multisite Manager', 'rrze-multisite-manager'),
                'textdomain' => 'rrze-multisite-manager',
                'wp_version' => '7.2',
                'php_version' => '8.3',
                'metrics_cache_ttl' => HOUR_IN_SECONDS,
                'monitoring_schedule_slug' => 'rrze_msm_every_six_hours',
                'monitoring_interval' => 6 * HOUR_IN_SECONDS,
                'availability_monitoring_batch_size' => 10,
                'availability_monitoring_request_budget_seconds' => 45,
                'availability_monitoring_http_timeout_seconds' => 4,
                'availability_monitoring_http_fallback_timeout_seconds' => 2,
                'network_cron_cleanup_batch_size' => 100,
                'shortcode_block_result_entry_limit' => 1000,
                'storage_analysis_content_usage_matches_limit' => 10,
                'monitoring_hook' => 'rrze_msm_check_site_availability',
                'storage_analysis_hook' => 'rrze_msm_run_site_storage_analysis',
                'storage_analysis_batch_hook' => 'rrze_msm_run_site_storage_analysis_batch',
                'storage_analysis_medium_batch_hook' => 'rrze_msm_run_site_storage_analysis_medium_batch',
                'storage_analysis_large_batch_hook' => 'rrze_msm_run_site_storage_analysis_large_batch',
                'shortcode_block_analysis_hook' => 'rrze_msm_run_shortcode_block_analysis_site',
                'shortcode_block_analysis_batch_hook' => 'rrze_msm_run_shortcode_block_analysis_batch',
                'shortcode_block_analysis_timeout_minutes' => 60,
                'shortcode_block_analysis_value_max_kilobytes' => 256,
                'storage_analysis_timeout_minutes' => 60,
                'monitoring_user_agent' => 'FAU-RRZE-MSM/1.2 (+https://www.wp.rrze.fau.de; mailto:webmaster@fau.de)',
                'site_status_colors' => [
                    'active' => '#43A047',
                    'public' => '#1565C0',
                    'not_public' => '#039BE5',
                    'active_public' => '#43A047',
                    'active_private' => '#039BE5',
                    'archived' => '#A15C00',
                    'blocked' => '#9F1239',
                    'deleted' => '#7F1D1D',
                    'automatic' => '#64748B',
                    'technically_reachable' => '#26A69A',
                    'provisioning' => '#6D28D9',
                    'dns_missing' => '#B45309',
                    'technically_unreachable' => '#C2410C',
                    'out_of_service' => '#7F1D1D',
                ],
                'scheduler_frequencies' => $schedulerFrequencies,
                'storage_analysis_schedule_keys' => [
                    'weekly' => 'rrze_msm_storage_weekly',
                    'twiceweekly' => 'rrze_msm_storage_twice_weekly',
                    'daily' => 'rrze_msm_storage_daily',
                    'twicedaily' => 'rrze_msm_storage_twice_daily',
                    'fourtimesdaily' => 'rrze_msm_storage_four_times_daily',
                ],
                'shortcode_block_analysis_schedule_keys' => [
                    'weekly' => 'rrze_msm_shortcode_block_weekly',
                    'twiceweekly' => 'rrze_msm_shortcode_block_twice_weekly',
                    'daily' => 'rrze_msm_shortcode_block_daily',
                    'twicedaily' => 'rrze_msm_shortcode_block_twice_daily',
                    'fourtimesdaily' => 'rrze_msm_shortcode_block_four_times_daily',
                ],
            ],
            'menu_settings' => [
                'page_title' => __('RRZE Multisite Manager', 'rrze-multisite-manager'),
                'menu_title' => __('Multisite Manager', 'rrze-multisite-manager'),
                'capability' => 'rrze_multisite_manager_access',
                'parent_slug' => 'rrze-multisite-manager-dashboard',
                'dashboard_slug' => 'rrze-multisite-manager-dashboard',
                'environment_overview_slug' => 'rrze-multisite-manager-environment-overview',
                'site_overview_slug' => 'rrze-multisite-manager-site-overview',
                'plugin_overview_slug' => 'rrze-multisite-manager-plugin-overview',
                'plugin_details_slug' => 'rrze-multisite-manager-plugin-details',
                'theme_overview_slug' => 'rrze-multisite-manager-theme-overview',
                'theme_details_slug' => 'rrze-multisite-manager-theme-details',
                'site_details_slug' => 'rrze-multisite-manager-site-details',
                'site_storage_analysis_slug' => 'rrze-multisite-manager-site-storage-analysis',
                'site_storage_analysis_media_slug' => 'rrze-multisite-manager-media-storage-analysis',
                'shortcode_block_analysis_slug' => 'rrze-multisite-manager-shortcodes-blocks',
                'shortcode_block_analysis_tools_slug' => 'rrze-multisite-manager-shortcodes-blocks-tools',
                'site_status_slug' => 'rrze-multisite-manager-site-status',
                'monitoring_slug' => 'rrze-multisite-manager-monitoring',
                'settings_slug' => 'rrze-multisite-manager-settings',
            ],
            'visibility' => [
                'superadmin_only_site_options' => [
                    'rrze_settings',
                    'fau_api',
                    'fau_api_key',
                    'rrze_faudir_options',
                    'rrze_search_settings',
                    'rrze-jobs',
                    'rrze-lectures',
                ],
            ],
            'settings_sections' => [
                [
                    'id' => 'dashboard',
                    'title' => __('Dashboard', 'rrze-multisite-manager'),
                    'description' => __('Settings for dashboard widgets and activity metrics.', 'rrze-multisite-manager'),
                ],
                [
                    'id' => 'users',
                    'title' => __('Users', 'rrze-multisite-manager'),
                    'description' => __('Default display settings for the network-wide user list.', 'rrze-multisite-manager'),
                ],
                [
                    'id' => 'monitoring',
                    'title' => __('Monitoring', 'rrze-multisite-manager'),
                    'description' => __('Settings for technical reachability and availability checks.', 'rrze-multisite-manager'),
                ],
                [
                    'id' => 'reporting',
                    'title' => __('Website Status Report', 'rrze-multisite-manager'),
                    'description' => __('Settings for the central website status report.', 'rrze-multisite-manager'),
                ],
                [
                    'id' => 'debugging',
                    'title' => __('Debugging', 'rrze-multisite-manager'),
                    'description' => __('Optional logging for background processes.', 'rrze-multisite-manager'),
                ],
            ],
            'settings_fields' => [
                'dashboard' => [
                    [
                        'name' => 'activity_site_limit',
                        'label' => __('Default number of rows in output tables', 'rrze-multisite-manager'),
                        'desc' => __('Default value N for site tables in the dashboard. This value also appears in the selector above the table.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 10,
                        'min' => 1,
                    ],
                    [
                        'name' => 'inactive_highlight_months',
                        'label' => __('Months until inactivity highlight', 'rrze-multisite-manager'),
                        'desc' => __('After how many months without new posts, pages, or media a site is highlighted in the long inactivity widget.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => self::INACTIVE_HIGHLIGHT_MONTHS,
                        'min' => 1,
                    ],
                ],
                'users' => [
                    [
                        'name' => 'orphaned_minimum_age_months',
                        'label' => __('Orphaned accounts: minimum account age (months)', 'rrze-multisite-manager'),
                        'desc' => __('Only users without website assignment who registered at least this many months ago count as orphaned. The filter is offered while Wordfence is active or activity records of the former rrze-netzwerk-audit plugin exist.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 12,
                        'min' => 1,
                        'max' => 240,
                    ],
                    [
                        'name' => 'orphaned_inactive_months',
                        'label' => __('Orphaned accounts: months since last login', 'rrze-multisite-manager'),
                        'desc' => __('Users whose last login recorded by Wordfence and whose last activity recorded by the former rrze-netzwerk-audit plugin are longer ago than this, or were never recorded, count as orphaned.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 12,
                        'min' => 1,
                        'max' => 240,
                    ],
                ],
                'reporting' => [
                    [
                        'name' => 'website_status_report_enabled',
                        'label' => __('Enable reporting', 'rrze-multisite-manager'),
                        'desc' => __('Creates a centrally scheduled email report for website statuses.', 'rrze-multisite-manager'),
                        'type' => 'checkbox',
                        'default' => false,
                    ],
                    [
                        'name' => 'website_status_report_frequency',
                        'label' => __('Cycle', 'rrze-multisite-manager'),
                        'desc' => __('For monthly reports, the report is sent on the first selected weekday of each month.', 'rrze-multisite-manager'),
                        'type' => 'select',
                        'default' => 'weekly',
                        'choices' => [
                            'weekly' => __('Weekly', 'rrze-multisite-manager'),
                            'biweekly' => __('Every two weeks', 'rrze-multisite-manager'),
                            'monthly' => __('Monthly', 'rrze-multisite-manager'),
                        ],
                    ],
                    [
                        'name' => 'website_status_report_weekday',
                        'label' => __('Weekday', 'rrze-multisite-manager'),
                        'type' => 'select',
                        'default' => '1',
                        'choices' => [
                            '0' => __('Sunday', 'rrze-multisite-manager'),
                            '1' => __('Monday', 'rrze-multisite-manager'),
                            '2' => __('Tuesday', 'rrze-multisite-manager'),
                            '3' => __('Wednesday', 'rrze-multisite-manager'),
                            '4' => __('Thursday', 'rrze-multisite-manager'),
                            '5' => __('Friday', 'rrze-multisite-manager'),
                            '6' => __('Saturday', 'rrze-multisite-manager'),
                        ],
                    ],
                    [
                        'name' => 'website_status_report_time',
                        'label' => __('Earliest sending time', 'rrze-multisite-manager'),
                        'desc' => __('The report is sent by the next WordPress Cron run at or after this local time.', 'rrze-multisite-manager'),
                        'type' => 'time',
                        'default' => '09:00',
                    ],
                    [
                        'name' => 'website_status_report_recipient',
                        'label' => __('Recipient email address', 'rrze-multisite-manager'),
                        'desc' => __('Defaults to the network administrator email address.', 'rrze-multisite-manager'),
                        'type' => 'email',
                        'default' => '',
                    ],
                    [
                        'name' => 'website_status_report_subject',
                        'label' => __('Mail subject', 'rrze-multisite-manager'),
                        'desc' => __('Defaults to the network domain. You can adjust the subject as needed.', 'rrze-multisite-manager'),
                        'type' => 'text',
                        'default' => $websiteStatusReportSubject,
                    ],
                ],
                'monitoring' => [
                    [
                        'name' => 'metrics_frequency',
                        'label' => __('Metrics cycle', 'rrze-multisite-manager'),
                        'desc' => __('How often the centrally scheduled metrics collection starts. Internal batch continuations are not affected.', 'rrze-multisite-manager'),
                        'type' => 'select',
                        'default' => 'fourtimesdaily',
                        'choices' => $schedulerFrequencyChoices,
                    ],
                    [
                        'name' => 'dashboard_metrics_history_frequency',
                        'label' => __('Dashboard metrics history cycle', 'rrze-multisite-manager'),
                        'desc' => __('How often current dashboard metric snapshots are retained as historical statistics. Current snapshots are always kept separately.', 'rrze-multisite-manager'),
                        'type' => 'select',
                        'default' => 'weekly',
                        'choices' => [
                            'disabled' => __('Disabled (keep existing statistics)', 'rrze-multisite-manager'),
                            'daily' => __('Daily', 'rrze-multisite-manager'),
                            'weekly' => __('Weekly', 'rrze-multisite-manager'),
                            'monthly' => __('Monthly', 'rrze-multisite-manager'),
                        ],
                    ],
                    [
                        'name' => 'dashboard_metrics_history_retention_months',
                        'label' => __('Keep dashboard metric statistics', 'rrze-multisite-manager'),
                        'desc' => __('Historical statistics older than this are deleted in small steps by the statistics run. Current snapshots of deleted websites are removed by the same run. Without a statistics cycle, nothing is deleted.', 'rrze-multisite-manager'),
                        'type' => 'select',
                        'default' => '24',
                        'choices' => [
                            '6' => __('6 months', 'rrze-multisite-manager'),
                            '12' => __('12 months', 'rrze-multisite-manager'),
                            '24' => __('24 months', 'rrze-multisite-manager'),
                            '36' => __('36 months', 'rrze-multisite-manager'),
                            '60' => __('60 months', 'rrze-multisite-manager'),
                            '0' => __('Unlimited', 'rrze-multisite-manager'),
                        ],
                    ],
                    [
                        'name' => 'plugin_theme_usage_frequency',
                        'label' => __('Plugin and theme usage cycle', 'rrze-multisite-manager'),
                        'desc' => __('How often the central index records which websites use each plugin and theme. Detail pages read this index instead of checking every website live.', 'rrze-multisite-manager'),
                        'type' => 'select',
                        'default' => 'twiceweekly',
                        'choices' => $schedulerFrequencyChoices,
                    ],
                    [
                        'name' => 'batch_size',
                        'label' => __('Websites per step (dashboard metrics and usage index)', 'rrze-multisite-manager'),
                        'desc' => __('Number of websites processed in each step of the dashboard metrics and of the plugin and theme usage index. Larger values complete a network pass faster but increase load per Cron request.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 25,
                        'min' => 5,
                        'max' => 100,
                    ],
                    [
                        'name' => 'storage_analysis_small_batch_frequency',
                        'label' => __('Small storage-analysis batch cycle', 'rrze-multisite-manager'),
                        'desc' => __('How often the central small storage-analysis batch is run.', 'rrze-multisite-manager'),
                        'type' => 'select',
                        'default' => 'twiceweekly',
                        'choices' => $schedulerFrequencyChoices,
                    ],
                    [
                        'name' => 'storage_analysis_medium_batch_frequency',
                        'label' => __('Medium storage-analysis batch cycle', 'rrze-multisite-manager'),
                        'desc' => __('How often the central medium storage-analysis batch is run.', 'rrze-multisite-manager'),
                        'type' => 'select',
                        'default' => 'twiceweekly',
                        'choices' => $schedulerFrequencyChoices,
                    ],
                    [
                        'name' => 'storage_analysis_large_batch_frequency',
                        'label' => __('Large storage-analysis batch cycle', 'rrze-multisite-manager'),
                        'desc' => __('How often the central large storage-analysis batch is run.', 'rrze-multisite-manager'),
                        'type' => 'select',
                        'default' => 'twiceweekly',
                        'choices' => $schedulerFrequencyChoices,
                    ],
                    [
                        'name' => 'storage_analysis_individual_frequency',
                        'label' => __('Individual storage-analysis cycle', 'rrze-multisite-manager'),
                        'desc' => __('How often individually scheduled storage analyses are run.', 'rrze-multisite-manager'),
                        'type' => 'select',
                        'default' => 'twiceweekly',
                        'choices' => $schedulerFrequencyChoices,
                    ],
                    [
                        'name' => 'storage_analysis_small_batch_media_threshold',
                        'label' => __('Media threshold for small storage-analysis batches', 'rrze-multisite-manager'),
                        'desc' => __('Websites at or below this number of media attachments are assigned to the small shared batch, unless their last successful active runtime exceeds its threshold.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 500,
                        'min' => 1,
                        'max' => 1000000,
                    ],
                    [
                        'name' => 'storage_analysis_medium_batch_media_threshold',
                        'label' => __('Media threshold for medium storage-analysis batches', 'rrze-multisite-manager'),
                        'desc' => __('Websites above the small-batch threshold and at or below this value are assigned to the medium shared batch, unless their last successful active runtime exceeds its threshold.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 2000,
                        'min' => 1,
                        'max' => 1000000,
                    ],
                    [
                        'name' => 'storage_analysis_large_batch_media_threshold',
                        'label' => __('Media threshold for large storage-analysis batches', 'rrze-multisite-manager'),
                        'desc' => __('Websites above the medium-batch threshold and at or below this value are assigned to the large shared batch, unless their last successful active runtime exceeds its threshold.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 5000,
                        'min' => 1,
                        'max' => 1000000,
                    ],
                    [
                        'name' => 'storage_analysis_small_batch_runtime_threshold_seconds',
                        'label' => __('Active runtime threshold for small storage-analysis batches in seconds', 'rrze-multisite-manager'),
                        'desc' => __('A website above this active runtime is moved from the small to the medium shared batch after a successful complete run.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 15,
                        'min' => 1,
                        'max' => 3600,
                    ],
                    [
                        'name' => 'storage_analysis_medium_batch_runtime_threshold_seconds',
                        'label' => __('Active runtime threshold for medium storage-analysis batches in seconds', 'rrze-multisite-manager'),
                        'desc' => __('A website above this active runtime is moved from the medium to the large shared batch after a successful complete run.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 180,
                        'min' => 1,
                        'max' => 3600,
                    ],
                    [
                        'name' => 'storage_analysis_large_batch_runtime_threshold_seconds',
                        'label' => __('Active runtime threshold for large storage-analysis batches in seconds', 'rrze-multisite-manager'),
                        'desc' => __('A website above this active runtime is moved from the large shared batch to an individual task after a successful complete run.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 480,
                        'min' => 1,
                        'max' => 3600,
                    ],
                    [
                        'name' => 'storage_analysis_medium_attachment_index_batch_size',
                        'label' => __('Media attachments per index step in medium storage analyses', 'rrze-multisite-manager'),
                        'desc' => __('Allowed values: 10 to 300. The default of 150 reduces Cron continuations where processing remains fast.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 150,
                        'min' => 10,
                        'max' => 300,
                    ],
                    [
                        'name' => 'storage_analysis_medium_index_write_batch_size',
                        'label' => __('Index segments written per step in medium storage analyses', 'rrze-multisite-manager'),
                        'desc' => __('Allowed values: 8 to 192. The default of 96 reduces Cron continuations where database writes remain fast.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 96,
                        'min' => 8,
                        'max' => 192,
                    ],
                    [
                        'name' => 'storage_analysis_shared_attachment_index_batch_size',
                        'label' => __('Media attachments per index step in shared storage analyses', 'rrze-multisite-manager'),
                        'desc' => __('Allowed values: 5 to 150. The default of 75 reduces Cron continuations for small shared batches.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 75,
                        'min' => 5,
                        'max' => 150,
                    ],
                    [
                        'name' => 'storage_analysis_shared_index_write_batch_size',
                        'label' => __('Index segments written per step in shared storage analyses', 'rrze-multisite-manager'),
                        'desc' => __('Allowed values: 4 to 128. The default of 64 reduces Cron continuations for small shared batches.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 64,
                        'min' => 4,
                        'max' => 128,
                    ],
                    [
                        'name' => 'storage_analysis_individual_attachment_index_batch_size',
                        'label' => __('Media attachments per index step in individual storage analyses', 'rrze-multisite-manager'),
                        'desc' => __('Allowed values: 25 to 1000. The default of 500 reduces Cron continuations for individual tasks.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 500,
                        'min' => 25,
                        'max' => 1000,
                    ],
                    [
                        'name' => 'storage_analysis_large_attachment_index_batch_size',
                        'label' => __('Media attachments per index step in large storage analyses', 'rrze-multisite-manager'),
                        'desc' => __('Allowed values: 25 to 600. The default of 300 reduces Cron continuations for large shared batches.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 300,
                        'min' => 25,
                        'max' => 600,
                    ],
                    [
                        'name' => 'storage_analysis_large_index_write_batch_size',
                        'label' => __('Index segments written per step in large storage analyses', 'rrze-multisite-manager'),
                        'desc' => __('Allowed values: 8 to 256. The default of 128 reduces continuation requests for large shared batches.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 128,
                        'min' => 8,
                        'max' => 256,
                    ],
                    [
                        'name' => 'storage_analysis_individual_index_write_batch_size',
                        'label' => __('Index segments written per step in individual storage analyses', 'rrze-multisite-manager'),
                        'desc' => __('Allowed values: 8 to 256. The default of 128 reduces Cron continuations for individual tasks.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 128,
                        'min' => 8,
                        'max' => 256,
                    ],
                    [
                        'name' => 'max_concurrent_workers',
                        'label' => __('Maximum concurrent background processes', 'rrze-multisite-manager'),
                        'desc' => __('Shared network-wide limit for storage analyses, shortcode and block analyses, plugin and theme usage collection and dashboard metrics. Availability checks are not counted. Each process uses one PHP worker and one database connection. Default: 3. Allowed values: 1 to 16. Waiting tasks resume automatically.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => self::DEFAULT_MAX_CONCURRENT_WORKERS,
                        'min' => 1,
                        'max' => self::MAX_CONCURRENT_WORKERS_LIMIT,
                    ],
                    [
                        'name' => 'shortcode_block_analysis_small_batch_frequency',
                        'label' => __('Small shortcode and block analysis batch cycle', 'rrze-multisite-manager'),
                        'desc' => __('How often the central batch for small content inventories is run.', 'rrze-multisite-manager'),
                        'type' => 'select',
                        'default' => 'twiceweekly',
                        'choices' => $schedulerFrequencyChoices,
                    ],
                    [
                        'name' => 'shortcode_block_analysis_medium_batch_frequency',
                        'label' => __('Medium shortcode and block analysis batch cycle', 'rrze-multisite-manager'),
                        'desc' => __('How often the central batch for medium content inventories is run.', 'rrze-multisite-manager'),
                        'type' => 'select',
                        'default' => 'twiceweekly',
                        'choices' => $schedulerFrequencyChoices,
                    ],
                    [
                        'name' => 'shortcode_block_analysis_large_batch_frequency',
                        'label' => __('Large shortcode and block analysis batch cycle', 'rrze-multisite-manager'),
                        'desc' => __('How often the central batch for large content inventories is run.', 'rrze-multisite-manager'),
                        'type' => 'select',
                        'default' => 'twiceweekly',
                        'choices' => $schedulerFrequencyChoices,
                    ],
                    [
                        'name' => 'shortcode_block_analysis_individual_frequency',
                        'label' => __('Individual shortcode and block analysis cycle', 'rrze-multisite-manager'),
                        'desc' => __('How often individually scheduled shortcode and block analyses are run.', 'rrze-multisite-manager'),
                        'type' => 'select',
                        'default' => 'twiceweekly',
                        'choices' => $schedulerFrequencyChoices,
                    ],
                    [
                        'name' => 'shortcode_block_analysis_small_batch_post_threshold',
                        'label' => __('Post and page threshold for the small content-analysis batch', 'rrze-multisite-manager'),
                        'desc' => __('Websites at or below this combined number of posts and pages initially enter the small shared batch.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 100,
                        'min' => 1,
                        'max' => 1000000,
                    ],
                    [
                        'name' => 'shortcode_block_analysis_medium_batch_post_threshold',
                        'label' => __('Post and page threshold for the medium content-analysis batch', 'rrze-multisite-manager'),
                        'desc' => __('Websites above the small threshold and at or below this combined number of posts and pages initially enter the medium shared batch. Larger websites enter the large batch.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 1000,
                        'min' => 1,
                        'max' => 1000000,
                    ],
                    [
                        'name' => 'shortcode_block_analysis_large_batch_post_threshold',
                        'label' => __('Post and page threshold for the large content-analysis batch', 'rrze-multisite-manager'),
                        'desc' => __('Websites above the medium threshold and at or below this combined number of posts and pages initially enter the large shared batch. Larger websites use an individual schedule.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 5000,
                        'min' => 1,
                        'max' => 1000000,
                    ],
                    [
                        'name' => 'shortcode_block_analysis_small_batch_runtime_threshold_seconds',
                        'label' => __('Active runtime threshold for the small content-analysis batch in seconds', 'rrze-multisite-manager'),
                        'desc' => __('After a successful run, a website above this active runtime is assigned at least to the medium batch.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 3,
                        'min' => 1,
                        'max' => 3600,
                    ],
                    [
                        'name' => 'shortcode_block_analysis_medium_batch_runtime_threshold_seconds',
                        'label' => __('Active runtime threshold for the medium content-analysis batch in seconds', 'rrze-multisite-manager'),
                        'desc' => __('After a successful run, a website above this active runtime is assigned to the large batch.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 15,
                        'min' => 1,
                        'max' => 3600,
                    ],
                    [
                        'name' => 'shortcode_block_analysis_large_batch_runtime_threshold_seconds',
                        'label' => __('Active runtime threshold for the large content-analysis batch in seconds', 'rrze-multisite-manager'),
                        'desc' => __('After a successful run, a website above this active runtime is assigned to an individual schedule.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 60,
                        'min' => 1,
                        'max' => 3600,
                    ],
                    [
                        'name' => 'local_analysis_editor_access',
                        'label' => __('Editor access to the analyses of their website', 'rrze-multisite-manager'),
                        'desc' => __('Editors see the storage analysis and the shortcode and block analysis of their website under Tools. In the storage analysis they see only media library files and can delete only media library entries they are allowed to delete; the shortcode and block analysis is read-only for them. Authors get no access.', 'rrze-multisite-manager'),
                        'type' => 'checkbox',
                        'default' => self::LOCAL_ANALYSIS_EDITOR_ACCESS,
                    ],
                    [
                        'name' => 'show_local_analysis_request_notice',
                        'label' => __('Show analysis request notice on the websites', 'rrze-multisite-manager'),
                        'desc' => __('When a website has neither a saved result nor a planned storage or shortcode-and-block analysis, show local administrators and editors (with editor access) a notice under Tools that they can request the analysis by email. The notice starts nothing. When disabled, the relevant Tools page is hidden instead.', 'rrze-multisite-manager'),
                        'type' => 'checkbox',
                        'default' => false,
                    ],
                    [
                        'name' => 'local_analysis_request_email',
                        'label' => __('Email address for analysis requests', 'rrze-multisite-manager'),
                        'desc' => __('Shown in the request notice on the websites. Defaults to the network administrator email address.', 'rrze-multisite-manager'),
                        'type' => 'email',
                        'default' => '',
                    ],
                    [
                        'name' => 'storage_analysis_small_batch_timeout_minutes',
                        'label' => __('Maximum active runtime for small storage-analysis batches in minutes', 'rrze-multisite-manager'),
                        'desc' => __('Limits active processing time across short scheduled steps for each individual website in the small batch, not for the entire batch. Waiting for Cron or analysis capacity does not count.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 60,
                        'min' => 1,
                        'max' => 240,
                    ],
                    [
                        'name' => 'storage_analysis_medium_batch_timeout_minutes',
                        'label' => __('Maximum active runtime for medium storage-analysis batches in minutes', 'rrze-multisite-manager'),
                        'desc' => __('Limits active processing time across short scheduled steps for each individual website in the medium batch, not for the entire batch. Waiting for Cron or analysis capacity does not count.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 180,
                        'min' => 1,
                        'max' => 480,
                    ],
                    [
                        'name' => 'storage_analysis_individual_timeout_minutes',
                        'label' => __('Maximum active runtime for individual storage analyses in minutes', 'rrze-multisite-manager'),
                        'desc' => __('Limits active processing time across short scheduled steps for individual websites. Waiting for Cron or analysis capacity does not count. Values up to twelve hours are allowed.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 360,
                        'min' => 1,
                        'max' => 720,
                    ],
                    [
                        'name' => 'storage_analysis_large_batch_timeout_minutes',
                        'label' => __('Maximum active runtime for large storage-analysis batches in minutes', 'rrze-multisite-manager'),
                        'desc' => __('Limits active processing time across short scheduled steps for each individual website in the large batch. Waiting for Cron does not count.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 480,
                        'min' => 1,
                        'max' => 720,
                    ],
                    [
                        'name' => 'storage_analysis_plugin_upload_folders',
                        'label' => __('Plugin folders in the uploads directory', 'rrze-multisite-manager'),
                        'desc' => __('Folders that plugins create in the uploads directory of a website for their own files. The storage analysis assigns their files to the plugin instead of listing them as unused. A folder can only be deleted while its plugin is not active on the website; editions such as "-pro" or "-lite" count as the plugin. One plugin per folder; empty rows are ignored.', 'rrze-multisite-manager'),
                        'type' => 'plugin_folder_map',
                        'default' => self::STORAGE_PLUGIN_UPLOAD_FOLDER_DEFAULTS,
                    ],
                    [
                        'name' => 'storage_analysis_orphan_files_limit',
                        'label' => __('Maximum number of files for the orphan check', 'rrze-multisite-manager'),
                        'desc' => __('Only the largest potentially orphaned files up to this limit are checked for references in post and page content. The total number of detected files remains visible.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 250,
                        'min' => 10,
                        'max' => 5000,
                    ],
                    [
                        'name' => 'shortcode_block_analysis_timeout_minutes',
                        'label' => __('Maximum shortcode and block analysis runtime in minutes', 'rrze-multisite-manager'),
                        'desc' => __('This limit applies to active PHP processing across resumable shortcode and block analysis steps. Waiting for the next Cron request does not count.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 60,
                        'min' => 1,
                        'max' => 1440,
                    ],
                    [
                        'name' => 'shortcode_block_analysis_value_max_kilobytes',
                        'label' => __('Maximum input size per post content (KiB)', 'rrze-multisite-manager'),
                        'desc' => __('This limit applies separately to the content of each post or page. It is not a cumulative limit for an entire website analysis.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 256,
                        'min' => 64,
                        'max' => 1024,
                    ],
                    [
                        'name' => 'shortcode_block_result_entry_limit',
                        'label' => __('Maximum stored findings per website and type', 'rrze-multisite-manager'),
                        'desc' => __('Cumulative limit for one website analysis, applied separately to shortcodes and blocks. A shortcode finding is one occurrence; a block finding is one block type in one post, regardless of how often it occurs there. Further findings are counted but not stored. Default: 1000. Allowed values: 100 to 5000.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 1000,
                        'min' => 100,
                        'max' => 5000,
                    ],
                    [
                        'name' => 'monitoring_frequency',
                        'label' => __('Availability check cycle', 'rrze-multisite-manager'),
                        'desc' => __('How often the centrally scheduled availability check starts. Internal batch continuations are not affected.', 'rrze-multisite-manager'),
                        'type' => 'select',
                        'default' => 'fourtimesdaily',
                        'choices' => $schedulerFrequencyChoices,
                    ],
                    [
                        'name' => 'availability_batch_size',
                        'label' => __('Websites per availability-check batch', 'rrze-multisite-manager'),
                        'desc' => __('Number of websites checked in one availability-monitoring Cron request. The default of 10 keeps failed DNS or HTTP requests within the request budget; larger values can speed up healthy networks but may require more continuations when websites time out.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 10,
                        'min' => 1,
                        'max' => 25,
                    ],
                    [
                        'name' => 'availability_ignored_statuses',
                        'label' => __('Ignore websites', 'rrze-multisite-manager'),
                        'desc' => __('Exclude websites with the following statuses from the availability check.', 'rrze-multisite-manager'),
                        'type' => 'multiselect',
                        'default' => [],
                        'choices' => [
                            'archived' => __('Archived', 'rrze-multisite-manager'),
                            'blocked' => __('Blocked', 'rrze-multisite-manager'),
                            'deleted' => __('Marked for deletion', 'rrze-multisite-manager'),
                        ],
                    ],
                    [
                        'name' => 'provisioning_grace_hours',
                        'label' => __('Provisioning grace period in hours', 'rrze-multisite-manager'),
                        'desc' => __('As long as a new site is younger than this grace period, it remains in status "Provisioning in progress" during technical problems instead of immediately counting as an issue.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 48,
                        'min' => 0,
                        'max' => 720,
                    ],
                    [
                        'name' => 'dns_failure_threshold',
                        'label' => __('Threshold for DNS failure runs', 'rrze-multisite-manager'),
                        'desc' => __('Only after this number of consecutive DNS failures is the operational status set to "DNS missing".', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 2,
                        'min' => 1,
                        'max' => 20,
                    ],
                    [
                        'name' => 'http_failure_threshold',
                        'label' => __('Threshold for HTTP failure runs', 'rrze-multisite-manager'),
                        'desc' => __('Only after this number of consecutive HTTP failures is the operational status set to "Technically unreachable".', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 2,
                        'min' => 1,
                        'max' => 20,
                    ],
                    [
                        'name' => 'run_log_entries',
                        'label' => __('Retained monitoring runs', 'rrze-multisite-manager'),
                        'desc' => __('How many completed monitoring runs remain stored in the log.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 20,
                        'min' => 5,
                        'max' => 200,
                    ],
                    [
                        'name' => 'recent_event_entries',
                        'label' => __('Visible issues', 'rrze-multisite-manager'),
                        'desc' => __('How many entries are shown at most in the "Recently detected anomalies" table.', 'rrze-multisite-manager'),
                        'type' => 'number',
                        'default' => 30,
                        'min' => 10,
                        'max' => 500,
                    ],
                ],
                'debugging' => [
                    [
                        'name' => 'logging',
                        'label' => __('Logging', 'rrze-multisite-manager'),
                        'desc' => __('Send informational messages to the info channel.', 'rrze-multisite-manager'),
                        'type' => 'checkbox',
                        'default' => false,
                    ],
                    [
                        'name' => 'fine_grained',
                        'label' => __('Fine-grained debugging', 'rrze-multisite-manager'),
                        'desc' => __('Also send intermediate steps of background runs to the info channel, such as analysis phases, Cron slices and batch queue handling. Without this option, only the start and end of each website analysis are logged. Requires logging.', 'rrze-multisite-manager'),
                        'type' => 'checkbox',
                        'default' => false,
                    ],
                ],
            ],
        ];
    }

    public function getOptionName(): string {
        return $this->config['option_name'];
    }

    /** Network setting "Editor access"; Config default while it was never saved. */
    public function isLocalAnalysisEditorAccessEnabled(): bool {
        $options = get_site_option($this->getOptionName(), []);

        if (is_array($options) && array_key_exists('monitoring_local_analysis_editor_access', $options)) {
            return !empty($options['monitoring_local_analysis_editor_access']);
        }

        return (bool)self::LOCAL_ANALYSIS_EDITOR_ACCESS;
    }

    /** Dashboard setting "Months until inactivity highlight", at least 1. */
    public function getInactiveHighlightMonths(): int {
        $options = get_site_option($this->getOptionName(), []);

        if (is_array($options) && array_key_exists('dashboard_inactive_highlight_months', $options)) {
            return max(1, (int)$options['dashboard_inactive_highlight_months']);
        }

        return self::INACTIVE_HIGHLIGHT_MONTHS;
    }

    /** Address of the request notice: setting, otherwise network administrator email. */
    public function getLocalAnalysisRequestEmail(): string {
        $options = get_site_option($this->getOptionName(), []);
        $email = is_array($options) ? sanitize_email((string)($options['monitoring_local_analysis_request_email'] ?? '')) : '';

        if ($email !== '') {
            return $email;
        }

        $email = sanitize_email((string)get_network_option(get_current_network_id(), 'admin_email', ''));

        return $email !== '' ? $email : sanitize_email((string)get_site_option('admin_email', ''));
    }

    public function shouldShowLocalAnalysisRequestNotice(): bool {
        $options = get_site_option($this->getOptionName(), []);

        return is_array($options) && !empty($options['monitoring_show_local_analysis_request_notice']);
    }

    public function getSiteStatusColors(): array {
        return (array)($this->config['constants']['site_status_colors'] ?? []);
    }

    public function getSiteStatusColor(string $status, string $fallback = '#343a40'): string {
        $colors = $this->getSiteStatusColors();

        return isset($colors[$status]) && is_string($colors[$status])
            ? $colors[$status]
            : $fallback;
    }

    public function getRequiredWpVersion(): string {
        return (string)($this->config['constants']['wp_version'] ?? '');
    }

    public function getRequiredPhpVersion(): string {
        return (string)($this->config['constants']['php_version'] ?? '');
    }

    public function getMenuSettings(): array {
        return $this->config['menu_settings'];
    }

    public function getVisibilitySettings(): array {
        return $this->config['visibility'] ?? [];
    }

    public function getMetricsCacheTtl(): int {
        return (int)($this->config['constants']['metrics_cache_ttl'] ?? HOUR_IN_SECONDS);
    }

    public function getMonitoringScheduleSlug(): string {
        return (string)($this->config['constants']['monitoring_schedule_slug'] ?? 'rrze_msm_every_six_hours');
    }

    public function getMonitoringInterval(): int {
        return (int)($this->config['constants']['monitoring_interval'] ?? (6 * HOUR_IN_SECONDS));
    }

    public function getMonitoringHook(): string {
        return (string)($this->config['constants']['monitoring_hook'] ?? 'rrze_msm_check_site_availability');
    }

    public function getStorageAnalysisHook(): string {
        return (string)($this->config['constants']['storage_analysis_hook'] ?? 'rrze_msm_run_site_storage_analysis');
    }

    public function getStorageAnalysisBatchHook(): string {
        return (string)($this->config['constants']['storage_analysis_batch_hook'] ?? 'rrze_msm_run_site_storage_analysis_batch');
    }

    public function getStorageAnalysisMediumBatchHook(): string {
        return (string)($this->config['constants']['storage_analysis_medium_batch_hook'] ?? 'rrze_msm_run_site_storage_analysis_medium_batch');
    }

    public function getStorageAnalysisLargeBatchHook(): string {
        return (string)($this->config['constants']['storage_analysis_large_batch_hook'] ?? 'rrze_msm_run_site_storage_analysis_large_batch');
    }

    /**
     * Plugin folders in the uploads directory: folder => plugin directory
     * (slug), one assignment per folder. Without a saved setting the defaults
     * apply. Older saved lists with several rows for one folder keep the
     * first row.
     *
     * @return array<string, string>
     */
    public function getStoragePluginUploadFolders(): array {
        $options = get_site_option($this->getOptionName(), []);
        $rows = is_array($options) && array_key_exists('monitoring_storage_analysis_plugin_upload_folders', $options) && is_array($options['monitoring_storage_analysis_plugin_upload_folders'])
            ? $options['monitoring_storage_analysis_plugin_upload_folders']
            : self::STORAGE_PLUGIN_UPLOAD_FOLDER_DEFAULTS;
        $map = [];
        $row = [];
        $folder = '';
        $plugin = '';

        foreach ($rows as $row) {
            $folder = is_array($row) ? (string)($row['folder'] ?? '') : '';
            $plugin = is_array($row) ? (string)($row['plugin'] ?? '') : '';

            if ($folder === '' || $plugin === '' || isset($map[$folder]) || in_array($folder, self::STORAGE_PLUGIN_UPLOAD_FOLDER_RESERVED, true) || isset(self::STORAGE_PROTECTED_UPLOAD_FOLDERS[$folder])) {
                continue;
            }

            $map[$folder] = $plugin;
        }

        return $map;
    }

    public function getStorageAnalysisOrphanFilesLimit(): int {
        $options = get_site_option($this->getOptionName(), []);
        $limit = is_array($options) ? (int)($options['monitoring_storage_analysis_orphan_files_limit'] ?? 250) : 250;

        return max(10, min(5000, $limit));
    }

    public function getStorageAnalysisSmallBatchMediaThreshold(): int {
        $options = get_site_option($this->getOptionName(), []);
        $threshold = is_array($options) ? (int)($options['monitoring_storage_analysis_small_batch_media_threshold'] ?? 500) : 500;

        return max(1, min(1000000, $threshold));
    }

    public function getStorageAnalysisMediumBatchMediaThreshold(): int {
        $options = get_site_option($this->getOptionName(), []);
        $smallThreshold = $this->getStorageAnalysisSmallBatchMediaThreshold();
        $threshold = is_array($options) ? (int)($options['monitoring_storage_analysis_medium_batch_media_threshold'] ?? 2000) : 2000;

        return max($smallThreshold, min(1000000, $threshold));
    }

    public function getStorageAnalysisLargeBatchMediaThreshold(): int {
        $options = get_site_option($this->getOptionName(), []);
        $mediumThreshold = $this->getStorageAnalysisMediumBatchMediaThreshold();
        $threshold = is_array($options) ? (int)($options['monitoring_storage_analysis_large_batch_media_threshold'] ?? 5000) : 5000;

        return max($mediumThreshold, min(1000000, $threshold));
    }

    public function getStorageAnalysisSmallBatchRuntimeThresholdSeconds(): int {
        $options = get_site_option($this->getOptionName(), []);
        $threshold = is_array($options) ? (int)($options['monitoring_storage_analysis_small_batch_runtime_threshold_seconds'] ?? 15) : 15;

        return max(1, min(3600, $threshold));
    }

    public function getStorageAnalysisMediumBatchRuntimeThresholdSeconds(): int {
        $options = get_site_option($this->getOptionName(), []);
        $smallThreshold = $this->getStorageAnalysisSmallBatchRuntimeThresholdSeconds();
        $threshold = is_array($options) ? (int)($options['monitoring_storage_analysis_medium_batch_runtime_threshold_seconds'] ?? 180) : 180;

        return max($smallThreshold, min(3600, $threshold));
    }

    public function getStorageAnalysisLargeBatchRuntimeThresholdSeconds(): int {
        $options = get_site_option($this->getOptionName(), []);
        $mediumThreshold = $this->getStorageAnalysisMediumBatchRuntimeThresholdSeconds();
        $threshold = is_array($options) ? (int)($options['monitoring_storage_analysis_large_batch_runtime_threshold_seconds'] ?? 480) : 480;

        return max($mediumThreshold, min(3600, $threshold));
    }

    /** @deprecated Use getStorageAnalysisSmallBatchMediaThreshold(). */
    public function getStorageAnalysisBatchMediaThreshold(): int {
        return $this->getStorageAnalysisSmallBatchMediaThreshold();
    }

    /** @deprecated Use getStorageAnalysisSmallBatchRuntimeThresholdSeconds(). */
    public function getStorageAnalysisBatchRuntimeThresholdSeconds(): int {
        return $this->getStorageAnalysisSmallBatchRuntimeThresholdSeconds();
    }

    public function getStorageAnalysisAttachmentIndexBatchSize(string $assignmentMode): int {
        $options = get_site_option($this->getOptionName(), []);
        $isIndividual = $assignmentMode === 'site';
        $isMedium = $assignmentMode === 'medium-batch';
        $isLarge = $assignmentMode === 'large-batch';
        $option = $isIndividual
            ? 'monitoring_storage_analysis_individual_attachment_index_batch_size'
            : ($isLarge ? 'monitoring_storage_analysis_large_attachment_index_batch_size' : ($isMedium ? 'monitoring_storage_analysis_medium_attachment_index_batch_size' : 'monitoring_storage_analysis_shared_attachment_index_batch_size'));
        $default = $isIndividual ? 500 : ($isLarge ? 300 : ($isMedium ? 150 : 75));
        $size = is_array($options) ? (int)($options[$option] ?? $default) : $default;
        $legacyDefault = $isIndividual ? 50 : ($isLarge ? 60 : ($isMedium ? 35 : 25));
        if ($size === $legacyDefault) {
            $size = $default;
        }

        return $isIndividual ? max(25, min(1000, $size)) : ($isLarge ? max(25, min(600, $size)) : ($isMedium ? max(10, min(300, $size)) : max(5, min(150, $size))));
    }

    public function getStorageAnalysisIndexWriteBatchSize(string $assignmentMode): int {
        $options = get_site_option($this->getOptionName(), []);
        $isIndividual = $assignmentMode === 'site';
        $isMedium = $assignmentMode === 'medium-batch';
        $isLarge = $assignmentMode === 'large-batch';
        $option = $isIndividual
            ? 'monitoring_storage_analysis_individual_index_write_batch_size'
            : ($isLarge ? 'monitoring_storage_analysis_large_index_write_batch_size' : ($isMedium ? 'monitoring_storage_analysis_medium_index_write_batch_size' : 'monitoring_storage_analysis_shared_index_write_batch_size'));
        $default = $isIndividual ? 128 : ($isLarge ? 128 : ($isMedium ? 96 : 64));
        $size = is_array($options) ? (int)($options[$option] ?? $default) : $default;
        $legacyDefault = $isIndividual ? 24 : ($isLarge ? 24 : ($isMedium ? 20 : 16));
        if ($size === $legacyDefault) {
            $size = $default;
        }

        return $isIndividual || $isLarge ? max(8, min(256, $size)) : ($isMedium ? max(8, min(192, $size)) : max(4, min(128, $size)));
    }

    public function getMaxConcurrentWorkers(): int {
        $options = get_site_option($this->getOptionName(), []);
        $limit = is_array($options) ? (int)($options['monitoring_max_concurrent_workers'] ?? self::DEFAULT_MAX_CONCURRENT_WORKERS) : self::DEFAULT_MAX_CONCURRENT_WORKERS;
        return max(1, min(self::MAX_CONCURRENT_WORKERS_LIMIT, $limit));
    }

    public function getStorageAnalysisMaxConcurrentRuns(): int {
        // A value saved by the former setting is ignored.
        return self::STORAGE_ANALYSIS_CONCURRENT_RUNS;
    }

    public function getMonitoringBatchSize(): int {
        $options = get_site_option($this->getOptionName(), []);
        $size = is_array($options) ? (int)($options['monitoring_batch_size'] ?? 25) : 25;

        return max(5, min(100, $size));
    }

    public function getAvailabilityMonitoringBatchSize(): int {
        $options = get_site_option($this->getOptionName(), []);
        $default = (int)($this->config['constants']['availability_monitoring_batch_size'] ?? 10);
        $size = is_array($options) ? (int)($options['monitoring_availability_batch_size'] ?? $default) : $default;

        return max(1, min(25, $size));
    }

    public function getAvailabilityMonitoringRequestBudgetSeconds(): int {
        return max(10, min(240, (int)($this->config['constants']['availability_monitoring_request_budget_seconds'] ?? 45)));
    }

    public function getAvailabilityMonitoringHttpTimeoutSeconds(): int {
        return max(1, min(30, (int)($this->config['constants']['availability_monitoring_http_timeout_seconds'] ?? 4)));
    }

    public function getAvailabilityMonitoringHttpFallbackTimeoutSeconds(): int {
        return max(1, min(30, (int)($this->config['constants']['availability_monitoring_http_fallback_timeout_seconds'] ?? 2)));
    }

    public function getNetworkCronCleanupBatchSize(): int {
        return max(25, min(250, (int)($this->config['constants']['network_cron_cleanup_batch_size'] ?? 100)));
    }

    /**
     * Provider of a known shortcode, or an empty array for unknown names.
     *
     * @return array{plugin: string, file: string}|array{}
     */
    public function getKnownShortcode(string $shortcode): array {
        $entry = self::KNOWN_SHORTCODES[$shortcode] ?? (self::KNOWN_SHORTCODES[strtolower($shortcode)] ?? null);

        if (!is_array($entry) || trim((string)($entry['plugin'] ?? '')) === '') {
            return [];
        }

        return [
            'plugin' => (string)$entry['plugin'],
            'file' => (string)($entry['file'] ?? ''),
        ];
    }

    public function getShortcodeBlockResultEntryLimit(): int {
        $options = get_site_option($this->getOptionName(), []);
        $default = (int)($this->config['constants']['shortcode_block_result_entry_limit'] ?? 1000);
        $limit = is_array($options)
            ? (int)($options['monitoring_shortcode_block_result_entry_limit'] ?? $default)
            : $default;

        return max(100, min(5000, $limit));
    }

    public function getStorageAnalysisContentUsageMatchesLimit(): int {
        return max(1, min(50, (int)($this->config['constants']['storage_analysis_content_usage_matches_limit'] ?? 10)));
    }

    public function getStorageAnalysisTimeoutSeconds(string $assignmentMode = 'site'): int {
        $options = get_site_option($this->getOptionName(), []);
        $isSmall = $assignmentMode === 'small-batch';
        $isMedium = $assignmentMode === 'medium-batch';
        $isLarge = $assignmentMode === 'large-batch';
        $option = $isSmall
            ? 'monitoring_storage_analysis_small_batch_timeout_minutes'
            : ($isMedium ? 'monitoring_storage_analysis_medium_batch_timeout_minutes' : ($isLarge ? 'monitoring_storage_analysis_large_batch_timeout_minutes' : 'monitoring_storage_analysis_individual_timeout_minutes'));
        $default = $isSmall ? 60 : ($isMedium ? 180 : ($isLarge ? 480 : 360));
        $maximum = $isSmall ? 240 : ($isMedium ? 480 : 720);

        if (!is_array($options)) {
            return max(MINUTE_IN_SECONDS, $default * MINUTE_IN_SECONDS);
        }

        return max(
            MINUTE_IN_SECONDS,
            min($maximum * MINUTE_IN_SECONDS, (int)($options[$option] ?? ($options['monitoring_storage_analysis_timeout_minutes'] ?? $default)) * MINUTE_IN_SECONDS)
        );
    }

    public function getShortcodeBlockAnalysisHook(): string {
        return (string)($this->config['constants']['shortcode_block_analysis_hook'] ?? 'rrze_msm_run_shortcode_block_analysis_site');
    }

    public function getShortcodeBlockAnalysisBatchHook(): string {
        return (string)($this->config['constants']['shortcode_block_analysis_batch_hook'] ?? 'rrze_msm_run_shortcode_block_analysis_batch');
    }

    public function getLegacyShortcodeBlockAnalysisHook(): string {
        return 'rrze_msm_run_shortcode_block_analysis';
    }

    public function getShortcodeBlockAnalysisTimeoutSeconds(): int {
        $options = get_site_option($this->getOptionName(), []);
        $default = (int)($this->config['constants']['shortcode_block_analysis_timeout_minutes'] ?? 60);

        if (!is_array($options)) {
            return max(MINUTE_IN_SECONDS, $default * MINUTE_IN_SECONDS);
        }

        return max(
            MINUTE_IN_SECONDS,
            min(1440 * MINUTE_IN_SECONDS, (int)($options['monitoring_shortcode_block_analysis_timeout_minutes'] ?? $default) * MINUTE_IN_SECONDS)
        );
    }

    public function getShortcodeBlockAnalysisValueMaxBytes(): int {
        $options = get_site_option($this->getOptionName(), []);
        $default = (int)($this->config['constants']['shortcode_block_analysis_value_max_kilobytes'] ?? 256);
        $kilobytes = is_array($options)
            ? (int)($options['monitoring_shortcode_block_analysis_value_max_kilobytes'] ?? $default)
            : $default;

        return min(1024, max(64, $kilobytes)) * KB_IN_BYTES;
    }

    public function getShortcodeBlockSmallBatchPostThreshold(): int {
        return $this->getBoundedMonitoringOption('shortcode_block_analysis_small_batch_post_threshold', 100, 1, 1000000);
    }

    public function getShortcodeBlockMediumBatchPostThreshold(): int {
        return max(
            $this->getShortcodeBlockSmallBatchPostThreshold(),
            $this->getBoundedMonitoringOption('shortcode_block_analysis_medium_batch_post_threshold', 1000, 1, 1000000)
        );
    }

    public function getShortcodeBlockLargeBatchPostThreshold(): int {
        return max(
            $this->getShortcodeBlockMediumBatchPostThreshold(),
            $this->getBoundedMonitoringOption('shortcode_block_analysis_large_batch_post_threshold', 5000, 1, 1000000)
        );
    }

    public function getShortcodeBlockSmallBatchRuntimeThresholdSeconds(): int {
        return $this->getBoundedMonitoringOption('shortcode_block_analysis_small_batch_runtime_threshold_seconds', 3, 1, 3600);
    }

    public function getShortcodeBlockMediumBatchRuntimeThresholdSeconds(): int {
        return max(
            $this->getShortcodeBlockSmallBatchRuntimeThresholdSeconds(),
            $this->getBoundedMonitoringOption('shortcode_block_analysis_medium_batch_runtime_threshold_seconds', 15, 1, 3600)
        );
    }

    public function getShortcodeBlockLargeBatchRuntimeThresholdSeconds(): int {
        return max(
            $this->getShortcodeBlockMediumBatchRuntimeThresholdSeconds(),
            $this->getBoundedMonitoringOption('shortcode_block_analysis_large_batch_runtime_threshold_seconds', 60, 1, 3600)
        );
    }

    protected function getBoundedMonitoringOption(string $name, int $fallback, int $minimum, int $maximum): int {
        $options = get_site_option($this->getOptionName(), []);
        $value = is_array($options) ? (int)($options['monitoring_' . $name] ?? $fallback) : $fallback;

        return max($minimum, min($maximum, $value));
    }

    public function getMonitoringUserAgent(): string {
        return (string)($this->config['constants']['monitoring_user_agent'] ?? 'FAU-RRZE-MSM/1.2 (+https://www.wp.rrze.fau.de; mailto:webmaster@fau.de)');
    }

    /** @return array<string, array{hours: int, label: string}> */
    public function getSchedulerFrequencies(): array {
        return (array)($this->config['constants']['scheduler_frequencies'] ?? []);
    }

    public function getSchedulerFrequencyHours(string $frequency): int {
        $frequencies = $this->getSchedulerFrequencies();

        return max(1, (int)($frequencies[$frequency]['hours'] ?? $frequencies['fourtimesdaily']['hours'] ?? 6));
    }

    public function hasSchedulerFrequency(string $frequency): bool {
        return array_key_exists($frequency, $this->getSchedulerFrequencies());
    }

    public function getSchedulerFrequencyLabel(string $frequency): string {
        $frequencies = $this->getSchedulerFrequencies();

        return (string)($frequencies[$frequency]['label'] ?? $frequencies['fourtimesdaily']['label'] ?? '');
    }

    public function getSchedulerFrequencyFromHours(int $hours): string {
        foreach (array_reverse($this->getSchedulerFrequencies(), true) as $key => $frequency) {
            if ($hours <= (int)($frequency['hours'] ?? 0)) {
                return (string)$key;
            }
        }

        return 'weekly';
    }

    public function getStorageAnalysisScheduleKey(string $frequency): string {
        $keys = (array)($this->config['constants']['storage_analysis_schedule_keys'] ?? []);

        return (string)($keys[$frequency] ?? $keys['twiceweekly'] ?? '');
    }

    /** @return array<string, string> */
    public function getStorageAnalysisScheduleKeys(): array {
        return (array)($this->config['constants']['storage_analysis_schedule_keys'] ?? []);
    }

    public function getShortcodeBlockAnalysisScheduleKey(string $frequency): string {
        $keys = (array)($this->config['constants']['shortcode_block_analysis_schedule_keys'] ?? []);

        return (string)($keys[$frequency] ?? $keys['twiceweekly'] ?? '');
    }

    /** @return array<string, string> */
    public function getShortcodeBlockAnalysisScheduleKeys(): array {
        return (array)($this->config['constants']['shortcode_block_analysis_schedule_keys'] ?? []);
    }

    public function getSections(): array {
        return $this->config['settings_sections'];
    }

    public function getFields(): array {
        return $this->config['settings_fields'];
    }
}
