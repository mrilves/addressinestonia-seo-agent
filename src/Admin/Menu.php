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

        add_submenu_page(
            'aisea-dashboard',
            'Status',
            'Status',
            'manage_options',
            'aisea-dashboard',
            [$this, 'render_dashboard']
        );

        add_submenu_page(
            'aisea-dashboard',
            'Settings',
            'Settings',
            'manage_options',
            'aisea-settings',
            [new SettingsPage($this->logger, $this->health), 'render']
        );

        add_submenu_page(
            'aisea-dashboard',
            'Analytics Blueprint',
            'Analytics Blueprint',
            'manage_options',
            'aisea-analytics-blueprint',
            [new AnalyticsBlueprintPage($this->logger, $this->health), 'render']
        );

        add_submenu_page(
            'aisea-dashboard',
            'OpenGSC Blueprint',
            'OpenGSC Blueprint',
            'manage_options',
            'aisea-opengsc-blueprint',
            [new OpenGscBlueprintPage($this->logger), 'render']
        );

        add_submenu_page(
            'aisea-dashboard',
            'OpenGSC Connector Shell',
            'OpenGSC Connector',
            'manage_options',
            'aisea-opengsc-connector',
            [new OpenGscConnectorPage($this->logger), 'render']
        );

        add_submenu_page(
            'aisea-dashboard',
            'Reconciliation Summary',
            'Reconciliation Summary',
            'manage_options',
            'aisea-reconciliation-summary',
            [new ReconciliationSummaryPage($this->logger), 'render']
        );

        add_submenu_page(
            'aisea-dashboard',
            'Scheduled Local Report',
            'Scheduled Report',
            'manage_options',
            'aisea-scheduled-report',
            [new ScheduledReportPage($this->logger, $this->health), 'render']
        );

        add_submenu_page(
            'aisea-dashboard',
            'Task -1 Tracking Proof',
            'Tracking Proof',
            'manage_options',
            'aisea-tracking-proof',
            [new TrackingProofPage($this->logger), 'render']
        );

        add_submenu_page(
            'aisea-dashboard',
            'Phase 0 Tracking Health',
            'Tracking Health',
            'manage_options',
            'aisea-tracking-health',
            [new PhaseZeroReportPage($this->logger, $this->health), 'render']
        );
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
}
