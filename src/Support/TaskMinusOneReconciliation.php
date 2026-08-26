<?php

namespace AddressInEstoniaSEOAgent\Support;

final class TaskMinusOneReconciliation
{
    private const PASS_THRESHOLD = 60.0;
    private const WARNING_THRESHOLD = 50.0;

    private ConnectorSnapshotRepository $snapshots;
    private ConnectorSettingsRepository $settings;

    public function __construct(
        ?ConnectorSnapshotRepository $snapshots = null,
        ?ConnectorSettingsRepository $settings = null
    ) {
        $this->snapshots = $snapshots ?: new ConnectorSnapshotRepository();
        $this->settings = $settings ?: new ConnectorSettingsRepository();
    }

    public function build(): array
    {
        $woocommerce = $this->snapshots->latest('woocommerce-orders');
        $ga4 = $this->snapshots->latest('ga4');
        $match = $this->match_metrics($woocommerce, $ga4);
        $currency = $this->currency_check($woocommerce, $ga4);
        $freshness = $this->freshness_check($woocommerce, $ga4);
        $fallback = $this->fallback_metrics($ga4);
        $diagnostics = $this->sanitized_match_diagnostics($woocommerce, $ga4);
        $threshold = $this->threshold_result($match);

        return [
            'title' => 'Task -1 Purchase Reconciliation',
            'status' => $threshold['status'],
            'threshold_result' => $threshold,
            'final_decision' => $this->final_decision($threshold, $currency),
            'window_rule' => ReportingWindow::label(),
            'woocommerce' => [
                'status' => (string) ($woocommerce['status'] ?? 'not-refreshed'),
                'captured_at' => (string) ($woocommerce['captured_at'] ?? ''),
                'paid_order_count' => (int) ($woocommerce['aggregates']['paid_order_count'] ?? 0),
                'revenue_by_currency' => (array) ($woocommerce['aggregates']['revenue_by_currency'] ?? []),
            ],
            'ga4' => [
                'status' => (string) ($ga4['status'] ?? 'not-refreshed'),
                'captured_at' => (string) ($ga4['captured_at'] ?? ''),
                'purchase_event_count' => (int) ($ga4['funnel']['purchase'] ?? 0),
                'purchase_revenue' => (float) ($ga4['revenue']['purchase_revenue'] ?? 0),
                'currency' => (string) ($ga4['revenue']['currency'] ?? 'not-confirmed'),
            ],
            'match' => $match,
            'currency' => $currency,
            'freshness' => $freshness,
            'fallback' => $fallback,
            'diagnostics' => $diagnostics,
            'acceptance_rules' => [
                '60-100% GA4 purchase coverage against WooCommerce paid orders = pass',
                '50-<60% GA4 purchase coverage = acceptable with warning',
                'below 50% GA4 purchase coverage = fail',
                'WooCommerce paid orders and revenue remain the commerce source of truth; GA4 coverage is attribution and funnel evidence.',
                'fallback is allowed only when pricing_page_view, package_select_click, checkout_started, and contact actions are reliable',
            ],
            'known_risks' => [
                'transaction IDs are required for a true order-level match; count-only comparisons are weaker evidence',
                'GA4 property currency must be confirmed before revenue comparison',
                'WooCommerce payment-method metadata is supporting context, not a second commerce source of truth',
                'partial-day or stale snapshots must not be treated as a final decision',
            ],
            'next_step' => $this->next_step($threshold, $currency),
        ];
    }

    private function match_metrics(array $woocommerce, array $ga4): array
    {
        $woo_count = (int) ($woocommerce['aggregates']['paid_order_count'] ?? 0);
        $ga4_count = (int) ($ga4['funnel']['purchase'] ?? 0);
        $woo_identifiers = [];

        foreach ((array) ($woocommerce['orders'] ?? []) as $order) {
            $order_id = trim((string) ($order['order_id'] ?? ''));
            $transaction_id = trim((string) ($order['transaction_id'] ?? ''));
            if ('' !== $order_id) {
                $woo_identifiers[$order_id] = true;
            }
            if ('' !== $transaction_id) {
                $woo_identifiers[$transaction_id] = true;
            }
        }

        $matched_ids = [];
        $identified_events = 0;
        foreach ((array) ($ga4['purchase_transactions'] ?? []) as $purchase) {
            $transaction_id = trim((string) ($purchase['transactionId'] ?? ''));
            $event_count = (int) ($purchase['eventCount'] ?? 0);
            if ('' === $transaction_id) {
                continue;
            }

            $identified_events += $event_count;
            if (isset($woo_identifiers[$transaction_id])) {
                $matched_ids[$transaction_id] = true;
            }
        }

        $comparison_base = max($woo_count, $ga4_count);
        $matched_count = count($matched_ids);
        $percentage = $comparison_base > 0 ? round(($matched_count / $comparison_base) * 100, 2) : null;

        return [
            'woocommerce_paid_orders' => $woo_count,
            'ga4_purchase_events' => $ga4_count,
            'ga4_identified_purchase_events' => $identified_events,
            'matched_transaction_count' => $matched_count,
            'comparison_base' => $comparison_base,
            'purchase_match_percentage' => $percentage,
            'unmatched_woocommerce_orders' => max(0, $woo_count - $matched_count),
            'unmatched_ga4_purchase_events' => max(0, $ga4_count - $matched_count),
            'match_method' => 'GA4 transactionId matched to WooCommerce order_id or transaction_id',
        ];
    }

    private function currency_check(array $woocommerce, array $ga4): array
    {
        $woo_currencies = array_keys((array) ($woocommerce['aggregates']['revenue_by_currency'] ?? []));
        $ga4_currency = (string) ($ga4['revenue']['currency'] ?? 'not-confirmed');
        $confirmed = 'property-currency-not-confirmed' !== $ga4_currency && 'not-confirmed' !== $ga4_currency;
        $aligned = $confirmed && 1 === count($woo_currencies) && strtoupper((string) $woo_currencies[0]) === strtoupper($ga4_currency);

        return [
            'status' => $aligned ? 'aligned' : ($confirmed ? 'mismatch-or-multiple-currencies' : 'not-verified'),
            'woocommerce_currencies' => $woo_currencies,
            'ga4_property_currency' => $ga4_currency,
            'revenue_comparison_allowed' => $aligned,
        ];
    }

    /**
     * Produce aggregate-only diagnostics for unmatched orders.
     *
     * No order IDs, transaction IDs, names, email addresses, or addresses are
     * returned. This is intentionally limited to the dimensions needed to
     * investigate consent, gateway-return, and identifier gaps.
     */
    private function sanitized_match_diagnostics(array $woocommerce, array $ga4): array
    {
        if ('available' !== ($woocommerce['status'] ?? '') || 'available' !== ($ga4['status'] ?? '')) {
            return [
                'status' => 'not-ready',
                'unmatched_paid_orders' => 0,
                'orders_without_transaction_id' => 0,
                'ga4_purchases_without_transaction_id' => 0,
                'groups' => [],
                'privacy_note' => 'Aggregate diagnostics are available only after both read-only snapshots are refreshed.',
            ];
        }

        $ga4_ids = [];
        $ga4_without_id = 0;
        foreach ((array) ($ga4['purchase_transactions'] ?? []) as $purchase) {
            $transaction_id = trim((string) ($purchase['transactionId'] ?? ''));
            if ('' === $transaction_id) {
                $ga4_without_id += (int) ($purchase['eventCount'] ?? 0);
                continue;
            }

            $ga4_ids[$transaction_id] = true;
        }

        $groups = [];
        $unmatched = 0;
        $orders_without_id = 0;
        foreach ((array) ($woocommerce['orders'] ?? []) as $order) {
            $order_id = trim((string) ($order['order_id'] ?? ''));
            $transaction_id = trim((string) ($order['transaction_id'] ?? ''));
            if ('' === $transaction_id) {
                $orders_without_id++;
            }

            $matched = ('' !== $order_id && isset($ga4_ids[$order_id]))
                || ('' !== $transaction_id && isset($ga4_ids[$transaction_id]));
            if ($matched) {
                continue;
            }

            $unmatched++;
            $date = substr((string) ($order['created_at'] ?? ''), 0, 10);
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : 'unknown-date';
            $gateway = strtolower(trim((string) ($order['payment_method'] ?? '')));
            $gateway = '' !== $gateway ? $gateway : 'unknown';
            $currency = strtoupper(trim((string) ($order['currency'] ?? '')));
            $currency = '' !== $currency ? $currency : 'unknown';
            $id_state = '' !== $transaction_id ? 'present' : 'missing';
            $key = implode('|', [$date, $gateway, $currency, $id_state]);

            if (!isset($groups[$key])) {
                $groups[$key] = [
                    'date' => $date,
                    'payment_method' => $gateway,
                    'currency' => $currency,
                    'transaction_id' => $id_state,
                    'unmatched_orders' => 0,
                ];
            }
            $groups[$key]['unmatched_orders']++;
        }

        return [
            'status' => 'available',
            'unmatched_paid_orders' => $unmatched,
            'orders_without_transaction_id' => $orders_without_id,
            'ga4_purchases_without_transaction_id' => $ga4_without_id,
            'groups' => array_values($groups),
            'privacy_note' => 'Only aggregate date, payment method, currency, and identifier-presence fields are shown; raw order and transaction IDs are excluded.',
        ];
    }

    private function freshness_check(array $woocommerce, array $ga4): array
    {
        $woo_time = strtotime((string) ($woocommerce['captured_at'] ?? ''));
        $ga4_time = strtotime((string) ($ga4['captured_at'] ?? ''));
        if (!$woo_time || !$ga4_time) {
            return [
                'status' => 'unknown',
                'difference_minutes' => null,
                'rule' => 'review freshness before final approval',
            ];
        }

        return [
            'status' => abs($woo_time - $ga4_time) <= 86400 ? 'aligned-within-24-hours' : 'stale-or-misaligned',
            'difference_minutes' => (int) round(abs($woo_time - $ga4_time) / 60),
            'rule' => 'avoid partial-day comparisons and stale windows',
        ];
    }

    private function fallback_metrics(array $ga4): array
    {
        $funnel = array_merge(
            (array) ($ga4['funnel'] ?? []),
            (array) ($ga4['realtime_funnel'] ?? [])
        );
        $required = [
            'pricing_page_view',
            'package_select_click',
            'checkout_started',
            'contact_action',
        ];
        $missing = [];
        foreach ($required as $metric) {
            if ('contact_action' === $metric) {
                if ((int) ($funnel['contact_click'] ?? 0) > 0 || (int) ($funnel['contact_form_submit'] ?? 0) > 0) {
                    continue;
                }
            }
            if ((int) ($funnel[$metric] ?? 0) <= 0) {
                $missing[] = $metric;
            }
        }

        return [
            'status' => 'available' === ($ga4['status'] ?? '') && empty($missing) ? 'eligible-for-manual-review' : 'not-eligible',
            'required_metrics' => $required,
            'missing_metrics' => $missing,
            'reliability_note' => 'Presence is not proof of reliability; manual evidence review is still required.',
        ];
    }

    private function threshold_result(array $match): array
    {
        $percentage = $match['purchase_match_percentage'];
        if (null === $percentage || $match['comparison_base'] <= 0) {
            return [
                'status' => 'not-ready',
                'label' => 'NOT READY',
                'percentage' => $percentage,
            ];
        }

        if ($percentage >= self::PASS_THRESHOLD) {
            return [
                'status' => 'pass',
                'label' => 'PASS',
                'percentage' => $percentage,
            ];
        }

        if ($percentage >= self::WARNING_THRESHOLD) {
            return [
                'status' => 'acceptable-with-warning',
                'label' => 'ACCEPTABLE WITH WARNING',
                'percentage' => $percentage,
            ];
        }

        return [
            'status' => 'fail',
            'label' => 'FAIL',
            'percentage' => $percentage,
        ];
    }

    private function final_decision(array $threshold, array $currency): string
    {
        if ('fail' === $threshold['status']) {
            return 'NO-GO';
        }

        if ('not-ready' === $threshold['status']) {
            return 'NOT-READY';
        }

        if ('aligned' !== ($currency['status'] ?? '')) {
            return 'HOLD-PENDING-CURRENCY';
        }

        return 'pass' === $threshold['status'] ? 'GO' : 'ACCEPTABLE-WITH-WARNING';
    }

    private function next_step(array $threshold, array $currency): string
    {
        if ('not-ready' === $threshold['status']) {
            return 'Capture matching WooCommerce and GA4 snapshots before scoring revenue tracking.';
        }

        if ('fail' === $threshold['status']) {
            return 'Improve GA4 purchase coverage above 60%; WooCommerce remains the revenue source of truth.';
        }

        if ('aligned' !== $currency['status']) {
            return 'Confirm GA4 property currency and resolve currency alignment before final approval.';
        }

        return 'Review the WooCommerce and GA4 evidence package and record the final Task -1 decision.';
    }
}
