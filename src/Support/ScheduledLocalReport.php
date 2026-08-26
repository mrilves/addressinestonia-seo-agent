<?php

namespace AddressInEstoniaSEOAgent\Support;

final class ScheduledLocalReport
{
    private TrackingHealthReport $tracking_health;
    private ReconciliationSummary $reconciliation;

    public function __construct(TrackingHealthReport $tracking_health, ReconciliationSummary $reconciliation)
    {
        $this->tracking_health = $tracking_health;
        $this->reconciliation = $reconciliation;
    }

    public function build(): array
    {
        $tracking = $this->tracking_health->build();
        $reconciliation = $this->reconciliation->build();

        return [
            'title' => 'Scheduled Local Growth Report',
            'status' => $this->status($tracking, $reconciliation),
            'window' => 'rolling 7-day report window',
            'summary' => 'This report is generated locally on schedule from tracking-health and reconciliation rule sets. It does not connect to live services.',
            'gate' => 'The report is informational only until tracking proof is approved and live validation is explicitly allowed.',
            'tracking_health' => $tracking,
            'reconciliation' => $reconciliation,
            'priority_focus' => [
                'tracking proof readiness',
                'GA4 purchase coverage quality',
                'checkout movement',
                'buyer-intent landing pages',
            ],
            'reporting_rules' => [
                'keep partial-day windows labeled',
                'prefer WooCommerce paid orders as commerce truth',
                'treat payment-method metadata as WooCommerce supporting context',
                'treat Search Console as discovery context, not conversion truth',
            ],
            'next_step' => 'Review this scheduled report as the default weekly local summary before any Phase 0 work is approved.',
        ];
    }

    private function status(array $tracking, array $reconciliation): string
    {
        $recon_status = (string) ($reconciliation['status'] ?? '');

        if ('ready-for-live-validation' === $recon_status) {
            return 'ready-to-review';
        }

        if ('partially-ready' === $recon_status) {
            return 'partially-ready';
        }

        return 'planning-only';
    }
}
