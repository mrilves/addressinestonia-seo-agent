<?php

namespace AddressInEstoniaSEOAgent\Support;

/**
 * Opt-in, consent-aware event instrumentation for the revenue funnel.
 *
 * The tracker delegates measurement to an existing gtag implementation. It
 * never loads Google scripts, sends identifiers, or captures form values.
 */
final class FrontendEventTracker
{
    private ConnectorSettingsRepository $settings;

    public function __construct(?ConnectorSettingsRepository $settings = null)
    {
        $this->settings = $settings ?: new ConnectorSettingsRepository();
    }

    public function register(): void
    {
        add_action('wp_enqueue_scripts', [$this, 'enqueue']);
        add_action('woocommerce_thankyou', [$this, 'append_thankyou_purchase'], 10, 1);
    }

    public function enqueue(): void
    {
        if (is_admin()) {
            return;
        }

        $settings = $this->settings->get('ga4');
        if (empty($settings['enabled']) || empty($settings['tracking_events_enabled'])) {
            return;
        }

        $asset_version = AISEA_VERSION;
        $asset_path = AISEA_PATH . 'assets/js/frontend-events.js';
        if (file_exists($asset_path)) {
            $asset_version .= '.' . (string) filemtime($asset_path);
        }

        wp_enqueue_script(
            'aisea-frontend-events',
            AISEA_URL . 'assets/js/frontend-events.js',
            [],
            $asset_version,
            true
        );

        wp_localize_script('aisea-frontend-events', 'AISEAEventConfig', [
            'pricingPath' => (string) ($settings['pricing_path'] ?? '/pricing/'),
            'checkoutPath' => (string) ($settings['checkout_path'] ?? '/checkout/'),
            'packageSelector' => (string) ($settings['package_selector'] ?? '.add_to_cart_button, .single_add_to_cart_button'),
            'contactSelector' => (string) ($settings['contact_selector'] ?? 'a[href^="mailto:"], a[href^="tel:"]'),
            'contactFormSelector' => (string) ($settings['contact_form_selector'] ?? 'form.wpcf7-form, form.wpforms-form'),
            'purchase' => $this->purchase_config(),
        ]);
    }

    /**
     * Add the verified order payload at the WooCommerce thank-you hook as a
     * fallback for gateways that render a custom order-received return path.
     */
    public function append_thankyou_purchase($order_id): void
    {
        if (is_admin() || !wp_script_is('aisea-frontend-events', 'enqueued')) {
            return;
        }

        $purchase = $this->purchase_config(absint($order_id), true);
        if (empty($purchase['transaction_id']) || !function_exists('wp_add_inline_script')) {
            return;
        }

        $script = 'window.AISEAEventConfig=window.AISEAEventConfig||{};window.AISEAEventConfig.purchase=' . wp_json_encode($purchase) . ';';
        wp_add_inline_script('aisea-frontend-events', $script, 'before');
    }

    /**
     * Build a consent-aware purchase payload from the WooCommerce thank-you
     * page. The WooCommerce order ID is the canonical GA4 transaction_id;
     * no customer or payment credentials are included.
     */
    private function purchase_config(?int $forced_order_id = null, bool $from_thankyou_hook = false): array
    {
        if (!function_exists('wc_get_order')) {
            return [];
        }

        $provided_key = isset($_GET['key']) ? sanitize_text_field(wp_unslash($_GET['key'])) : '';
        $order_id = $forced_order_id ?: (function_exists('get_query_var') ? absint(get_query_var('order-received')) : 0);
        if (!$order_id && isset($_GET['order-received'])) {
            $order_id = absint(wp_unslash($_GET['order-received']));
        }

        // Some payment gateways return to WooCommerce's order-pay endpoint
        // after payment instead of the canonical order-received endpoint.
        // Accept that route only when the normal WooCommerce order key check
        // below succeeds; never infer an order from an unverified URL alone.
        if (!$order_id && function_exists('get_query_var')) {
            $order_id = absint(get_query_var('order-pay'));
        }
        if (!$order_id && isset($_GET['order-pay'])) {
            $order_id = absint(wp_unslash($_GET['order-pay']));
        }

        if (!$order_id && '' !== $provided_key && function_exists('wc_get_order_id_by_order_key')) {
            $order_id = absint(wc_get_order_id_by_order_key($provided_key));
        }

        if (!$forced_order_id && !$from_thankyou_hook) {
            $is_order_received = function_exists('is_order_received_page') && is_order_received_page();
            if (!$is_order_received && !$order_id) {
                return [];
            }
        }

        if (!$order_id) {
            return [];
        }

        $order = wc_get_order($order_id);
        if (!is_object($order) || !method_exists($order, 'get_order_key')) {
            return [];
        }

        $order_key = (string) $order->get_order_key();
        if ('' !== $provided_key && !hash_equals($order_key, $provided_key)) {
            return [];
        }

        if ('' === $provided_key && !$from_thankyou_hook && '' !== $order_key) {
            return [];
        }

        $paid = method_exists($order, 'is_paid') && $order->is_paid();
        if (!$paid && method_exists($order, 'get_status')) {
            $paid_statuses = function_exists('wc_get_is_paid_statuses')
                ? array_map('strval', (array) wc_get_is_paid_statuses())
                : ['processing', 'completed'];
            $paid = in_array((string) $order->get_status(), $paid_statuses, true);
        }

        if (!$paid) {
            return [];
        }

        $payload = [
            'transaction_id' => (string) $order_id,
            'value' => method_exists($order, 'get_total') ? round((float) $order->get_total(), 2) : 0,
            'currency' => method_exists($order, 'get_currency') ? strtoupper((string) $order->get_currency()) : '',
            'source' => 'woocommerce_order_received',
        ];

        $items = [];
        if (method_exists($order, 'get_items')) {
            foreach ((array) $order->get_items() as $item) {
                if (!is_object($item) || !method_exists($item, 'get_product_id')) {
                    continue;
                }

                $product_id = absint($item->get_product_id());
                $quantity = method_exists($item, 'get_quantity') ? max(1, (int) $item->get_quantity()) : 1;
                if ($product_id > 0) {
                    $items[] = [
                        'item_id' => (string) $product_id,
                        'quantity' => $quantity,
                    ];
                }
            }
        }

        if (!empty($items)) {
            $payload['items'] = $items;
        }

        return $payload;
    }
}
