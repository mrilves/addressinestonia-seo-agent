<?php

namespace AddressInEstoniaSEOAgent\Support;

final class ConnectorManifest
{
    public static function definitions(): array
    {
        return [
            'woocommerce' => [
                'label' => 'WooCommerce',
                'bucket' => 'direct internal adapter',
                'phase' => 'Task -1 / Phase 0',
                'mode' => 'local',
                'fields' => [
                    ['key' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox', 'default' => true],
                    ['key' => 'include_refunds', 'label' => 'Include refunds in reconciliation', 'type' => 'checkbox', 'default' => true],
                    ['key' => 'include_tax', 'label' => 'Include tax in revenue checks', 'type' => 'checkbox', 'default' => true],
                ],
            ],
            'makecommerce' => [
                'label' => 'MakeCommerce',
                'bucket' => 'direct internal adapter',
                'phase' => 'Task -1 / Phase 0',
                'mode' => 'local',
                'fields' => [
                    ['key' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox', 'default' => true],
                    ['key' => 'gateway_id', 'label' => 'Gateway ID', 'type' => 'text', 'default' => 'makecommerce'],
                ],
            ],
            'wpforms' => [
                'label' => 'WPForms Lite',
                'bucket' => 'direct internal adapter',
                'phase' => 'Phase 0',
                'mode' => 'local',
                'fields' => [
                    ['key' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox', 'default' => true],
                    ['key' => 'capture_submissions', 'label' => 'Capture form submissions', 'type' => 'checkbox', 'default' => true],
                ],
            ],
            'contact-form-7' => [
                'label' => 'Contact Form 7',
                'bucket' => 'direct internal adapter',
                'phase' => 'Phase 0',
                'mode' => 'local',
                'fields' => [
                    ['key' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox', 'default' => true],
                    ['key' => 'capture_submissions', 'label' => 'Capture form submissions', 'type' => 'checkbox', 'default' => true],
                ],
            ],
            'rank-math-seo' => [
                'label' => 'Rank Math SEO',
                'bucket' => 'direct internal adapter',
                'phase' => 'Phase 1+',
                'mode' => 'local',
                'fields' => [
                    ['key' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox', 'default' => true],
                    ['key' => 'include_schema', 'label' => 'Include schema metadata', 'type' => 'checkbox', 'default' => true],
                    ['key' => 'include_canonical', 'label' => 'Include canonical metadata', 'type' => 'checkbox', 'default' => true],
                ],
            ],
            'wpml' => [
                'label' => 'WPML / WPML String Translation',
                'bucket' => 'direct internal adapter',
                'phase' => 'Phase 1+',
                'mode' => 'local',
                'fields' => [
                    ['key' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox', 'default' => true],
                    ['key' => 'include_translations', 'label' => 'Include translation mapping', 'type' => 'checkbox', 'default' => true],
                ],
            ],
            'cookieyes' => [
                'label' => 'CookieYes',
                'bucket' => 'direct internal adapter',
                'phase' => 'Task -1 / Phase 0',
                'mode' => 'local',
                'fields' => [
                    ['key' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox', 'default' => true],
                    ['key' => 'require_consent_for_tracking', 'label' => 'Require consent for tracking', 'type' => 'checkbox', 'default' => true],
                ],
            ],
            'trustindex' => [
                'label' => 'Trustindex.io',
                'bucket' => 'direct internal adapter',
                'phase' => 'Phase 1+',
                'mode' => 'local',
                'fields' => [
                    ['key' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox', 'default' => true],
                    ['key' => 'include_widget_state', 'label' => 'Include widget state', 'type' => 'checkbox', 'default' => true],
                ],
            ],
            'wp-mail-smtp' => [
                'label' => 'WP Mail SMTP Pro',
                'bucket' => 'direct internal adapter',
                'phase' => 'Phase 1+',
                'mode' => 'local',
                'fields' => [
                    ['key' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox', 'default' => true],
                    ['key' => 'report_delivery_status', 'label' => 'Report delivery status', 'type' => 'checkbox', 'default' => true],
                ],
            ],
            'elementor' => [
                'label' => 'Elementor',
                'bucket' => 'direct internal adapter',
                'phase' => 'Phase 1+',
                'mode' => 'local',
                'fields' => [
                    ['key' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox', 'default' => true],
                    ['key' => 'include_template_usage', 'label' => 'Include template usage', 'type' => 'checkbox', 'default' => true],
                ],
            ],
            'elementskit' => [
                'label' => 'ElementsKit Lite',
                'bucket' => 'direct internal adapter',
                'phase' => 'Phase 1+',
                'mode' => 'local',
                'fields' => [
                    ['key' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox', 'default' => true],
                    ['key' => 'include_widget_usage', 'label' => 'Include widget usage', 'type' => 'checkbox', 'default' => true],
                ],
            ],
            'chatway' => [
                'label' => 'Chatway Live Chat',
                'bucket' => 'read-only health check',
                'phase' => 'Phase 1+',
                'mode' => 'local',
                'fields' => [
                    ['key' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox', 'default' => true],
                    ['key' => 'read_only_status', 'label' => 'Read only status', 'type' => 'checkbox', 'default' => true],
                ],
            ],
            'speculative-loading' => [
                'label' => 'Speculative Loading',
                'bucket' => 'read-only health check',
                'phase' => 'Phase 0',
                'mode' => 'local',
                'fields' => [
                    ['key' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox', 'default' => true],
                    ['key' => 'read_only_status', 'label' => 'Read only status', 'type' => 'checkbox', 'default' => true],
                ],
            ],
            'autoptimize' => [
                'label' => 'Autoptimize',
                'bucket' => 'read-only health check',
                'phase' => 'Phase 0',
                'mode' => 'local',
                'fields' => [
                    ['key' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox', 'default' => true],
                    ['key' => 'read_only_status', 'label' => 'Read only status', 'type' => 'checkbox', 'default' => true],
                ],
            ],
            'ga4' => [
                'label' => 'Google Analytics 4',
                'bucket' => 'external connector',
                'phase' => 'Task -1 / Phase 0',
                'mode' => 'oauth',
                'fields' => [
                    ['key' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox', 'default' => false],
                    ['key' => 'property_id', 'label' => 'Property ID', 'type' => 'text', 'default' => ''],
                    ['key' => 'measurement_id', 'label' => 'Measurement ID', 'type' => 'text', 'default' => ''],
                    ['key' => 'property_currency', 'label' => 'Property currency (for example EUR)', 'type' => 'text', 'default' => ''],
                    ['key' => 'tracking_events_enabled', 'label' => 'Enable opt-in funnel event tracking', 'type' => 'checkbox', 'default' => false],
                    ['key' => 'pricing_path', 'label' => 'Pricing path', 'type' => 'text', 'default' => '/pricing/'],
                    ['key' => 'checkout_path', 'label' => 'Checkout path', 'type' => 'text', 'default' => '/checkout/'],
                    ['key' => 'package_selector', 'label' => 'Package button selector', 'type' => 'text', 'default' => '.add_to_cart_button, .single_add_to_cart_button'],
                    ['key' => 'contact_selector', 'label' => 'Contact link selector', 'type' => 'text', 'default' => 'a[href^="mailto:"], a[href^="tel:"]'],
                    ['key' => 'contact_form_selector', 'label' => 'Contact form selector', 'type' => 'text', 'default' => 'form.wpcf7-form, form.wpforms-form'],
                    ['key' => 'excluded_referral_hosts', 'label' => 'Excluded provider referral hosts (local report only)', 'type' => 'text', 'default' => 'veriff.com, maksekeskus.ee'],
                    ['key' => 'client_id', 'label' => 'OAuth client ID', 'type' => 'text', 'default' => '', 'sensitive' => false],
                    ['key' => 'client_secret', 'label' => 'OAuth client secret', 'type' => 'password', 'default' => '', 'sensitive' => true],
                    ['key' => 'refresh_token', 'label' => 'Refresh token', 'type' => 'password', 'default' => '', 'sensitive' => true],
                ],
            ],
            'search-console' => [
                'label' => 'Google Search Console',
                'bucket' => 'external connector',
                'phase' => 'Phase 0 / Phase 1',
                'mode' => 'oauth',
                'fields' => [
                    ['key' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox', 'default' => false],
                    ['key' => 'property_url', 'label' => 'Property URL', 'type' => 'url', 'default' => ''],
                    ['key' => 'client_id', 'label' => 'OAuth client ID', 'type' => 'text', 'default' => ''],
                    ['key' => 'client_secret', 'label' => 'OAuth client secret', 'type' => 'password', 'default' => '', 'sensitive' => true],
                    ['key' => 'refresh_token', 'label' => 'Refresh token', 'type' => 'password', 'default' => '', 'sensitive' => true],
                ],
            ],
            'clarity' => [
                'label' => 'Microsoft Clarity',
                'bucket' => 'external connector',
                'phase' => 'Phase 1+',
                'mode' => 'api-token-read-only',
                'fields' => [
                    ['key' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox', 'default' => false],
                    ['key' => 'project_id', 'label' => 'Public Clarity project ID (reference only)', 'type' => 'text', 'default' => 'y89zzcivhx', 'description' => 'The export token determines the project used by the API; this value is retained only for administrator reference.'],
                    ['key' => 'api_token', 'label' => 'Data Export API token', 'type' => 'password', 'default' => '', 'sensitive' => true, 'description' => 'Generate this in Clarity → Settings → Data Export. Prefer the AISEA_CLARITY_API_TOKEN wp-config constant when available.'],
                    ['key' => 'lookback_days', 'label' => 'Export lookback days', 'type' => 'int', 'default' => 3, 'min' => 1, 'max' => 3, 'description' => 'Microsoft supports only 1, 2, or 3 days for this endpoint.'],
                    ['key' => 'minimum_sessions', 'label' => 'Minimum page session observations for scoring', 'type' => 'int', 'default' => 5, 'min' => 1, 'max' => 1000],
                    ['key' => 'minimum_friction_score', 'label' => 'Minimum internal friction score', 'type' => 'int', 'default' => 10, 'min' => 0, 'max' => 100, 'description' => 'Internal prioritisation threshold only; this is not a Microsoft Clarity metric.'],
                ],
            ],
            'dataverse' => [
                'label' => 'Dataverse',
                'bucket' => 'external connector',
                'phase' => 'Phase 2+',
                'mode' => 'service-principal',
                'fields' => [
                    ['key' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox', 'default' => false],
                    ['key' => 'environment_url', 'label' => 'Environment URL', 'type' => 'url', 'default' => ''],
                    ['key' => 'tenant_id', 'label' => 'Tenant ID', 'type' => 'text', 'default' => ''],
                    ['key' => 'client_id', 'label' => 'Client ID', 'type' => 'text', 'default' => ''],
                    ['key' => 'client_secret', 'label' => 'Client secret', 'type' => 'password', 'default' => '', 'sensitive' => true],
                    ['key' => 'table_prefix', 'label' => 'Table prefix', 'type' => 'text', 'default' => 'aisea_'],
                ],
            ],
        ];
    }

    public static function get(string $key): ?array
    {
        $definitions = self::definitions();

        return $definitions[$key] ?? null;
    }

    public static function keys(): array
    {
        return array_keys(self::definitions());
    }
}
