<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\ConnectorManifest;
use AddressInEstoniaSEOAgent\Support\ConnectorSettingsRepository;
use AddressInEstoniaSEOAgent\Support\Health;
use AddressInEstoniaSEOAgent\Support\GoogleOAuthConnection;
use AddressInEstoniaSEOAgent\Support\Options;
use AddressInEstoniaSEOAgent\Support\ClarityHeadTag;

final class SettingsPage
{
    private Logger $logger;
    private Health $health;
    private ConnectorSettingsRepository $connectors;

    public function __construct(Logger $logger, Health $health)
    {
        $this->logger = $logger;
        $this->health = $health;
        $this->connectors = new ConnectorSettingsRepository();
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        if (isset($_POST['aisea_save_settings'])) {
            check_admin_referer('aisea_save_settings');

            $clarity_project_id = sanitize_key((string) wp_unslash($_POST['clarity_project_id'] ?? ''));

            if (!ClarityHeadTag::is_valid_project_id($clarity_project_id)) {
                $clarity_project_id = ClarityHeadTag::DEFAULT_PROJECT_ID;
            }

            $settings = [
                'reporting_window_days' => max(1, absint($_POST['reporting_window_days'] ?? 7)),
                'reporting_start_date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_POST['reporting_start_date'] ?? ''))
                    ? sanitize_text_field((string) $_POST['reporting_start_date'])
                    : '',
                'log_retention_days' => max(1, absint($_POST['log_retention_days'] ?? 30)),
                'automatic_refresh_enabled' => isset($_POST['automatic_refresh_enabled']),
                'clarity_head_enabled' => isset($_POST['clarity_head_enabled']),
                'clarity_project_id' => $clarity_project_id,
            ];

            Options::update_settings(array_merge(Options::get_settings(), $settings));
            $this->logger->log('Settings updated.', $settings);

            echo '<div class="notice notice-success"><p>Settings saved.</p></div>';
        }

        $settings = Options::get_settings();
        $notice = $this->notice_from_query();
        $connector_settings = $this->connectors->all();
        $connector_definitions = ConnectorManifest::definitions();
        $google_oauth = (new GoogleOAuthConnection())->summary();
        ?>
        <div class="wrap aisea-wrap">
            <div class="aisea-page-header">
                <div><p class="aisea-eyebrow">System configuration</p><h1>Connections and settings</h1><p class="aisea-lead">Manage read-only data sources, update cadence, and reporting boundaries.</p></div>
                <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aisea-dashboard')); ?>">← Overview</a>
            </div>

            <?php if ($notice !== null): ?>
                <div class="notice notice-<?php echo esc_attr($notice['type']); ?>"><p><?php echo esc_html($notice['message']); ?></p></div>
            <?php endif; ?>

            <div class="aisea-card" id="automatic-updates">
                <div class="aisea-card-heading"><div><p class="aisea-eyebrow">Automation</p><h2>Automatic data updates</h2></div><span class="aisea-badge aisea-badge-<?php echo !empty($settings['automatic_refresh_enabled']) ? 'good' : 'warning'; ?>"><?php echo !empty($settings['automatic_refresh_enabled']) ? 'ON' : 'PAUSED'; ?></span></div>
                <p class="aisea-muted">Configured sources refresh in the background without publishing or changing external settings. WooCommerce runs hourly; GA4 and Clarity every six hours; Search Console daily; the same-origin crawl and local report weekly.</p>
                <form method="post">
                    <?php wp_nonce_field('aisea_save_settings'); ?>
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row">Background updates</th>
                            <td>
                                <label><input name="automatic_refresh_enabled" id="automatic_refresh_enabled" type="checkbox" value="1" <?php checked(!empty($settings['automatic_refresh_enabled'])); ?>> Keep configured read-only evidence current automatically</label>
                                <p class="description">Turning this off pauses scheduled collection but does not delete snapshots or disconnect accounts. Manual refresh remains available.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="reporting_window_days">Reporting window days</label></th>
                            <td><input name="reporting_window_days" id="reporting_window_days" type="number" min="1" value="<?php echo esc_attr((string) ($settings['reporting_window_days'] ?? 7)); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="reporting_start_date">Fixed reporting start date</label></th>
                            <td>
                                <input name="reporting_start_date" id="reporting_start_date" type="date" value="<?php echo esc_attr((string) ($settings['reporting_start_date'] ?? '')); ?>">
                                <p class="description">Optional UTC baseline for WooCommerce and GA4 reconciliation. Leave blank to use the rolling window. A fixed date excludes earlier orders from the comparison but does not erase them.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="log_retention_days">Log retention days</label></th>
                            <td><input name="log_retention_days" id="log_retention_days" type="number" min="1" value="<?php echo esc_attr((string) ($settings['log_retention_days'] ?? 30)); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row">Microsoft Clarity head tag</th>
                            <td>
                                <label>
                                    <input name="clarity_head_enabled" id="clarity_head_enabled" type="checkbox" value="1" <?php checked(!empty($settings['clarity_head_enabled'])); ?>>
                                    Load the Microsoft Clarity tracking tag in the public site head
                                </label>
                                <p class="description"><strong>Enable only after removing any existing manual, CookieYes-installed, or Microsoft Clarity plugin tag.</strong> Loading Clarity twice can duplicate or distort session evidence. CookieYes consent signaling may remain enabled.</p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="clarity_project_id">Clarity project ID</label></th>
                            <td>
                                <input name="clarity_project_id" id="clarity_project_id" type="text" class="regular-text" pattern="[A-Za-z0-9_-]{4,64}" value="<?php echo esc_attr((string) ($settings['clarity_project_id'] ?? ClarityHeadTag::DEFAULT_PROJECT_ID)); ?>">
                                <p class="description">The public project ID only—not an API token. This browser tag supports Clarity analytics and domain verification. Citation evidence is reported by Clarity from Microsoft Copilot and participating partners; Bot Activity still requires Microsoft's supported WordPress or server/CDN log integration.</p>
                            </td>
                        </tr>
                    </table>
                    <p><button type="submit" class="button button-primary" name="aisea_save_settings" value="1">Save settings</button></p>
                </form>
            </div>

            <div class="aisea-card">
                <p class="aisea-eyebrow">Data sources</p>
                <h2>Connector settings</h2>
                <p class="aisea-muted">Open only the source you need. Saving or testing a connector never publishes content or writes to the external service.</p>
            </div>

            <div class="aisea-card">
                <div class="aisea-card-heading"><h2>Google connection</h2><span class="aisea-badge aisea-badge-<?php echo 'connected' === ($google_oauth['status'] ?? '') ? 'good' : 'warning'; ?>"><?php echo esc_html(ucwords(str_replace('-', ' ', (string) ($google_oauth['status'] ?? 'not-connected')))); ?></span></div>
                <?php if (!empty($google_oauth['connected_at'])): ?>
                    <p class="aisea-muted"><strong>Connected:</strong> <?php echo esc_html((string) $google_oauth['connected_at']); ?></p>
                <?php endif; ?>
                <p class="aisea-muted">Connect once to authorize the read-only GA4 and Search Console scopes. Enter the OAuth client ID and secret in either connector below before starting.</p>
                <p class="aisea-muted"><strong>Authorized redirect URI:</strong> <code><?php echo esc_html((string) ($google_oauth['redirect_uri'] ?? '')); ?></code></p>
                <p class="aisea-muted">The callback stores the refresh token for both connectors. Enabled connectors are then collected by the read-only automatic update schedule above.</p>
                <form method="get" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;margin-right:8px;">
                    <?php wp_nonce_field('aisea_google_oauth_start'); ?>
                    <input type="hidden" name="action" value="aisea_google_oauth_start">
                    <button type="submit" class="button button-primary">Connect Google</button>
                </form>
                <?php if (($google_oauth['status'] ?? '') === 'connected'): ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block;">
                        <?php wp_nonce_field('aisea_google_oauth_disconnect'); ?>
                        <input type="hidden" name="action" value="aisea_google_oauth_disconnect">
                        <button type="submit" class="button">Disconnect locally</button>
                    </form>
                <?php endif; ?>
            </div>

            <?php foreach ($connector_definitions as $key => $definition): ?>
                <?php $connector = $connector_settings[$key] ?? []; ?>
                <?php $connector_state = $this->connector_state($connector); ?>
                <details class="aisea-card aisea-connector-card" <?php echo 'good' !== $connector_state['state'] ? 'open' : ''; ?>>
                    <summary class="aisea-connector-summary">
                        <span><strong><?php echo esc_html($definition['label']); ?></strong><small><?php echo esc_html($definition['bucket'] . ' · ' . $definition['mode']); ?></small></span>
                        <span class="aisea-badge aisea-badge-<?php echo esc_attr($connector_state['state']); ?>"><?php echo esc_html($connector_state['label']); ?></span>
                    </summary>
                    <div class="aisea-connector-body">
                    <p class="aisea-muted">
                        <?php echo esc_html($definition['bucket']); ?>
                        <?php echo esc_html(' | ' . $definition['phase']); ?>
                        <?php echo esc_html(' | mode: ' . $definition['mode']); ?>
                    </p>
                    <p>
                        <strong>Enabled:</strong> <?php echo !empty($connector['enabled']) ? 'Yes' : 'No'; ?>
                        <?php if (!empty($connector['last_test']) && is_array($connector['last_test'])): ?>
                            <br>
                            <strong>Last test:</strong> <?php echo esc_html(strtoupper((string) ($connector['last_test']['status'] ?? 'unknown'))); ?>
                            <span class="aisea-muted"><?php echo esc_html((string) ($connector['last_test']['tested_at'] ?? '')); ?></span>
                        <?php endif; ?>
                    </p>

                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <?php wp_nonce_field('aisea_save_connector_settings_' . $key); ?>
                        <input type="hidden" name="action" value="aisea_save_connector_settings">
                        <input type="hidden" name="connector_key" value="<?php echo esc_attr($key); ?>">
                        <table class="form-table" role="presentation">
                            <?php foreach ($definition['fields'] as $field): ?>
                                <tr>
                                    <th scope="row"><label for="<?php echo esc_attr($key . '_' . $field['key']); ?>"><?php echo esc_html($field['label']); ?></label></th>
                                    <td>
                                        <?php echo $this->render_field($key, $field, $connector[$field['key']] ?? null); ?>
                                        <?php if (!empty($field['description'])): ?>
                                            <p class="description"><?php echo esc_html((string) $field['description']); ?></p>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </table>
                        <p><button type="submit" class="button button-primary">Save connector settings</button></p>
                    </form>

                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <?php wp_nonce_field('aisea_test_connector_' . $key); ?>
                        <input type="hidden" name="action" value="aisea_test_connector">
                        <input type="hidden" name="connector_key" value="<?php echo esc_attr($key); ?>">
                        <p><button type="submit" class="button">Run test</button></p>
                    </form>

                    <?php if (!empty($connector['last_test']) && is_array($connector['last_test'])): ?>
                        <div class="aisea-inline-result aisea-accent-<?php echo esc_attr($this->test_state((string) ($connector['last_test']['status'] ?? ''))); ?>">
                            <p><strong>Latest test result:</strong> <?php echo esc_html(strtoupper((string) ($connector['last_test']['status'] ?? 'unknown'))); ?></p>
                            <p><strong><?php echo esc_html((string) ($connector['last_test']['title'] ?? '')); ?></strong></p>
                            <p class="aisea-muted"><?php echo esc_html((string) ($connector['last_test']['message'] ?? '')); ?></p>
                        </div>
                    <?php endif; ?>
                    </div>
                </details>
            <?php endforeach; ?>
        </div>
        <?php
    }

    private function notice_from_query(): ?array
    {
        $code = sanitize_key($_GET['aisea_notice'] ?? '');
        $type = sanitize_key($_GET['aisea_notice_type'] ?? 'success');

        if ($code === '') {
            return null;
        }

        $messages = [
            'unknown_connector' => 'The requested connector was not recognized.',
            'google_oauth_missing_client' => 'Enter an OAuth client ID and client secret in GA4 or Search Console settings before connecting Google.',
            'google_oauth_invalid_state' => 'The Google OAuth callback could not be verified. Start the connection again.',
            'google_oauth_denied' => 'Google authorization was cancelled or denied.',
            'google_oauth_missing_code' => 'Google did not return an authorization code. Start the connection again.',
            'google_oauth_exchange_failed' => 'Google rejected the OAuth exchange. Verify the client, redirect URI, and consent-screen test user.',
            'google_oauth_connected' => 'Google connected for read-only GA4 and Search Console scopes. Enable and test each connector separately.',
            'google_oauth_disconnected' => 'Google credentials were removed locally from both connectors. Revoke the grant in Google Account if needed.',
        ];

        if (substr($code, -6) === '_saved') {
            $messages[$code] = 'Connector settings saved.';
        }

        if (strpos($code, 'unknown_connector') === 0) {
            $messages[$code] = 'The requested connector was not recognized.';
        }

        if (false !== strpos($code, '_tested_pass')) {
            $messages[$code] = 'Connector test passed.';
        } elseif (false !== strpos($code, '_tested_warn')) {
            $messages[$code] = 'Connector test completed with a warning.';
        } elseif (false !== strpos($code, '_tested_fail')) {
            $messages[$code] = 'Connector test failed.';
        }

        return [
            'type' => in_array($type, ['success', 'warning', 'error', 'info'], true) ? $type : 'success',
            'message' => $messages[$code] ?? 'Action completed.',
        ];
    }

    private function render_field(string $connector_key, array $field, $value): string
    {
        $name = 'connector[' . $field['key'] . ']';
        $id = $connector_key . '_' . $field['key'];
        $type = $field['type'] ?? 'text';
        $is_sensitive = !empty($field['sensitive']);

        if ($type === 'checkbox') {
            return sprintf(
                '<label><input type="checkbox" name="%s" id="%s" value="1" %s> %s</label>',
                esc_attr($name),
                esc_attr($id),
                checked(!empty($value), true, false),
                esc_html__('Enabled for this connector', 'addressinestonia-seo-agent')
            );
        }

        $input_type = $type === 'password' ? 'password' : ($type === 'url' ? 'url' : ($type === 'int' ? 'number' : 'text'));
        $input_value = $is_sensitive ? '' : (string) $value;
        $placeholder = $is_sensitive && !empty($value) ? 'Stored' : '';
        $number_attributes = '';
        if ('int' === $type) {
            $number_attributes = sprintf(
                ' min="%s" max="%s" step="1"',
                esc_attr((string) ($field['min'] ?? 0)),
                esc_attr((string) ($field['max'] ?? PHP_INT_MAX))
            );
        }

        return sprintf(
            '<input type="%s" name="%s" id="%s" value="%s" placeholder="%s" class="regular-text"%s>',
            esc_attr($input_type),
            esc_attr($name),
            esc_attr($id),
            esc_attr($input_value),
            esc_attr($placeholder),
            $number_attributes
        );
    }

    private function connector_state(array $connector): array
    {
        if (empty($connector['enabled'])) {
            return ['state' => 'neutral', 'label' => 'Paused'];
        }

        $test = (string) ($connector['last_test']['status'] ?? '');
        if ('pass' === $test) {
            return ['state' => 'good', 'label' => 'Connected'];
        }
        if ('fail' === $test) {
            return ['state' => 'bad', 'label' => 'Needs attention'];
        }

        return ['state' => 'warning', 'label' => 'Enabled · check'];
    }

    private function test_state(string $status): string
    {
        if ('pass' === $status) {
            return 'good';
        }
        if ('fail' === $status) {
            return 'bad';
        }

        return 'warning';
    }
}
