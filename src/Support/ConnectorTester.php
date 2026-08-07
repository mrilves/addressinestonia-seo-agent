<?php

namespace AddressInEstoniaSEOAgent\Support;

final class ConnectorTester
{
    private ConnectorSettingsRepository $settings;

    public function __construct(ConnectorSettingsRepository $settings)
    {
        $this->settings = $settings;
    }

    public function test(string $key): array
    {
        $definition = ConnectorManifest::get($key);
        if (!$definition) {
            return $this->result('fail', 'Unknown connector', 'The connector key was not recognized.', []);
        }

        $settings = $this->settings->get($key);
        $enabled = !empty($settings['enabled']);

        if (!$enabled) {
            return $this->result('warn', $definition['label'] . ' is disabled', 'Enable the connector before running a live test.', [
                'bucket' => $definition['bucket'],
                'phase' => $definition['phase'],
            ]);
        }

        switch ($key) {
            case 'woocommerce':
                return $this->test_woocommerce($definition, $settings);
            case 'woocommerce_paypal_payments':
                return $this->test_woocommerce_paypal($definition, $settings);
            case 'makecommerce':
                return $this->test_makecommerce($definition, $settings);
            case 'wpforms':
                return $this->test_plugin_presence($definition, 'WPForms Lite', [
                    'function_exists' => function_exists('wpforms'),
                    'class_exists' => class_exists('WPForms'),
                ]);
            case 'contact-form-7':
                return $this->test_plugin_presence($definition, 'Contact Form 7', [
                    'defined' => defined('WPCF7_VERSION'),
                    'class_exists' => class_exists('WPCF7_ContactForm'),
                ]);
            case 'rank-math-seo':
                return $this->test_plugin_presence($definition, 'Rank Math SEO', [
                    'defined' => defined('RANK_MATH_VERSION'),
                ]);
            case 'wpml':
                return $this->test_plugin_presence($definition, 'WPML', [
                    'defined' => defined('ICL_SITEPRESS_VERSION'),
                ]);
            case 'cookieyes':
                return $this->test_plugin_presence($definition, 'CookieYes', [
                    'defined' => defined('COOKIEYES_VERSION'),
                ]);
            case 'trustindex':
                return $this->test_plugin_presence($definition, 'Trustindex.io', [
                    'defined' => defined('TRUSTINDEX_VERSION'),
                ]);
            case 'wp-mail-smtp':
                return $this->test_plugin_presence($definition, 'WP Mail SMTP Pro', [
                    'defined' => defined('WPMS_PLUGIN_FILE'),
                    'class_exists' => class_exists('WPMailSMTP\WPMS'),
                ]);
            case 'elementor':
                return $this->test_plugin_presence($definition, 'Elementor', [
                    'defined' => defined('ELEMENTOR_VERSION'),
                ]);
            case 'elementskit':
                return $this->test_plugin_presence($definition, 'ElementsKit Lite', [
                    'defined' => defined('ELEMENTSKIT_VERSION'),
                ]);
            case 'chatway':
                return $this->test_plugin_presence($definition, 'Chatway Live Chat', [
                    'defined' => defined('CHATWAY_VERSION'),
                    'class_exists' => class_exists('Chatway'),
                ]);
            case 'speculative-loading':
                return $this->result('info', 'Read-only health check', 'This feature is native or implementation-specific; no external test hook is required.', [
                    'bucket' => $definition['bucket'],
                    'phase' => $definition['phase'],
                ]);
            case 'autoptimize':
                return $this->test_plugin_presence($definition, 'Autoptimize', [
                    'defined' => defined('AUTOPTIMIZE_PLUGIN_DIR'),
                    'class_exists' => class_exists('autoptimizeCache'),
                ]);
            case 'ga4':
                return $this->test_configured_external($definition, $settings, ['property_id', 'measurement_id', 'client_id', 'client_secret', 'refresh_token']);
            case 'search-console':
                return $this->test_configured_external($definition, $settings, ['property_url', 'client_id', 'client_secret', 'refresh_token']);
            case 'dataverse':
                return $this->test_configured_external($definition, $settings, ['environment_url', 'tenant_id', 'client_id', 'client_secret']);
            default:
                return $this->result('info', $definition['label'] . ' registered', 'No custom test logic has been added for this connector yet.', [
                    'bucket' => $definition['bucket'],
                    'phase' => $definition['phase'],
                ]);
        }
    }

    private function test_woocommerce(array $definition, array $settings): array
    {
        if (!class_exists('WooCommerce') && !function_exists('wc_get_orders')) {
            return $this->result('fail', 'WooCommerce not detected', 'WooCommerce classes or helper functions are not available.', [
                'bucket' => $definition['bucket'],
                'phase' => $definition['phase'],
            ]);
        }

        return $this->result('pass', 'WooCommerce detected', 'The plugin can read orders locally through WooCommerce APIs.', [
            'bucket' => $definition['bucket'],
            'phase' => $definition['phase'],
            'include_refunds' => !empty($settings['include_refunds']) ? 'yes' : 'no',
            'include_tax' => !empty($settings['include_tax']) ? 'yes' : 'no',
        ]);
    }

    private function test_woocommerce_paypal(array $definition, array $settings): array
    {
        if (!class_exists('WooCommerce')) {
            return $this->result('fail', 'WooCommerce not detected', 'WooCommerce is required before gateway metadata can be inspected.', [
                'bucket' => $definition['bucket'],
                'phase' => $definition['phase'],
            ]);
        }

        $gateways = function_exists('wc_get_payment_gateways') ? wc_get_payment_gateways() : null;
        $payment_gateways = is_object($gateways) && method_exists($gateways, 'payment_gateways') ? $gateways->payment_gateways() : [];
        $gateway_id = (string) ($settings['gateway_id'] ?? 'woocommerce_paypal_payments');
        $detected = false;
        foreach ($payment_gateways as $gateway) {
            $id = is_object($gateway) && isset($gateway->id) ? (string) $gateway->id : '';
            if ($id === $gateway_id || false !== strpos($id, 'paypal')) {
                $detected = true;
                break;
            }
        }

        if ($detected) {
            return $this->result('pass', 'PayPal gateway detected', 'WooCommerce exposes a PayPal-backed gateway that can be used as a supporting payment signal.', [
                'bucket' => $definition['bucket'],
                'phase' => $definition['phase'],
                'gateway_id' => $gateway_id,
            ]);
        }

        return $this->result('warn', 'PayPal gateway not detected', 'WooCommerce is available, but no PayPal gateway matching the configured ID was found.', [
            'bucket' => $definition['bucket'],
            'phase' => $definition['phase'],
            'gateway_id' => $gateway_id,
        ]);
    }

    private function test_makecommerce(array $definition, array $settings): array
    {
        if (!class_exists('WooCommerce')) {
            return $this->result('fail', 'WooCommerce not detected', 'WooCommerce is required before MakeCommerce metadata can be inspected.', [
                'bucket' => $definition['bucket'],
                'phase' => $definition['phase'],
            ]);
        }

        $gateway_id = (string) ($settings['gateway_id'] ?? 'makecommerce');
        $gateways = function_exists('wc_get_payment_gateways') ? wc_get_payment_gateways() : null;
        $payment_gateways = is_object($gateways) && method_exists($gateways, 'payment_gateways') ? $gateways->payment_gateways() : [];
        $detected = false;
        foreach ($payment_gateways as $gateway) {
            $id = is_object($gateway) && isset($gateway->id) ? (string) $gateway->id : '';
            if ($id === $gateway_id || false !== strpos($id, 'make')) {
                $detected = true;
                break;
            }
        }

        if ($detected) {
            return $this->result('pass', 'MakeCommerce gateway detected', 'WooCommerce exposes a MakeCommerce-backed gateway.', [
                'bucket' => $definition['bucket'],
                'phase' => $definition['phase'],
                'gateway_id' => $gateway_id,
            ]);
        }

        return $this->result('warn', 'MakeCommerce gateway not detected', 'WooCommerce is available, but no gateway matching the configured ID was found.', [
            'bucket' => $definition['bucket'],
            'phase' => $definition['phase'],
            'gateway_id' => $gateway_id,
        ]);
    }

    private function test_plugin_presence(array $definition, string $plugin_label, array $signals): array
    {
        $active = in_array(true, $signals, true);
        if ($active) {
            return $this->result('pass', $plugin_label . ' detected', 'The plugin appears to be available locally.', [
                'bucket' => $definition['bucket'],
                'phase' => $definition['phase'],
                'signals' => $signals,
            ]);
        }

        return $this->result('warn', $plugin_label . ' not fully detected', 'The plugin may be installed, but the local runtime did not expose a stable detection signal.', [
            'bucket' => $definition['bucket'],
            'phase' => $definition['phase'],
            'signals' => $signals,
        ]);
    }

    private function test_configured_external(array $definition, array $settings, array $required_fields): array
    {
        $missing = [];
        foreach ($required_fields as $field) {
            if (empty($settings[$field])) {
                $missing[] = $field;
            }
        }

        if ($missing) {
            return $this->result('fail', $definition['label'] . ' missing configuration', 'Required connection settings are not complete.', [
                'bucket' => $definition['bucket'],
                'phase' => $definition['phase'],
                'missing' => $missing,
            ]);
        }

        return $this->result('warn', $definition['label'] . ' configured locally', 'Connection fields are present, but no external API call was executed in this build.', [
            'bucket' => $definition['bucket'],
            'phase' => $definition['phase'],
            'configured_fields' => $required_fields,
        ]);
    }

    private function result(string $status, string $title, string $message, array $details): array
    {
        return [
            'status' => $status,
            'title' => $title,
            'message' => $message,
            'details' => $details,
            'tested_at' => gmdate('c'),
        ];
    }
}
