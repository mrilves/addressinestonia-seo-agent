<?php

namespace AddressInEstoniaSEOAgent\Core;

use AddressInEstoniaSEOAgent\Support\ConnectorManifest;
use AddressInEstoniaSEOAgent\Support\ConnectorConfigurationSummary;
use AddressInEstoniaSEOAgent\Support\ConnectorRegistry;
use AddressInEstoniaSEOAgent\Support\ConnectorSettingsRepository;
use AddressInEstoniaSEOAgent\Support\AnalyticsBlueprint;
use AddressInEstoniaSEOAgent\Support\AnalyticsReport;
use AddressInEstoniaSEOAgent\Support\ConnectorSnapshotRepository;
use AddressInEstoniaSEOAgent\Support\ContentInventory;
use AddressInEstoniaSEOAgent\Support\CrawlAudit;
use AddressInEstoniaSEOAgent\Support\DraftContentSuggestions;
use AddressInEstoniaSEOAgent\Support\Ga4RequestAdapter;
use AddressInEstoniaSEOAgent\Support\Ga4ReadOnlyAdapter;
use AddressInEstoniaSEOAgent\Support\Ga4EvidenceQuality;
use AddressInEstoniaSEOAgent\Support\Health;
use AddressInEstoniaSEOAgent\Support\OpenGscBlueprint;
use AddressInEstoniaSEOAgent\Support\OpenGscConnector;
use AddressInEstoniaSEOAgent\Support\OpenGscDataMapper;
use AddressInEstoniaSEOAgent\Support\PhaseZeroReadiness;
use AddressInEstoniaSEOAgent\Support\PhaseZeroAnalyticsCleanup;
use AddressInEstoniaSEOAgent\Support\PhaseZeroDecisionRepository;
use AddressInEstoniaSEOAgent\Support\ReconciliationSummary;
use AddressInEstoniaSEOAgent\Support\ScheduledLocalReport;
use AddressInEstoniaSEOAgent\Support\ScheduledReportRepository;
use AddressInEstoniaSEOAgent\Support\TaskMinusOneChecklist;
use AddressInEstoniaSEOAgent\Support\TaskMinusOneDecisionRepository;
use AddressInEstoniaSEOAgent\Support\TaskMinusOneReconciliation;
use AddressInEstoniaSEOAgent\Support\TrackingHealthReport;
use AddressInEstoniaSEOAgent\Support\TopThreeRevenueGrowthReport;
use AddressInEstoniaSEOAgent\Support\SearchConsoleRequestAdapter;
use AddressInEstoniaSEOAgent\Support\SearchConsoleReadOnlyAdapter;
use AddressInEstoniaSEOAgent\Support\WooCommerceOrderAdapter;
use AddressInEstoniaSEOAgent\Support\ClarityReadOnlyAdapter;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

final class RestRouter
{
    private Logger $logger;
    private Health $health;
    private ConnectorSettingsRepository $connectors;
    private ConnectorConfigurationSummary $connector_configuration;
    private WooCommerceOrderAdapter $woocommerce_orders;
    private Ga4ReadOnlyAdapter $ga4;
    private Ga4EvidenceQuality $ga4_quality;
    private SearchConsoleReadOnlyAdapter $search_console;
    private ClarityReadOnlyAdapter $clarity;
    private TaskMinusOneReconciliation $task_minus_one;
    private TaskMinusOneDecisionRepository $decisions;
    private PhaseZeroReadiness $phase_zero_readiness;
    private PhaseZeroAnalyticsCleanup $phase_zero_cleanup;
    private PhaseZeroDecisionRepository $phase_zero_decisions;
    private AnalyticsBlueprint $analytics_blueprint;
    private OpenGscBlueprint $opengsc_blueprint;
    private OpenGscConnector $opengsc_connector;
    private Ga4RequestAdapter $ga4_adapter;
    private SearchConsoleRequestAdapter $search_console_adapter;
    private ReconciliationSummary $reconciliation_summary;
    private ScheduledReportRepository $scheduled_reports;
    private ScheduledLocalReport $scheduled_report;
    private TopThreeRevenueGrowthReport $top_three_report;
    private DraftContentSuggestions $draft_content_suggestions;
    private AnalyticsReport $analytics_report;

    public function __construct(Logger $logger, Health $health)
    {
        $this->logger = $logger;
        $this->health = $health;
        $this->connectors = new ConnectorSettingsRepository();
        $this->connector_configuration = new ConnectorConfigurationSummary($this->connectors);
        $this->woocommerce_orders = new WooCommerceOrderAdapter(
            $this->connectors,
            new ConnectorSnapshotRepository()
        );
        $this->ga4 = new Ga4ReadOnlyAdapter(
            $this->connectors,
            new ConnectorSnapshotRepository()
        );
        $this->ga4_quality = new Ga4EvidenceQuality(new ConnectorSnapshotRepository());
        $this->search_console = new SearchConsoleReadOnlyAdapter(
            $this->connectors,
            new ConnectorSnapshotRepository()
        );
        $this->clarity = new ClarityReadOnlyAdapter(
            $this->connectors,
            new ConnectorSnapshotRepository()
        );
        $this->task_minus_one = new TaskMinusOneReconciliation(
            new ConnectorSnapshotRepository(),
            $this->connectors
        );
        $this->decisions = new TaskMinusOneDecisionRepository();
        $this->phase_zero_readiness = new PhaseZeroReadiness(
            $this->task_minus_one,
            $this->decisions,
            new ConnectorSnapshotRepository()
        );
        $this->phase_zero_cleanup = new PhaseZeroAnalyticsCleanup(
            $this->connectors,
            new ConnectorSnapshotRepository()
        );
        $this->phase_zero_decisions = new PhaseZeroDecisionRepository();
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
        $this->top_three_report = new TopThreeRevenueGrowthReport();
        $this->draft_content_suggestions = new DraftContentSuggestions($this->top_three_report);
        $this->analytics_report = new AnalyticsReport();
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

        register_rest_route('aisea/v1', '/connector-configuration', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'connector_configuration'],
        ]);

        register_rest_route('aisea/v1', '/woocommerce-snapshot', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'woocommerce_snapshot'],
        ]);

        register_rest_route('aisea/v1', '/ga4-snapshot', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'ga4_snapshot'],
        ]);

        register_rest_route('aisea/v1', '/ga4-evidence-quality', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'ga4_evidence_quality'],
        ]);

        register_rest_route('aisea/v1', '/search-console-snapshot', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'search_console_snapshot'],
        ]);

        register_rest_route('aisea/v1', '/clarity-snapshot', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'clarity_snapshot'],
        ]);

        register_rest_route('aisea/v1', '/task-minus-one-reconciliation', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'task_minus_one_reconciliation'],
        ]);


        register_rest_route('aisea/v1', '/task-minus-one-decisions', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'task_minus_one_decisions'],
        ]);

        register_rest_route('aisea/v1', '/phase-0-readiness', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'phase_zero_readiness'],
        ]);

        register_rest_route('aisea/v1', '/phase-0-cleanup', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'phase_zero_cleanup'],
        ]);

        register_rest_route('aisea/v1', '/phase-0-decisions', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'phase_zero_decisions'],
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

        register_rest_route('aisea/v1', '/top-3-growth-report', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'top_three_growth_report'],
        ]);

        register_rest_route('aisea/v1', '/draft-content-suggestions', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'draft_content_suggestions'],
        ]);

        register_rest_route('aisea/v1', '/analytics-report', [
            'methods' => WP_REST_Server::READABLE,
            'permission_callback' => static function (): bool {
                return current_user_can('manage_options');
            },
            'callback' => [$this, 'analytics_report'],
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
        $readiness = $this->phase_zero_readiness->build();

        return new WP_REST_Response([
            'plugin' => 'Address in Estonia SEO Agent',
            'version' => AISEA_VERSION,
            'state' => $this->health->status_label(),
            'next_allowed_task' => $readiness['next_allowed_task'] ?? 'Task -1: Tracking Proof',
            'phase_0_allowed' => !empty($readiness['phase_0_allowed']),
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

    public function connector_configuration(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('Connector configuration summary endpoint requested.');

        return new WP_REST_Response($this->connector_configuration->build(), 200);
    }

    public function woocommerce_snapshot(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('WooCommerce local snapshot endpoint requested.');

        return new WP_REST_Response($this->woocommerce_orders->summary(), 200);
    }

    public function ga4_snapshot(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('GA4 read-only snapshot endpoint requested.');

        return new WP_REST_Response($this->ga4->summary(), 200);
    }

    public function ga4_evidence_quality(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('GA4 evidence quality endpoint requested.');

        return new WP_REST_Response($this->ga4_quality->build(), 200);
    }

    public function search_console_snapshot(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('Search Console read-only snapshot endpoint requested.');

        return new WP_REST_Response($this->search_console->summary(), 200);
    }

    public function clarity_snapshot(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('Microsoft Clarity read-only snapshot endpoint requested.');

        return new WP_REST_Response($this->clarity->summary(), 200);
    }

    public function task_minus_one_reconciliation(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('Task -1 reconciliation endpoint requested.');

        return new WP_REST_Response($this->task_minus_one->build(), 200);
    }

    public function task_minus_one_decisions(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('Task -1 decision history endpoint requested.');

        return new WP_REST_Response([
            'latest' => $this->decisions->latest(),
            'history' => $this->decisions->history_rows(),
        ], 200);
    }

    public function phase_zero_readiness(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('Phase 0 readiness endpoint requested.');

        return new WP_REST_Response($this->phase_zero_readiness->build(), 200);
    }

    public function phase_zero_cleanup(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('Phase 0 cleanup endpoint requested.');

        return new WP_REST_Response($this->phase_zero_cleanup->build(), 200);
    }

    public function phase_zero_decisions(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('Phase 0 decision history endpoint requested.');

        return new WP_REST_Response([
            'latest' => $this->phase_zero_decisions->latest(),
            'history' => $this->phase_zero_decisions->history_rows(),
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

    public function top_three_growth_report(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('Top 3 revenue growth report endpoint requested.');

        return new WP_REST_Response($this->top_three_report->build(), 200);
    }

    public function draft_content_suggestions(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('Draft-only content suggestions endpoint requested.');

        return new WP_REST_Response($this->draft_content_suggestions->build(), 200);
    }

    public function analytics_report(WP_REST_Request $request): WP_REST_Response
    {
        $this->logger->log('Analytics report endpoint requested.');

        return new WP_REST_Response($this->analytics_report->build(), 200);
    }
}
