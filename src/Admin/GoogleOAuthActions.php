<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\ConnectorSettingsRepository;
use AddressInEstoniaSEOAgent\Support\GoogleOAuthConnection;

final class GoogleOAuthActions
{
    private Logger $logger;
    private ConnectorSettingsRepository $settings;
    private GoogleOAuthConnection $oauth;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
        $this->settings = new ConnectorSettingsRepository();
        $this->oauth = new GoogleOAuthConnection();
    }

    public function register(): void
    {
        add_action('admin_post_aisea_google_oauth_start', [$this, 'start']);
        add_action('admin_post_aisea_google_oauth_callback', [$this, 'callback']);
        add_action('admin_post_aisea_google_oauth_disconnect', [$this, 'disconnect']);
    }

    public function start(): void
    {
        $this->guard();
        check_admin_referer('aisea_google_oauth_start');

        $client = $this->client_credentials();
        if ($client === null) {
            $this->redirect('google_oauth_missing_client', 'warning');
        }

        $state = $this->oauth->create_state(get_current_user_id());
        $url = $this->oauth->authorization_url($client['client_id'], $state);

        // The URL is built from a fixed Google endpoint and the stored client ID.
        wp_redirect($url);
        exit;
    }

    public function callback(): void
    {
        $this->guard();

        $user_id = get_current_user_id();
        $state = sanitize_text_field(wp_unslash($_GET['state'] ?? ''));
        if (!$this->oauth->consume_state($user_id, $state)) {
            $this->logger->log('Google OAuth callback rejected: invalid state.');
            $this->redirect('google_oauth_invalid_state', 'error');
        }

        if (!empty($_GET['error'])) {
            $this->logger->log('Google OAuth callback returned an authorization error.');
            $this->redirect('google_oauth_denied', 'warning');
        }

        $code = sanitize_text_field(wp_unslash($_GET['code'] ?? ''));
        if ($code === '') {
            $this->logger->log('Google OAuth callback did not include an authorization code.');
            $this->redirect('google_oauth_missing_code', 'error');
        }

        $client = $this->client_credentials();
        if ($client === null) {
            $this->redirect('google_oauth_missing_client', 'warning');
        }

        $result = $this->oauth->exchange_code($client['client_id'], $client['client_secret'], $code);
        if (($result['status'] ?? '') !== 'available') {
            $this->logger->log('Google OAuth token exchange failed.', [
                'reason' => $result['reason'] ?? 'unknown',
                'http_status' => $result['http_status'] ?? 0,
            ]);
            $this->redirect('google_oauth_exchange_failed', 'error');
        }

        $refresh_token = (string) $result['refresh_token'];
        foreach (['ga4', 'search-console'] as $key) {
            $current = $this->settings->get($key);
            $this->settings->save($key, array_merge($current, [
                'client_id' => $client['client_id'],
                'client_secret' => $client['client_secret'],
                'refresh_token' => $refresh_token,
            ]));
        }

        $this->oauth->save_connection_metadata();
        $this->logger->log('Google OAuth connection completed for read-only GA4 and Search Console scopes.');
        $this->redirect('google_oauth_connected', 'success');
    }

    public function disconnect(): void
    {
        $this->guard();
        check_admin_referer('aisea_google_oauth_disconnect');

        foreach (['ga4', 'search-console'] as $key) {
            $current = $this->settings->clear_sensitive_values($key);
            $this->settings->save($key, $current);
        }

        $this->oauth->clear_connection_metadata();
        $this->logger->log('Google OAuth credentials removed locally from both connectors.');
        $this->redirect('google_oauth_disconnected', 'success');
    }

    private function client_credentials(): ?array
    {
        $ga4 = $this->settings->get('ga4');
        if (!empty($ga4['client_id']) && !empty($ga4['client_secret'])) {
            return [
                'client_id' => (string) $ga4['client_id'],
                'client_secret' => (string) $ga4['client_secret'],
            ];
        }

        $search_console = $this->settings->get('search-console');
        if (!empty($search_console['client_id']) && !empty($search_console['client_secret'])) {
            return [
                'client_id' => (string) $search_console['client_id'],
                'client_secret' => (string) $search_console['client_secret'],
            ];
        }

        return null;
    }

    private function guard(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this action.', 'addressinestonia-seo-agent'));
        }
    }

    private function redirect(string $code, string $type): void
    {
        wp_safe_redirect(add_query_arg([
            'page' => 'aisea-settings',
            'aisea_notice' => $code,
            'aisea_notice_type' => $type,
        ], admin_url('admin.php')));
        exit;
    }
}
