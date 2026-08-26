<?php

namespace AddressInEstoniaSEOAgent\Support;

/**
 * Validates the shape and observed coverage of the latest GA4 snapshot.
 * This is local inspection only; it never refreshes the connector.
 */
final class Ga4EvidenceQuality
{
    private ConnectorSnapshotRepository $snapshots;

    public function __construct(?ConnectorSnapshotRepository $snapshots = null)
    {
        $this->snapshots = $snapshots ?: new ConnectorSnapshotRepository();
    }

    public function build(): array
    {
        $snapshot = $this->snapshots->latest('ga4');
        $reports = (array) ($snapshot['reports'] ?? []);
        $checks = [];

        $checks[] = $this->check(
            'snapshot_available',
            'GA4 snapshot available',
            'available' === ($snapshot['status'] ?? ''),
            (string) ($snapshot['status'] ?? 'not-refreshed')
        );

        foreach (['event_funnel', 'source_medium', 'landing_pages', 'purchase_transactions'] as $report_key) {
            $checks[] = $this->check(
                $report_key . '_available',
                $report_key . ' report available',
                'available' === ($reports[$report_key]['status'] ?? ''),
                (string) ($reports[$report_key]['status'] ?? 'missing')
            );
        }

        // Standard reports may lag a fresh canary. Realtime rows are separate
        // evidence and are never used for purchase/revenue reconciliation.
        $event_rows = array_merge(
            (array) ($reports['event_funnel']['rows'] ?? []),
            (array) ($reports['realtime_event_funnel']['rows'] ?? [])
        );
        $observed_events = [];
        foreach ($event_rows as $row) {
            $event_name = trim((string) ($row['eventName'] ?? ''));
            if ('' !== $event_name) {
                $observed_events[$event_name] = true;
            }
        }

        foreach ([
            'page_view',
            'pricing_page_view',
            'package_select_click',
            'checkout_started',
            'purchase',
        ] as $event_name) {
            $checks[] = [
                'key' => 'event_' . $event_name,
                'label' => $event_name . ' observed',
                'status' => isset($observed_events[$event_name]) ? 'pass' : 'warning',
                'evidence' => isset($observed_events[$event_name]) ? 'event present in the selected window' : 'event not observed in the selected window',
            ];
        }

        $contact_click_seen = isset($observed_events['contact_click']);
        $contact_form_seen = isset($observed_events['contact_form_submit']);
        $checks[] = [
            'key' => 'event_contact_action',
            'label' => 'contact action observed',
            'status' => ($contact_click_seen || $contact_form_seen) ? 'pass' : 'warning',
            'evidence' => $contact_click_seen
                ? 'contact_click present in the selected window'
                : ($contact_form_seen
                    ? 'contact_form_submit present in the selected window'
                    : 'neither contact_click nor contact_form_submit observed in the selected window'),
        ];

        $checks[] = $this->dimensions_check(
            'source_medium_dimensions',
            'Source/medium dimensions',
            (array) ($reports['source_medium']['dimension_headers'] ?? []),
            ['sessionSourceMedium']
        );
        $checks[] = $this->dimensions_check(
            'landing_page_dimensions',
            'Landing page, country, and device dimensions',
            (array) ($reports['landing_pages']['dimension_headers'] ?? []),
            ['landingPagePlusQueryString', 'country', 'deviceCategory']
        );
        $checks[] = $this->dimensions_check(
            'purchase_transaction_dimension',
            'Purchase transaction ID dimension',
            (array) ($reports['purchase_transactions']['dimension_headers'] ?? []),
            ['transactionId']
        );

        $currency = strtoupper(trim((string) ($snapshot['revenue']['currency'] ?? '')));
        $checks[] = $this->check(
            'currency_confirmed',
            'GA4 property currency confirmed',
            '' !== $currency && 'PROPERTY-CURRENCY-NOT-CONFIRMED' !== $currency && 'NOT-CONFIRMED' !== $currency,
            '' !== $currency ? $currency : 'not-confirmed'
        );

        $blocked = 0;
        $warnings = 0;
        foreach ($checks as $check) {
            if ('blocked' === ($check['status'] ?? '')) {
                $blocked++;
            } elseif ('warning' === ($check['status'] ?? '')) {
                $warnings++;
            }
        }

        return [
            'title' => 'GA4 Evidence Quality',
            'status' => $blocked > 0 ? 'BLOCKED' : ($warnings > 0 ? 'WARNING' : 'PASS'),
            'ready_for_phase_0' => 0 === $blocked && 0 === $warnings,
            'captured_at' => (string) ($snapshot['captured_at'] ?? ''),
            'window' => (array) ($snapshot['window'] ?? []),
            'checks' => $checks,
            'blocked_count' => $blocked,
            'warning_count' => $warnings,
            'next_step' => $blocked > 0
                ? 'Refresh a successful GA4 snapshot before using attribution or funnel evidence.'
                : ($warnings > 0
                    ? 'Confirm the missing event instrumentation in the selected window before Phase 0.'
                    : 'GA4 evidence shape and observed event coverage are ready for manual Phase 0 review.'),
            'guardrails' => [
                'local snapshot inspection only',
                'no GA4 refresh or external API call is performed',
                'no user-level data is returned',
            ],
        ];
    }

    private function check(string $key, string $label, bool $passed, string $evidence): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'status' => $passed ? 'pass' : 'blocked',
            'evidence' => $evidence,
        ];
    }

    private function dimensions_check(string $key, string $label, array $headers, array $required): array
    {
        $missing = array_values(array_diff($required, $headers));

        return [
            'key' => $key,
            'label' => $label,
            'status' => empty($missing) ? 'pass' : 'blocked',
            'evidence' => empty($missing) ? 'required dimensions present' : 'missing: ' . implode(', ', $missing),
        ];
    }
}
