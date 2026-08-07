<?php

namespace AddressInEstoniaSEOAgent;

use AddressInEstoniaSEOAgent\Admin\ConnectorActions;
use AddressInEstoniaSEOAgent\Admin\Menu;
use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Core\RestRouter;
use AddressInEstoniaSEOAgent\Core\Scheduler;
use AddressInEstoniaSEOAgent\Support\Health;
use AddressInEstoniaSEOAgent\Support\Options;

final class Plugin
{
    private static ?self $instance = null;

    private Logger $logger;
    private Health $health;
    private Menu $menu;
    private ConnectorActions $connector_actions;
    private Scheduler $scheduler;
    private RestRouter $rest_router;

    private function __construct()
    {
        $this->logger = new Logger();
        $this->health = new Health();
        $this->menu = new Menu($this->logger, $this->health);
        $this->connector_actions = new ConnectorActions($this->logger);
        $this->scheduler = new Scheduler($this->logger, $this->health);
        $this->rest_router = new RestRouter($this->logger, $this->health);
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

        $this->scheduler->register_hooks();
    }

    private function ensure_defaults(): void
    {
        $settings = Options::get_settings();

        if (empty($settings)) {
            Options::update_settings([
                'reporting_window_days' => 7,
                'log_retention_days' => 30,
                'status' => 'parked-foundation',
            ]);
        }

        Options::update_version(AISEA_VERSION);
    }
}
