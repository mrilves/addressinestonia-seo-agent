<?php

namespace AddressInEstoniaSEOAgent\Core;

use AddressInEstoniaSEOAgent\Support\ConnectorManifest;
use AddressInEstoniaSEOAgent\Support\ConnectorRegistry;
use AddressInEstoniaSEOAgent\Support\ConnectorSettingsRepository;
use AddressInEstoniaSEOAgent\Support\AnalyticsBlueprint;
use AddressInEstoniaSEOAgent\Support\ConnectorSnapshotRepository;
use AddressInEstoniaSEOAgent\Support\ContentInventory;
use AddressInEstoniaSEOAgent\Support\CrawlAudit;
use AddressInEstoniaSEOAgent\Support\Ga4RequestAdapter;
use AddressInEstoniaSEOAgent\Support\Health;
use AddressInEstoniaSEOAgent\Support\OpenGscBlueprint;
use AddressInEstoniaSEOAgent\Support\OpenGscConnector;
use AddressInEstoniaSEOAgent\Support\OpenGscDataMapper;
use AddressInEstoniaSEOAgent\Support\ReconciliationSummary;
use AddressInEstoniaSEOAgent\Support\ScheduledLocalReport;
use AddressInEstoniaSEOAgent\Support\ScheduledReportRepository;
use AddressInEstoniaSEOAgent\Support\TaskMinusOneChecklist;
use AddressInEstoniaSEOAgent\Support\TrackingHealthReport;
use AddressInEstoniaSEOAgent\Support\SearchConsoleRequestAdapter;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

final class RestRouter
{
    private Logger $logger;
    private Health $health;
    private ConnectorSettingsRepository $connectors;
    private AnalyticsBlueprint $analytics_blueprint;
    private OpenGscBlueprint $opengsc_blueprint;
    private OpenGscConnector $opengsc_connector;
    private Ga4RequestAdapter $ga4_adapter;
    private SearchConsoleRequestAdapter $search_console_adapter;
    private ReconciliationSummary $reconciliation_summary;
    private ScheduledReportRepository $scheduled_reports;
    private ScheduledLocalReport $scheduled_report;

    public function __construct(Logger $logger, Health $health)
    {
        $this->logger = $logger;
        $this->health = $health;
        $this->connectors = new ConnectorSettingsRepository();
        $inventory = new ContentInventory();
        $this->analytics_blueprint = new AnalyticsBlueprint(
            $health,
            new ConnectorRegistry(),
            $inventory,
            new CrawlAudit($inventory)
        );
        $this->opengsc_blueprint = new OpenGscBlueprint();
        $this->opengsc_connector = new OpenGscConnector(
            new OpenGscDataMapper($inventory, new CrawlAudit($inventory), $this->connectors),
            new ConnectorSnapshotRepository(),
            new Ga4RequestAdapter(),
            new SearchConsoleRequestAdapter()
        );
        $this->ga4_adapter = new Ga4RequestAdapter();
        $this->search_console_adapter = new SearchConsoleRequestAdapter();
        $this->reconciliation_summary = new ReconciliationSummary(
            $this->connectors,
            new ConnectorSnapshotRepository(),
            $inventory,
            new CrawlAudit($inventory)
        );
        $this->scheduled_reports = new ScheduledReportRepository();
        $this->scheduled_report = new ScheduledLocalReport(
            new TrackingHealthReport($logger, $health, new TaskMinusOneChecklist(), new ConnectorRegistry()),
            $this->reconciliation_summary
        );
    }

    public function register_routes(): void
    {
        register_rest_route('aisea/v1', '/health', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'health'],
        ]);

        register_rest_route('aisea/v1', '/status', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'status'],
        ]);

        register_rest_route('aisea/v1', '/connectors', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'connectors'],
        ]);

        register_rest_route('aisea/v1', '/analytics-blueprint', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'analytics_blueprint'],
        ]);

        register_rest_route('aisea/v1', '/opengsc-blueprint', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'opengsc_blueprint'],
        ]);

        register_rest_route('aisea/v1', '/opengsc-connector', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'opengsc_connector'],
        ]);

        register_rest_route('aisea/v1', '/opengsc-adapters', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'opengsc_adapters'],
        ]);

        register_rest_route('aisea/v1', '/reconciliation-summary', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'reconciliation_summary'],
        ]);

        register_rest_route('aisea/v1', '/scheduled-report', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'scheduled_report'],
        ]);
    }

    public function health(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('Health endpoint requested.');

        return new WP_REST_Response($this->health->snapshot(), 200);
    }

    public function status(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('Status endpoint requested.');

        return new WP_REST_Response([
            'plugin' => 'Address in Estonia SEO Agent',
            'version' => AISEA_VERSION,
            'state' => $this->health->status_label(),
            'next_allowed_task' => 'Task -1: Tracking Proof',
        ], 200);
    }

    public function connectors(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('Connector summary endpoint requested.');

        return new WP_REST_Response([
            'manifest' => ConnectorManifest::definitions(),
            'connectors' => $this->connectors->public_summary(),
        ], 200);
    }

    public function analytics_blueprint(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('Analytics blueprint endpoint requested.');

        return new WP_REST_Response($this->analytics_blueprint->build(), 200);
    }

    public function opengsc_blueprint(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('OpenGSC blueprint endpoint requested.');

        return new WP_REST_Response($this->opengsc_blueprint->build(), 200);
    }

    public function opengsc_connector(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('OpenGSC connector endpoint requested.');

        return new WP_REST_Response($this->opengsc_connector->summary(), 200);
    }

    public function opengsc_adapters(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('OpenGSC request adapter endpoint requested.');

        return new WP_REST_Response([
            'ga4' => $this->ga4_adapter->build(),
            'search_console' => $this->search_console_adapter->build(),
        ], 200);
    }

    public function reconciliation_summary(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('Reconciliation summary endpoint requested.');

        return new WP_REST_Response($this->reconciliation_summary->build(), 200);
    }

    public function scheduled_report(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('Scheduled local report endpoint requested.');

        $latest = $this->scheduled_reports->latest();
        if (empty($latest)) {
            $latest = $this->scheduled_report->build();
        }

        return new WP_REST_Response([
            'latest' => $latest,
            'history' => $this->scheduled_reports->history_rows(),
            'export_markdown' => $this->scheduled_reports->export_markdown(),
        ], 200);
    }
}
