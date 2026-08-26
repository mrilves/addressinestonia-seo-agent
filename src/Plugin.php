<?php

namespace AddressInEstoniaSEOAgent;

use AddressInEstoniaSEOAgent\Admin\ConnectorActions;
use AddressInEstoniaSEOAgent\Admin\GoogleOAuthActions;
use AddressInEstoniaSEOAgent\Admin\TaskMinusOneDecisionActions;
use AddressInEstoniaSEOAgent\Admin\PhaseZeroDecisionActions;
use AddressInEstoniaSEOAgent\Admin\TopThreeActionActions;
use AddressInEstoniaSEOAgent\Admin\CrawlLiteActions;
use AddressInEstoniaSEOAgent\Admin\Menu;
use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Core\RestRouter;
use AddressInEstoniaSEOAgent\Core\Scheduler;
use AddressInEstoniaSEOAgent\Support\Health;
use AddressInEstoniaSEOAgent\Support\ConnectorSettingsRepository;
use AddressInEstoniaSEOAgent\Support\CompanyFormationShortcode;
use AddressInEstoniaSEOAgent\Support\SwitchServiceProviderShortcode;
use AddressInEstoniaSEOAgent\Support\FrontendEventTracker;
use AddressInEstoniaSEOAgent\Support\ClarityHeadTag;
use AddressInEstoniaSEOAgent\Support\Options;

final class Plugin
{
    private static ?self $instance = null;

    private Logger $logger;
    private Health $health;
    private Menu $menu;
    private ConnectorActions $connector_actions;
    private GoogleOAuthActions $google_oauth_actions;
    private TaskMinusOneDecisionActions $task_minus_one_decisions;
    private PhaseZeroDecisionActions $phase_zero_decisions;
    private TopThreeActionActions $top_three_actions;
    private CrawlLiteActions $crawl_lite_actions;
    private Scheduler $scheduler;
    private RestRouter $rest_router;
    private FrontendEventTracker $frontend_events;
    private ClarityHeadTag $clarity_head_tag;
    private CompanyFormationShortcode $company_formation_shortcode;
    private SwitchServiceProviderShortcode $switch_service_provider_shortcode;

    private function __construct()
    {
        $this->logger = new Logger();
        $this->health = new Health();
        $this->menu = new Menu($this->logger, $this->health);
        $this->connector_actions = new ConnectorActions($this->logger);
        $this->google_oauth_actions = new GoogleOAuthActions($this->logger);
        $this->task_minus_one_decisions = new TaskMinusOneDecisionActions($this->logger);
        $this->phase_zero_decisions = new PhaseZeroDecisionActions($this->logger);
        $this->top_three_actions = new TopThreeActionActions($this->logger);
        $this->crawl_lite_actions = new CrawlLiteActions($this->logger);
        $this->scheduler = new Scheduler($this->logger, $this->health);
        $this->rest_router = new RestRouter($this->logger, $this->health);
        $this->frontend_events = new FrontendEventTracker();
        $this->clarity_head_tag = new ClarityHeadTag();
        $this->company_formation_shortcode = new CompanyFormationShortcode();
        $this->switch_service_provider_shortcode = new SwitchServiceProviderShortcode();
    }

    public static function instance(): self
    {
        if (null === self::$instance) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function boot(): void
    {
        $this->ensure_defaults();

        add_action('admin_menu', [$this->menu, 'register']);
        add_action('admin_enqueue_scripts', [$this->menu, 'enqueue_assets']);
        add_action('rest_api_init', [$this->rest_router, 'register_routes']);
        $this->connector_actions->register();
        $this->google_oauth_actions->register();
        $this->task_minus_one_decisions->register();
        $this->phase_zero_decisions->register();
        $this->top_three_actions->register();
        $this->crawl_lite_actions->register();
        $this->frontend_events->register();
        $this->clarity_head_tag->register();
        $this->company_formation_shortcode->register();
        $this->switch_service_provider_shortcode->register();

        $this->scheduler->register_hooks();
        Scheduler::schedule_events();
    }

    private function ensure_defaults(): void
    {
        (new ConnectorSettingsRepository())->remove_legacy_paypal_connection();
        $settings = Options::get_settings();

        $defaults = [
            'reporting_window_days' => 7,
            'reporting_start_date' => '',
            'log_retention_days' => 30,
            'status' => 'parked-foundation',
            'automatic_refresh_enabled' => true,
            'clarity_head_enabled' => false,
            'clarity_project_id' => ClarityHeadTag::DEFAULT_PROJECT_ID,
        ];
        $merged_settings = array_merge($defaults, $settings);

        if ($merged_settings !== $settings) {
            Options::update_settings($merged_settings);
        }

        Options::update_version(AISEA_VERSION);
    }
}
