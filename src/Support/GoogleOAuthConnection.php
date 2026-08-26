<?php

namespace AddressInEstoniaSEOAgent\Support;

/**
 * Owns the administrator-initiated Google OAuth flow for GA4 and Search Console.
 *
 * This class does not run automatically. A logged-in administrator must start
 * the flow from the settings page, and the callback stores only the OAuth
 * material needed by the existing read-only connector adapters.
 */
final class GoogleOAuthConnection
{
    private const AUTHORIZATION_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const STATE_TTL = 600;
    private const STATE_TRANSIENT_PREFIX = 'aisea_google_oauth_state_';
    private const CONNECTION_OPTION = 'aisea_google_oauth_connection';

    public const SCOPES = [
        'https://www.googleapis.com/auth/analytics.readonly',
        'https://www.googleapis.com/auth/webmasters.readonly',
    ];

    public function redirect_uri(): string
    {
        return admin_url('admin-post.php?action=aisea_google_oauth_callback');
    }

    public function create_state(int $user_id): string
    {
        $state = wp_generate_password(48, false, false);
        $fingerprint = hash_hmac('sha256', $state, wp_salt('auth'));

        set_transient(self::STATE_TRANSIENT_PREFIX . $user_id, $fingerprint, self::STATE_TTL);

        return $state;
    }

    public function consume_state(int $user_id, string $state): bool
    {
        $key = self::STATE_TRANSIENT_PREFIX . $user_id;
        $expected = (string) get_transient($key);
        delete_transient($key);

        if ($expected === '' || $state === '') {
            return false;
        }

        $actual = hash_hmac('sha256', $state, wp_salt('auth'));

        return hash_equals($expected, $actual);
    }

    public function authorization_url(string $client_id, string $state): string
    {
        return add_query_arg([
            'client_id' => $client_id,
            'redirect_uri' => $this->redirect_uri(),
            'response_type' => 'code',
            'scope' => implode(' ', self::SCOPES),
            'access_type' => 'offline',
            'prompt' => 'consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ], self::AUTHORIZATION_URL);
    }

    public function exchange_code(string $client_id, string $client_secret, string $code): array
    {
        $response = wp_remote_post(self::TOKEN_URL, [
            'timeout' => 20,
            'body' => [
                'code' => $code,
                'client_id' => $client_id,
                'client_secret' => $client_secret,
                'redirect_uri' => $this->redirect_uri(),
                'grant_type' => 'authorization_code',
            ],
        ]);

        if (is_wp_error($response)) {
            return [
                'status' => 'unavailable',
                'reason' => 'token_endpoint_unavailable',
            ];
        }

        $status = (int) wp_remote_retrieve_response_code($response);
        $decoded = json_decode((string) wp_remote_retrieve_body($response), true);

        if ($status < 200 || $status >= 300 || !is_array($decoded)) {
            return [
                'status' => 'failed',
                'reason' => 'token_exchange_rejected',
                'http_status' => $status,
            ];
        }

        $refresh_token = (string) ($decoded['refresh_token'] ?? '');
        if ($refresh_token === '') {
            return [
                'status' => 'failed',
                'reason' => 'refresh_token_missing',
                'http_status' => $status,
            ];
        }

        return [
            'status' => 'available',
            'refresh_token' => $refresh_token,
        ];
    }

    public function save_connection_metadata(): void
    {
        Options::update_option(self::CONNECTION_OPTION, [
            'connected_at' => gmdate('c'),
            'scopes' => self::SCOPES,
        ], false);
    }

    public function clear_connection_metadata(): void
    {
        Options::delete_option(self::CONNECTION_OPTION);
    }

    public function summary(): array
    {
        $saved = Options::get_option(self::CONNECTION_OPTION, []);
        $saved = is_array($saved) ? $saved : [];
        $ga4 = (new ConnectorSettingsRepository())->get('ga4');
        $search_console = (new ConnectorSettingsRepository())->get('search-console');

        $connected = !empty($ga4['refresh_token']) && !empty($search_console['refresh_token']);

        return [
            'status' => $connected ? 'connected' : 'not-connected',
            'connected_at' => (string) ($saved['connected_at'] ?? ''),
            'scopes' => self::SCOPES,
            'redirect_uri' => $this->redirect_uri(),
        ];
    }
}
