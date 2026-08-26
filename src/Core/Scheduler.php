<?php

namespace AddressInEstoniaSEOAgent\Core;

use AddressInEstoniaSEOAgent\Support\Health;
use AddressInEstoniaSEOAgent\Support\ConnectorSettingsRepository;
use AddressInEstoniaSEOAgent\Support\ConnectorSnapshotRepository;
use AddressInEstoniaSEOAgent\Support\ContentInventory;
use AddressInEstoniaSEOAgent\Support\CrawlAudit;
use AddressInEstoniaSEOAgent\Support\ReconciliationSummary;
use AddressInEstoniaSEOAgent\Support\ScheduledLocalReport;
use AddressInEstoniaSEOAgent\Support\ScheduledReportRepository;
use AddressInEstoniaSEOAgent\Support\TaskMinusOneChecklist;
use AddressInEstoniaSEOAgent\Support\TrackingHealthReport;
use AddressInEstoniaSEOAgent\Support\ConnectorRegistry;
use AddressInEstoniaSEOAgent\Support\AutomaticDataRefresh;

final class Scheduler
{
    public const HOURLY_HOOK = 'aisea_hourly_health_check';
    public const SIX_HOURLY_HOOK = 'aisea_six_hour_data_refresh';
    public const DAILY_HOOK = 'aisea_daily_rollup_check';
    public const WEEKLY_HOOK = 'aisea_weekly_local_report';
    public const ON_DEMAND_HOOK = 'aisea_run_data_refresh';

    private Logger $logger;
    private Health $health;
    private ScheduledReportRepository $report_repository;
    private ScheduledLocalReport $scheduled_report;
    private ConnectorSettingsRepository $connector_settings;
    private AutomaticDataRefresh $automatic_refresh;

    public function __construct(Logger $logger, Health $health)
    {
        $this->logger = $logger;
        $this->health = $health;
        $inventory = new ContentInventory();
        $crawl = new CrawlAudit($inventory);
        $this->connector_settings = new ConnectorSettingsRepository();
        $snapshots = new ConnectorSnapshotRepository();
        $tracking = new TrackingHealthReport($logger, $health, new TaskMinusOneChecklist(), new ConnectorRegistry());
        $reconciliation = new ReconciliationSummary(
            $this->connector_settings,
            $snapshots,
            $inventory,
            $crawl
        );
        $this->automatic_refresh = new AutomaticDataRefresh($this->connector_settings, $snapshots);
        $this->report_repository = new ScheduledReportRepository();
        $this->scheduled_report = new ScheduledLocalReport($tracking, $reconciliation);
    }

    public function register_hooks(): void
    {
        add_filter('cron_schedules', [$this, 'register_weekly_schedule']);
        add_action(self::HOURLY_HOOK, [$this, 'hourly_health_check']);
        add_action(self::SIX_HOURLY_HOOK, [$this, 'six_hour_data_refresh']);
        add_action(self::DAILY_HOOK, [$this, 'daily_rollup_check']);
        add_action(self::WEEKLY_HOOK, [$this, 'weekly_local_report']);
        add_action(self::ON_DEMAND_HOOK, [$this, 'on_demand_refresh']);
    }

    public static function schedule_events(): void
    {
        if (!wp_next_scheduled(self::HOURLY_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', self::HOURLY_HOOK);
        }

        if (!wp_next_scheduled(self::DAILY_HOOK)) {
            wp_schedule_event(time() + DAY_IN_SECONDS, 'daily', self::DAILY_HOOK);
        }

        if (!wp_next_scheduled(self::SIX_HOURLY_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'aisea_six_hours', self::SIX_HOURLY_HOOK);
        }

        if (!wp_next_scheduled(self::WEEKLY_HOOK)) {
            wp_schedule_event(time() + WEEK_IN_SECONDS, 'weekly', self::WEEKLY_HOOK);
        }
    }

    public static function unschedule_events(): void
    {
        foreach ([self::HOURLY_HOOK, self::SIX_HOURLY_HOOK, self::DAILY_HOOK, self::WEEKLY_HOOK, self::ON_DEMAND_HOOK] as $hook) {
            wp_clear_scheduled_hook($hook);
        }
    }

    public function register_weekly_schedule(array $schedules): array
    {
        if (!isset($schedules['aisea_six_hours'])) {
            $schedules['aisea_six_hours'] = [
                'interval' => 6 * HOUR_IN_SECONDS,
                'display' => __('Every six hours', 'addressinestonia-seo-agent'),
            ];
        }

        if (!isset($schedules['weekly'])) {
            $schedules['weekly'] = [
                'interval' => WEEK_IN_SECONDS,
                'display' => __('Once Weekly', 'addressinestonia-seo-agent'),
            ];
        }

        return $schedules;
    }

    public function hourly_health_check(): void
    {
        $refresh = $this->automatic_refresh->run(['woocommerce'], 'hourly');
        $this->logger->log('Hourly read-only data check executed.', [
            'health' => $this->health->status_label(),
            'refresh_status' => (string) ($refresh['status'] ?? 'unknown'),
            'sources' => $this->source_statuses($refresh),
        ]);
    }

    public function six_hour_data_refresh(): void
    {
        $refresh = $this->automatic_refresh->run(['ga4', 'clarity'], 'six-hourly');
        $this->logger->log('Six-hour read-only analytics refresh executed.', [
            'refresh_status' => (string) ($refresh['status'] ?? 'unknown'),
            'sources' => $this->source_statuses($refresh),
        ]);
    }

    public function daily_rollup_check(): void
    {
        $refresh = $this->automatic_refresh->run(['search-console'], 'daily');

        $this->logger->log('Daily rollup check executed.', [
            'state' => $this->health->status_label(),
            'next_task' => 'Phase 1: monitor and review Top 3 growth actions',
            'refresh_status' => (string) ($refresh['status'] ?? 'unknown'),
            'sources' => $this->source_statuses($refresh),
        ]);
    }

    public function weekly_local_report(): void
    {
        $refresh = $this->automatic_refresh->run(['crawl-lite'], 'weekly');
        $report = $this->scheduled_report->build();
        $saved = $this->report_repository->save($report);

        $this->logger->log('Weekly local report generated.', [
            'status' => $saved['status'] ?? '',
            'window' => $saved['window'] ?? '',
            'crawl_status' => (string) ($refresh['sources']['crawl-lite']['status'] ?? 'unknown'),
        ]);
    }

    public function on_demand_refresh(): void
    {
        $refresh = $this->automatic_refresh->run(
            ['woocommerce', 'ga4', 'search-console', 'clarity', 'crawl-lite'],
            'manual'
        );
        $this->logger->log('Owner-requested read-only full refresh executed.', [
            'refresh_status' => (string) ($refresh['status'] ?? 'unknown'),
            'sources' => $this->source_statuses($refresh),
        ]);
    }

    private function source_statuses(array $refresh): array
    {
        $statuses = [];
        foreach ((array) ($refresh['sources'] ?? []) as $source => $result) {
            $statuses[(string) $source] = (string) ($result['status'] ?? 'unknown');
        }

        return $statuses;
    }
}
