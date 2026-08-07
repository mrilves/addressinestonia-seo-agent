<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\ConnectorSettingsRepository;
use AddressInEstoniaSEOAgent\Support\ConnectorTester;

final class ConnectorActions
{
    private Logger $logger;
    private ConnectorSettingsRepository $settings;
    private ConnectorTester $tester;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
        $this->settings = new ConnectorSettingsRepository();
        $this->tester = new ConnectorTester($this->settings);
    }

    public function register(): void
    {
        add_action('admin_post_aisea_save_connector_settings', [$this, 'save']);
        add_action('admin_post_aisea_test_connector', [$this, 'test']);
    }

    public function save(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        $key = sanitize_key($_POST['connector_key'] ?? '');
        check_admin_referer('aisea_save_connector_settings_' . $key);

        $definition = \AddressInEstoniaSEOAgent\Support\ConnectorManifest::get($key);
        if (!$definition) {
            $this->redirect_with_notice('unknown_connector', 'error');
        }

        $saved = $this->settings->save($key, (array) ($_POST['connector'] ?? []));
        $this->logger->log('Connector settings saved.', [
            'connector' => $key,
            'status' => $saved['enabled'] ?? 0,
        ]);

        $this->redirect_with_notice($key . '_saved', 'success');
    }

    public function test(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        $key = sanitize_key($_POST['connector_key'] ?? '');
        check_admin_referer('aisea_test_connector_' . $key);

        $definition = \AddressInEstoniaSEOAgent\Support\ConnectorManifest::get($key);
        if (!$definition) {
            $this->redirect_with_notice('unknown_connector', 'error');
        }

        $result = $this->tester->test($key);
        $this->settings->update_test_result($key, $result);

        $this->logger->log('Connector test executed.', [
            'connector' => $key,
            'status' => $result['status'],
        ]);

        $this->redirect_with_notice($key . '_tested_' . $result['status'], $result['status'] === 'pass' ? 'success' : 'warning');
    }

    private function redirect_with_notice(string $code, string $type): void
    {
        $url = add_query_arg([
            'page' => 'aisea-settings',
            'aisea_notice' => $code,
            'aisea_notice_type' => $type,
        ], admin_url('admin.php'));

        wp_safe_redirect($url);
        exit;
    }
}
