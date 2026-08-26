<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\Health;

final class Menu
{
    private Logger $logger;
    private Health $health;

    public function __construct(Logger $logger, Health $health)
    {
        $this->logger = $logger;
        $this->health = $health;
    }

    public function register(): void
    {
        add_menu_page(
            'Address in Estonia SEO Agent',
            'AI SEO Agent',
            'manage_options',
            'aisea-dashboard',
            [$this, 'render_dashboard'],
            'dashicons-chart-area',
            58
        );

        $this->submenu('Growth overview', 'Overview', 'aisea-dashboard', [$this, 'render_dashboard']);
        $this->submenu('Top 3 Revenue Growth Report', 'Growth Actions', 'aisea-top-3-report', [new TopThreeReportPage($this->logger), 'render']);
        $this->submenu('Analytics Report', 'Analytics', 'aisea-analytics-report', [new AnalyticsReportPage($this->logger), 'render']);
        $this->submenu('Tracking and Revenue', 'Tracking & Revenue', 'aisea-reconciliation-summary', [new ReconciliationSummaryPage($this->logger), 'render']);
        $this->submenu('CrawlSEO Lite Audit', 'SEO Audit', 'aisea-crawl-audit', [new CrawlLitePage($this->logger), 'render']);
        $this->submenu('Draft-only Content Suggestions', 'Drafts', 'aisea-content-drafts', [new DraftContentSuggestionsPage($this->logger), 'render']);
        $this->submenu('Connections and Settings', 'Connections', 'aisea-settings', [new SettingsPage($this->logger, $this->health), 'render']);
        $this->submenu('System Health and Phase Gates', 'System Health', 'aisea-tracking-health', [new PhaseZeroReportPage($this->logger, $this->health), 'render']);

        // Preserve established URLs for audit history and technical detail
        // without forcing the owner to navigate twelve equally weighted tabs.
        $this->hidden('Analytics Blueprint', 'aisea-analytics-blueprint', [new AnalyticsBlueprintPage($this->logger, $this->health), 'render']);
        $this->hidden('OpenGSC Blueprint', 'aisea-opengsc-blueprint', [new OpenGscBlueprintPage($this->logger), 'render']);
        $this->hidden('OpenGSC Connector', 'aisea-opengsc-connector', [new OpenGscConnectorPage($this->logger), 'render']);
        $this->hidden('Scheduled Local Report', 'aisea-scheduled-report', [new ScheduledReportPage($this->logger, $this->health), 'render']);
        $this->hidden('Task -1 Tracking Proof', 'aisea-tracking-proof', [new TrackingProofPage($this->logger), 'render']);
    }

    public function enqueue_assets(string $hook_suffix): void
    {
        if (false === strpos($hook_suffix, 'aisea')) {
            return;
        }

        wp_enqueue_style('aisea-admin', AISEA_URL . 'assets/css/admin.css', [], AISEA_VERSION);
        wp_enqueue_script('aisea-admin', AISEA_URL . 'assets/js/admin.js', [], AISEA_VERSION, true);
    }

    public function render_dashboard(): void
    {
        (new StatusPage($this->logger, $this->health))->render();
    }

    private function submenu(string $page_title, string $menu_title, string $slug, callable $callback): void
    {
        add_submenu_page('aisea-dashboard', $page_title, $menu_title, 'manage_options', $slug, $callback);
    }

    private function hidden(string $page_title, string $slug, callable $callback): void
    {
        add_submenu_page(null, $page_title, $page_title, 'manage_options', $slug, $callback);
    }
}
