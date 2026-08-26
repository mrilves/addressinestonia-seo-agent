<?php

namespace AddressInEstoniaSEOAgent\Support;

final class WooCommerceOrderAdapter
{
    private const SNAPSHOT_KEY = 'woocommerce-orders';
    private const DEFAULT_WINDOW_DAYS = 7;
    private const MAX_WINDOW_DAYS = 31;

    private ConnectorSettingsRepository $settings;
    private ConnectorSnapshotRepository $snapshots;

    public function __construct(
        ?ConnectorSettingsRepository $settings = null,
        ?ConnectorSnapshotRepository $snapshots = null
    ) {
        $this->settings = $settings ?: new ConnectorSettingsRepository();
        $this->snapshots = $snapshots ?: new ConnectorSnapshotRepository();
    }

    public function build_snapshot(int $window_days = self::DEFAULT_WINDOW_DAYS): array
    {
        $window_days = max(1, min(self::MAX_WINDOW_DAYS, $window_days));
        $reporting_window = ReportingWindow::current($window_days);
        $settings = $this->settings->get('woocommerce');
        $captured_at = gmdate('c');
        $now = function_exists('current_time') ? (int) current_time('timestamp', true) : time();
        $day_seconds = defined('DAY_IN_SECONDS') ? DAY_IN_SECONDS : 86400;
        $start = $reporting_window['is_fixed']
            ? strtotime($reporting_window['start_date'] . ' 00:00:00 UTC')
            : $now - ($window_days * $day_seconds);
        $start = is_int($start) && $start > 0 ? min($start, $now) : $now - ($window_days * $day_seconds);

        $base = [
            'source' => 'woocommerce-local',
            'connector' => 'woocommerce',
            'mode' => 'read-only-local',
            'captured_at' => $captured_at,
            'window' => [
                'days' => $window_days,
                'start' => gmdate('c', $start),
                'end' => gmdate('c', $now),
                'start_date' => $reporting_window['start_date'],
                'end_date' => gmdate('Y-m-d', $now),
                'rule' => $reporting_window['rule'],
            ],
            'include_refunds' => !empty($settings['include_refunds']),
            'include_tax' => !empty($settings['include_tax']),
            'guardrails' => [
                'no customer names, email addresses, or street addresses collected',
                'no order writes or status changes',
                'no external payment API calls',
            ],
        ];

        if (empty($settings['enabled'])) {
            return array_merge($base, [
                'status' => 'disabled',
                'summary' => 'WooCommerce local order collection is disabled in connector settings.',
                'orders' => [],
                'aggregates' => $this->empty_aggregates(),
            ]);
        }

        if (!function_exists('wc_get_orders')) {
            return array_merge($base, [
                'status' => 'unavailable',
                'summary' => 'WooCommerce order functions are not available in the current WordPress runtime.',
                'orders' => [],
                'aggregates' => $this->empty_aggregates(),
            ]);
        }

        $paid_statuses = function_exists('wc_get_is_paid_statuses')
            ? array_values((array) wc_get_is_paid_statuses())
            : ['processing', 'completed'];

        try {
            $orders = wc_get_orders([
                'limit' => -1,
                'status' => $paid_statuses,
                'date_created' => gmdate('Y-m-d H:i:s', $start) . '...' . gmdate('Y-m-d H:i:s', $now),
                'orderby' => 'date',
                'order' => 'ASC',
                'return' => 'objects',
            ]);
        } catch (\Throwable $exception) {
            return array_merge($base, [
                'status' => 'error',
                'summary' => 'WooCommerce returned an error while reading the local order collection.',
                'error_code' => 'woocommerce_order_query_failed',
                'orders' => [],
                'aggregates' => $this->empty_aggregates(),
            ]);
        }

        $orders = is_array($orders) ? $orders : [];
        $rows = [];
        $aggregates = $this->empty_aggregates();

        foreach ($orders as $order) {
            if (!is_object($order) || !method_exists($order, 'get_id')) {
                continue;
            }

            $row = $this->order_row($order, !empty($settings['include_refunds']), !empty($settings['include_tax']));
            $rows[] = $row;
            $this->add_aggregate($aggregates, $row);
        }

        $aggregates['paid_order_count'] = count($rows);
        $aggregates['paypal_order_count'] = $this->paypal_count($rows);

        return array_merge($base, [
            'status' => 'available',
            'summary' => 'Read-only WooCommerce paid-order snapshot captured from the local WordPress runtime.',
            'paid_statuses' => $paid_statuses,
            'orders' => $rows,
            'aggregates' => $aggregates,
            'limitations' => [
                'GA4 purchase events are not included in this local snapshot.',
                'source/medium, landing page, country-by-device, and checkout events require analytics evidence.',
                'Payment gateways, including PayPal when present, are represented only through WooCommerce order metadata.',
            ],
        ]);
    }

    public function refresh_snapshot(int $window_days = self::DEFAULT_WINDOW_DAYS): array
    {
        $snapshot = $this->build_snapshot($window_days);

        if (in_array($snapshot['status'] ?? '', ['available', 'disabled'], true)) {
            return $this->snapshots->save(self::SNAPSHOT_KEY, $snapshot);
        }

        return $snapshot;
    }

    public function latest_snapshot(): array
    {
        return $this->snapshots->latest(self::SNAPSHOT_KEY);
    }

    public function summary(): array
    {
        $latest = $this->latest_snapshot();
        $settings = $this->settings->get('woocommerce');

        return [
            'key' => self::SNAPSHOT_KEY,
            'label' => 'WooCommerce paid orders',
            'enabled' => !empty($settings['enabled']),
            'status' => $latest['status'] ?? (!empty($settings['enabled']) ? 'not-refreshed' : 'disabled'),
            'mode' => 'read-only-local',
            'snapshot_count' => count($this->snapshots->get(self::SNAPSHOT_KEY)),
            'latest' => $latest,
            'next_step' => 'Refresh the local snapshot after confirming the rolling 7-day window and connector settings.',
        ];
    }

    private function order_row(object $order, bool $include_refunds, bool $include_tax): array
    {
        $currency = method_exists($order, 'get_currency') ? strtoupper((string) $order->get_currency()) : 'UNKNOWN';
        $gross_total = method_exists($order, 'get_total') ? (float) $order->get_total() : 0.0;
        $tax_total = method_exists($order, 'get_total_tax') ? (float) $order->get_total_tax() : 0.0;
        $refund_total = method_exists($order, 'get_total_refunded') ? (float) $order->get_total_refunded() : 0.0;
        $revenue_total = $gross_total;

        if (!$include_tax) {
            $revenue_total -= $tax_total;
        }

        if ($include_refunds) {
            $revenue_total -= $refund_total;
        }

        $created = method_exists($order, 'get_date_created') ? $order->get_date_created() : null;
        $created_at = is_object($created) && method_exists($created, 'date') ? $created->date('c') : '';
        $payment_method = method_exists($order, 'get_payment_method') ? (string) $order->get_payment_method() : '';
        $payment_title = method_exists($order, 'get_payment_method_title') ? (string) $order->get_payment_method_title() : '';

        return [
            'order_id' => (int) $order->get_id(),
            'status' => method_exists($order, 'get_status') ? (string) $order->get_status() : '',
            'created_at' => $created_at,
            'currency' => $currency,
            'gross_total' => round($gross_total, 2),
            'tax_total' => round($tax_total, 2),
            'refund_total' => round($refund_total, 2),
            'revenue_total' => round($revenue_total, 2),
            'payment_method' => $payment_method,
            'payment_method_title' => $payment_title,
            'transaction_id' => method_exists($order, 'get_transaction_id') ? (string) $order->get_transaction_id() : '',
            'country' => method_exists($order, 'get_billing_country') ? strtoupper((string) $order->get_billing_country()) : '',
        ];
    }

    private function add_aggregate(array &$aggregates, array $row): void
    {
        $currency = (string) ($row['currency'] ?? 'UNKNOWN');
        $payment_method = (string) ($row['payment_method'] ?? 'unknown');
        $country = (string) ($row['country'] ?? '');

        $aggregates['gross_revenue_by_currency'][$currency] = ($aggregates['gross_revenue_by_currency'][$currency] ?? 0) + (float) ($row['gross_total'] ?? 0);
        $aggregates['refunds_by_currency'][$currency] = ($aggregates['refunds_by_currency'][$currency] ?? 0) + (float) ($row['refund_total'] ?? 0);
        $aggregates['revenue_by_currency'][$currency] = ($aggregates['revenue_by_currency'][$currency] ?? 0) + (float) ($row['revenue_total'] ?? 0);
        $aggregates['payment_methods'][$payment_method] = ($aggregates['payment_methods'][$payment_method] ?? 0) + 1;

        if ('' !== $country) {
            $aggregates['countries'][$country] = ($aggregates['countries'][$country] ?? 0) + 1;
        }

        $status = (string) ($row['status'] ?? 'unknown');
        $aggregates['statuses'][$status] = ($aggregates['statuses'][$status] ?? 0) + 1;
    }

    private function paypal_count(array $rows): int
    {
        $count = 0;

        foreach ($rows as $row) {
            $method = strtolower((string) ($row['payment_method'] ?? ''));
            $title = strtolower((string) ($row['payment_method_title'] ?? ''));
            if (false !== strpos($method, 'paypal') || false !== strpos($title, 'paypal')) {
                $count++;
            }
        }

        return $count;
    }

    private function empty_aggregates(): array
    {
        return [
            'paid_order_count' => 0,
            'paypal_order_count' => 0,
            'gross_revenue_by_currency' => [],
            'refunds_by_currency' => [],
            'revenue_by_currency' => [],
            'payment_methods' => [],
            'countries' => [],
            'statuses' => [],
        ];
    }
}
