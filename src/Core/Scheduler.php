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

final class Scheduler
{
    public const HOURLY_HOOK = 'aisea_hourly_health_check';
    public const DAILY_HOOK = 'aisea_daily_rollup_check';
    public const WEEKLY_HOOK = 'aisea_weekly_local_report';

    private Logger $logger;
    private Health $health;
    private ScheduledReportRepository $report_repository;
    private ScheduledLocalReport $scheduled_report;

    public function __construct(Logger $logger, Health $health)
    {
        $this->logger = $logger;
        $this->health = $health;
        $inventory = new ContentInventory();
        $crawl = new CrawlAudit($inventory);
        $tracking = new TrackingHealthReport($logger, $health, new TaskMinusOneChecklist(), new ConnectorRegistry());
        $reconciliation = new ReconciliationSummary(
            new ConnectorSettingsRepository(),
            new ConnectorSnapshotRepository(),
            $inventory,
            $crawl
        );
        $this->report_repository = new ScheduledReportRepository();
        $this->scheduled_report = new ScheduledLocalReport($tracking, $reconciliation);
    }

    public function register_hooks(): void
    {
        add_filter('cron_schedules', [$this, 'register_weekly_schedule']);
        add_action(self::HOURLY_HOOK, [$this, 'hourly_health_check']);
        add_action(self::DAILY_HOOK, [$this, 'daily_rollup_check']);
        add_action(self::WEEKLY_HOOK, [$this, 'weekly_local_report']);
    }

    public static function schedule_events(): void
    {
        if (!wp_next_scheduled(self::HOURLY_HOOK)) {
            wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', self::HOURLY_HOOK);
        }

        if (!wp_next_scheduled(self::DAILY_HOOK)) {
            wp_schedule_event(time() + DAY_IN_SECONDS, 'daily', self::DAILY_HOOK);
        }

        if (!wp_next_scheduled(self::WEEKLY_HOOK)) {
            wp_schedule_event(time() + WEEK_IN_SECONDS, 'weekly', self::WEEKLY_HOOK);
        }
    }

    public static function unschedule_events(): void
    {
        $timestamp = wp_next_scheduled(self::HOURLY_HOOK);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::HOURLY_HOOK);
        }

        $timestamp = wp_next_scheduled(self::DAILY_HOOK);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::DAILY_HOOK);
        }

        $timestamp = wp_next_scheduled(self::WEEKLY_HOOK);
        if ($timestamp) {
            wp_unschedule_event($timestamp, self::WEEKLY_HOOK);
        }
    }

    public function register_weekly_schedule(array $schedules): array
    {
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
        $this->logger->log('Hourly health check executed.', $this->health->snapshot());
    }

    public function daily_rollup_check(): void
    {
        $this->logger->log('Daily rollup check executed.', [
            'state' => $this->health->status_label(),
            'next_task' => 'Task -1: Tracking Proof',
        ]);
    }

    public function weekly_local_report(): void
    {
        $report = $this->scheduled_report->build();
        $saved = $this->report_repository->save($report);

        $this->logger->log('Weekly local report generated.', [
            'status' => $saved['status'] ?? '',
            'window' => $saved['window'] ?? '',
        ]);
    }
}
