<?php

namespace AddressInEstoniaSEOAgent\Support;

final class ConnectorSettingsRepository
{
    private const OPTION_KEY = 'aisea_connector_settings';

    public function all(): array
    {
        $saved = Options::get_option(self::OPTION_KEY, []);
        $saved = is_array($saved) ? $saved : [];
        $output = [];

        foreach (ConnectorManifest::definitions() as $key => $definition) {
            $output[$key] = $this->merge_defaults($key, $definition, $saved[$key] ?? []);
        }

        return $output;
    }

    public function public_summary(): array
    {
        $all = $this->all();
        $summary = [];

        foreach ($all as $key => $connector) {
            $definition = ConnectorManifest::get($key);
            if (!$definition) {
                continue;
            }

            $item = [
                'key' => $key,
                'label' => $connector['label'],
                'bucket' => $connector['bucket'],
                'phase' => $connector['phase'],
                'mode' => $connector['mode'],
                'enabled' => !empty($connector['enabled']),
                'last_test' => $connector['last_test'] ?? null,
            ];

            foreach ($definition['fields'] as $field) {
                if (!empty($field['sensitive'])) {
                    continue;
                }

                $field_key = $field['key'];
                if (isset($connector[$field_key])) {
                    $item['fields'][$field_key] = $connector[$field_key];
                }
            }

            $summary[] = $item;
        }

        return $summary;
    }

    public function get(string $key): array
    {
        $all = $this->all();

        return $all[$key] ?? [];
    }

    public function save(string $key, array $values): array
    {
        $saved = Options::get_option(self::OPTION_KEY, []);
        $saved = is_array($saved) ? $saved : [];
        $definition = ConnectorManifest::get($key);
        if (!$definition) {
            return [];
        }

        $existing = $saved[$key] ?? [];
        $saved[$key] = $this->sanitize($definition, $values, $existing);
        Options::update_option(self::OPTION_KEY, $saved, false);

        return $saved[$key];
    }

    public function update_test_result(string $key, array $result): void
    {
        $saved = Options::get_option(self::OPTION_KEY, []);
        $saved = is_array($saved) ? $saved : [];

        if (!isset($saved[$key]) || !is_array($saved[$key])) {
            $saved[$key] = [];
        }

        $saved[$key]['last_test'] = $result;
        Options::update_option(self::OPTION_KEY, $saved, false);
    }

    public function clear_sensitive_values(string $key): array
    {
        $current = $this->get($key);
        $definition = ConnectorManifest::get($key);
        if (!$definition) {
            return [];
        }

        foreach ($definition['fields'] as $field) {
            if (!empty($field['sensitive'])) {
                $current[$field['key']] = '';
            }
        }

        return $current;
    }

    /**
     * Remove the retired standalone PayPal connection and its stored values.
     * WooCommerce order metadata remains the payment evidence source.
     */
    public function remove_legacy_paypal_connection(): void
    {
        $saved = Options::get_option('aisea_connector_settings', []);
        if (is_array($saved) && array_key_exists('woocommerce_paypal_payments', $saved)) {
            unset($saved['woocommerce_paypal_payments']);
            Options::update_option('aisea_connector_settings', $saved, false);
        }

        $snapshots = Options::get_option('aisea_connector_snapshots', []);
        if (is_array($snapshots) && array_key_exists('paypal', $snapshots)) {
            unset($snapshots['paypal']);
            Options::update_option('aisea_connector_snapshots', $snapshots, false);
        }
    }

    private function merge_defaults(string $key, array $definition, array $saved): array
    {
        $defaults = [];
        foreach ($definition['fields'] as $field) {
            $defaults[$field['key']] = $field['default'] ?? '';
        }

        $merged = array_merge($defaults, $saved);
        $merged['key'] = $key;
        $merged['label'] = $definition['label'];
        $merged['bucket'] = $definition['bucket'];
        $merged['phase'] = $definition['phase'];
        $merged['mode'] = $definition['mode'];

        // Older versions could retain WordPress-escaped CSS selectors in the
        // GA4 settings. Normalize them at read time so the front-end tracker
        // receives valid selectors immediately, without exposing or rewriting
        // any sensitive connector values.
        if ('ga4' === $key) {
            foreach (['package_selector', 'contact_selector', 'contact_form_selector'] as $selector_key) {
                if (isset($merged[$selector_key])) {
                    $selector = stripslashes((string) $merged[$selector_key]);
                    $selector = preg_replace('/\\\\+(?=["\'])/', '', $selector);
                    $merged[$selector_key] = is_string($selector) ? trim($selector) : '';
                }
            }
        }

        return $merged;
    }

    private function sanitize(array $definition, array $values, array $existing): array
    {
        $sanitized = [];

        foreach ($definition['fields'] as $field) {
            $field_key = $field['key'];
            $type = $field['type'] ?? 'text';
            $sensitive = !empty($field['sensitive']);
            $raw = $values[$field_key] ?? null;

            if ($sensitive && ($raw === null || $raw === '')) {
                $sanitized[$field_key] = $existing[$field_key] ?? '';
                continue;
            }

            switch ($type) {
                case 'checkbox':
                    $sanitized[$field_key] = !empty($raw) ? 1 : 0;
                    break;
                case 'password':
                    $sanitized[$field_key] = sanitize_text_field((string) $raw);
                    break;
                case 'url':
                    $sanitized[$field_key] = esc_url_raw((string) $raw);
                    break;
                case 'int':
                    $minimum = isset($field['min']) ? (int) $field['min'] : 0;
                    $maximum = isset($field['max']) ? (int) $field['max'] : PHP_INT_MAX;
                    $sanitized[$field_key] = max($minimum, min($maximum, absint($raw)));
                    break;
                default:
                    $sanitized[$field_key] = sanitize_text_field((string) $raw);
                    break;
            }
        }

        return $sanitized;
    }
}
