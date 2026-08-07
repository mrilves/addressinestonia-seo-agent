<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\ConnectorManifest;
use AddressInEstoniaSEOAgent\Support\ConnectorSettingsRepository;
use AddressInEstoniaSEOAgent\Support\Health;
use AddressInEstoniaSEOAgent\Support\Options;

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

            $settings = [
                'reporting_window_days' => max(1, absint($_POST['reporting_window_days'] ?? 7)),
                'log_retention_days' => max(1, absint($_POST['log_retention_days'] ?? 30)),
                'status' => sanitize_text_field($_POST['status'] ?? 'parked-foundation'),
            ];

            Options::update_settings($settings);
            $this->logger->log('Settings updated.', $settings);

            echo '<div class="notice notice-success"><p>Settings saved.</p></div>';
        }

        $settings = Options::get_settings();
        $notice = $this->notice_from_query();
        $connector_settings = $this->connectors->all();
        $connector_definitions = ConnectorManifest::definitions();
        ?>
        <div class="wrap aisea-wrap">
            <h1>Address in Estonia SEO Agent Settings</h1>

            <?php if ($notice !== null): ?>
                <div class="notice notice-<?php echo esc_attr($notice['type']); ?>"><p><?php echo esc_html($notice['message']); ?></p></div>
            <?php endif; ?>

            <div class="aisea-card">
                <p class="aisea-muted">Foundation settings for the future growth system. Connector settings are local and read-only by default until you save them.</p>
                <form method="post">
                    <?php wp_nonce_field('aisea_save_settings'); ?>
                    <table class="form-table" role="presentation">
                        <tr>
                            <th scope="row"><label for="reporting_window_days">Reporting window days</label></th>
                            <td><input name="reporting_window_days" id="reporting_window_days" type="number" min="1" value="<?php echo esc_attr((string) ($settings['reporting_window_days'] ?? 7)); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="log_retention_days">Log retention days</label></th>
                            <td><input name="log_retention_days" id="log_retention_days" type="number" min="1" value="<?php echo esc_attr((string) ($settings['log_retention_days'] ?? 30)); ?>"></td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="status">Project state</label></th>
                            <td>
                                <select name="status" id="status">
                                    <option value="parked-foundation" <?php selected(($settings['status'] ?? '') === 'parked-foundation'); ?>>Parked foundation</option>
                                    <option value="ready-for-tracking-proof" <?php selected(($settings['status'] ?? '') === 'ready-for-tracking-proof'); ?>>Ready for tracking proof</option>
                                </select>
                            </td>
                        </tr>
                    </table>
                    <p><button type="submit" class="button button-primary" name="aisea_save_settings" value="1">Save settings</button></p>
                </form>
            </div>

            <div class="aisea-card">
                <h2>Current status</h2>
                <p><?php echo esc_html($this->health->status_label()); ?></p>
            </div>

            <div class="aisea-card">
                <h2>Connector settings</h2>
                <p class="aisea-muted">Each connector can be saved separately. Tests are read-only status checks and do not publish or write to external services.</p>
            </div>

            <?php foreach ($connector_definitions as $key => $definition): ?>
                <?php $connector = $connector_settings[$key] ?? []; ?>
                <div class="aisea-card">
                    <h3><?php echo esc_html($definition['label']); ?></h3>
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
                                    <td><?php echo $this->render_field($key, $field, $connector[$field['key']] ?? null); ?></td>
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
                        <div class="aisea-card">
                            <p><strong>Latest test result:</strong> <?php echo esc_html(strtoupper((string) ($connector['last_test']['status'] ?? 'unknown'))); ?></p>
                            <p><strong><?php echo esc_html((string) ($connector['last_test']['title'] ?? '')); ?></strong></p>
                            <p class="aisea-muted"><?php echo esc_html((string) ($connector['last_test']['message'] ?? '')); ?></p>
                        </div>
                    <?php endif; ?>
                </div>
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

        $input_type = $type === 'password' ? 'password' : ($type === 'url' ? 'url' : 'text');
        $input_value = $is_sensitive ? '' : (string) $value;
        $placeholder = $is_sensitive && !empty($value) ? 'Stored' : '';

        return sprintf(
            '<input type="%s" name="%s" id="%s" value="%s" placeholder="%s" class="regular-text">',
            esc_attr($input_type),
            esc_attr($name),
            esc_attr($id),
            esc_attr($input_value),
            esc_attr($placeholder)
        );
    }
}
