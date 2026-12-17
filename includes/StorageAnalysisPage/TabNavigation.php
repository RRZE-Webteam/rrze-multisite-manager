<?php

namespace RRZE\MultisiteManager\StorageAnalysisPage;

defined('ABSPATH') || exit;

/**
 * Tab bar of the storage analysis page: underline tabs as in the monitoring
 * settings (design system TabPanel), server-side links, counters for the
 * cleanup and metadata tabs. The file details are no tab; while they are
 * open, no tab is marked as current.
 */
class TabNavigation {
    protected PageContext $context;

    public function __construct(PageContext $context) {
        $this->context = $context;
    }

    public function render(): string {
        $tabs = [
            'overview' => [__('Overview', 'rrze-multisite-manager'), null],
            'distribution' => [__('Storage distribution', 'rrze-multisite-manager'), null],
            'cleanup' => [__('Clean up', 'rrze-multisite-manager'), $this->context->getCleanupCount()],
            'metadata' => [__('Missing metadata', 'rrze-multisite-manager'), $this->context->getMetadataCount()],
        ];
        $current = $this->context->getView();
        $html = '<nav class="rrze-msm-subtabs rrze-msm-underline-tabs rrze-msm-storage-tabs" aria-label="' . esc_attr__('Storage analysis sections', 'rrze-multisite-manager') . '">';
        $key = '';
        $tab = [];

        foreach ($tabs as $key => $tab) {
            $html .= '<a class="rrze-msm-subtab' . ($key === $current ? ' is-active' : '') . '"'
                . ($key === $current ? ' aria-current="page"' : '')
                . ' href="' . esc_url($this->context->getUrl((string)$key)) . '">'
                . esc_html((string)$tab[0])
                . ($tab[1] !== null ? ' <span class="rrze-msm-subtab-count">' . esc_html(number_format_i18n((int)$tab[1])) . '</span>' : '')
                . '</a>';
        }

        return $html . '</nav>';
    }
}
