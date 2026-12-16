<?php

namespace RRZE\MultisiteManager;

use RRZE\MultisiteManager\StorageAnalysisPage\CleanupTab;
use RRZE\MultisiteManager\StorageAnalysisPage\DistributionTab;
use RRZE\MultisiteManager\StorageAnalysisPage\FileDetailsView;
use RRZE\MultisiteManager\StorageAnalysisPage\FileTable;
use RRZE\MultisiteManager\StorageAnalysisPage\MetadataTab;
use RRZE\MultisiteManager\StorageAnalysisPage\OverviewTab;
use RRZE\MultisiteManager\StorageAnalysisPage\PageContext;
use RRZE\MultisiteManager\StorageAnalysisPage\PageHeader;
use RRZE\MultisiteManager\StorageAnalysisPage\Permissions;
use RRZE\MultisiteManager\StorageAnalysisPage\TabNavigation;

defined('ABSPATH') || exit;

/**
 * Storage analysis page (network menu and Tools menu of a website).
 * Tabs: overview (default), storage distribution, clean up, missing
 * metadata; the file details are a drilldown view. Tabs are server-side
 * links (storage_tab); former values keep working (PageContext).
 *
 * Dashboard collects the data; the AJAX and form actions of the page are
 * handled by StorageAnalysisPage\RequestHandlers.
 */
class StorageAnalysisPage {
    protected Permissions $permissions;

    public function __construct(Permissions $permissions) {
        $this->permissions = $permissions;
    }

    /** @param array<string, mixed> $data Page data collected by Dashboard. */
    public function render(array $data): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation parameter (tab), resolved against the known tabs.
        $requested = isset($_GET['storage_tab']) ? (string)wp_unslash($_GET['storage_tab']) : '';
        $context = new PageContext($data, $this->permissions, $requested);
        $html = '<div class="wrap rrze-multisite-manager-admin rrze-msm-storage-page ' . esc_attr((string)($data['mode_class'] ?? '')) . '">'
            . '<div class="rrze-msm-page-shell">'
            . (new PageHeader($context))->render();

        if (!empty($data['site_summary'])) {
            $html .= (new TabNavigation($context))->render()
                . '<div class="rrze-msm-storage-tab-panel">' . $this->renderView($context) . '</div>';
        }

        return $html . '</div></div>';
    }

    protected function renderView(PageContext $context): string {
        $fileTable = new FileTable($context);
        $view = $context->getView();

        if ($view === 'distribution') {
            return $context->isAnalysisReady() ? (new DistributionTab($context, $fileTable))->render() : CleanupTab::renderMissingAnalysis();
        }

        if ($view === 'cleanup') {
            return $context->isAnalysisReady() ? (new CleanupTab($context, $fileTable))->render() : CleanupTab::renderMissingAnalysis();
        }

        if ($view === 'metadata') {
            return (new MetadataTab($context))->render();
        }

        if ($view === PageContext::FILE_VIEW) {
            return $this->renderBackLink($context) . (new FileDetailsView($context))->render();
        }

        return (new OverviewTab($context, $fileTable))->render();
    }

    /** Back to the tab the file details were opened from. */
    protected function renderBackLink(PageContext $context): string {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only navigation parameter (return tab).
        $returnTab = isset($_GET['return_tab']) ? PageContext::resolveView((string)wp_unslash($_GET['return_tab'])) : 'overview';

        if ($returnTab === PageContext::FILE_VIEW) {
            $returnTab = 'overview';
        }

        $args = $returnTab === 'cleanup' && $context->getRequestedCleanupFilter() !== '' ? ['cleanup_filter' => $context->getRequestedCleanupFilter()] : [];

        return '<p class="rrze-msm-storage-back"><a href="' . esc_url($context->getUrl($returnTab, $args)) . '">'
            . '<span aria-hidden="true">&larr; </span>' . esc_html__('Back', 'rrze-multisite-manager') . '</a></p>';
    }
}
