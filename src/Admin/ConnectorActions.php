<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\ConnectorSettingsRepository;
use AddressInEstoniaSEOAgent\Support\ConnectorSnapshotRepository;
use AddressInEstoniaSEOAgent\Support\ConnectorTester;
use AddressInEstoniaSEOAgent\Support\Ga4ReadOnlyAdapter;
use AddressInEstoniaSEOAgent\Support\SearchConsoleReadOnlyAdapter;
use AddressInEstoniaSEOAgent\Support\WooCommerceOrderAdapter;
use AddressInEstoniaSEOAgent\Support\ClarityReadOnlyAdapter;
use AddressInEstoniaSEOAgent\Core\Scheduler;

final class ConnectorActions
{
    private Logger $logger;
    private ConnectorSettingsRepository $settings;
    private ConnectorTester $tester;
    private WooCommerceOrderAdapter $woocommerce_orders;
    private Ga4ReadOnlyAdapter $ga4;
    private SearchConsoleReadOnlyAdapter $search_console;
    private ClarityReadOnlyAdapter $clarity;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
        $this->settings = new ConnectorSettingsRepository();
        $this->tester = new ConnectorTester($this->settings);
        $this->woocommerce_orders = new WooCommerceOrderAdapter(
            $this->settings,
            new ConnectorSnapshotRepository()
        );
        $this->ga4 = new Ga4ReadOnlyAdapter(
            $this->settings,
            new ConnectorSnapshotRepository()
        );
        $this->search_console = new SearchConsoleReadOnlyAdapter(
            $this->settings,
            new ConnectorSnapshotRepository()
        );
        $this->clarity = new ClarityReadOnlyAdapter(
            $this->settings,
            new ConnectorSnapshotRepository()
        );
    }

    public function register(): void
    {
        add_action('admin_post_aisea_save_connector_settings', [$this, 'save']);
        add_action('admin_post_aisea_test_connector', [$this, 'test']);
        add_action('admin_post_aisea_refresh_woocommerce_snapshot', [$this, 'refresh_woocommerce_snapshot']);
        add_action('admin_post_aisea_refresh_ga4_snapshot', [$this, 'refresh_ga4_snapshot']);
        add_action('admin_post_aisea_refresh_search_console_snapshot', [$this, 'refresh_search_console_snapshot']);
        add_action('admin_post_aisea_refresh_clarity_snapshot', [$this, 'refresh_clarity_snapshot']);
        add_action('admin_post_aisea_queue_full_refresh', [$this, 'queue_full_refresh']);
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

    public function refresh_woocommerce_snapshot(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        check_admin_referer('aisea_refresh_woocommerce_snapshot');
        $snapshot = $this->woocommerce_orders->refresh_snapshot();
        $status = (string) ($snapshot['status'] ?? 'error');

        $this->logger->log('WooCommerce local order snapshot refresh requested.', [
            'status' => $status,
            'paid_order_count' => $snapshot['aggregates']['paid_order_count'] ?? 0,
        ]);

        $notice_type = 'available' === $status ? 'success' : 'warning';
        $this->redirect_with_notice('woocommerce_snapshot_' . $status, $notice_type, 'aisea-reconciliation-summary');
    }

    public function refresh_ga4_snapshot(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        check_admin_referer('aisea_refresh_ga4_snapshot');
        $snapshot = $this->ga4->refresh_snapshot();
        $status = (string) ($snapshot['status'] ?? 'error');

        $this->logger->log('GA4 read-only snapshot refresh requested.', [
            'status' => $status,
            'failed_report' => $snapshot['failed_report'] ?? '',
        ]);

        $notice_type = 'available' === $status ? 'success' : 'warning';
        $this->redirect_with_notice('ga4_snapshot_' . $status, $notice_type, 'aisea-reconciliation-summary');
    }

    public function refresh_search_console_snapshot(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        check_admin_referer('aisea_refresh_search_console_snapshot');
        $snapshot = $this->search_console->refresh_snapshot();
        $status = (string) ($snapshot['status'] ?? 'error');

        $this->logger->log('Search Console read-only snapshot refresh requested.', [
            'status' => $status,
            'failed_report' => $snapshot['failed_report'] ?? '',
        ]);

        $notice_type = 'available' === $status ? 'success' : 'warning';
        $this->redirect_with_notice('search_console_snapshot_' . $status, $notice_type, 'aisea-reconciliation-summary');
    }

    public function refresh_clarity_snapshot(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        check_admin_referer('aisea_refresh_clarity_snapshot');
        $snapshot = $this->clarity->refresh_snapshot();
        $status = (string) ($snapshot['status'] ?? 'error');

        $this->logger->log('Microsoft Clarity read-only aggregate snapshot refresh requested.', [
            'status' => $status,
            'page_count' => $snapshot['totals']['page_count'] ?? 0,
        ]);

        $notice_type = 'available' === $status ? 'success' : ('cooldown' === $status ? 'info' : 'warning');
        $this->redirect_with_notice('clarity_snapshot_' . $status, $notice_type, 'aisea-analytics-report');
    }

    public function queue_full_refresh(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        check_admin_referer('aisea_queue_full_refresh');
        if (!wp_next_scheduled(Scheduler::ON_DEMAND_HOOK)) {
            wp_schedule_single_event(time() + 5, Scheduler::ON_DEMAND_HOOK);
        }

        $this->logger->log('Owner-requested read-only full refresh queued.');
        $this->redirect_with_notice('full_refresh_queued', 'success', 'aisea-dashboard');
    }

    private function redirect_with_notice(string $code, string $type, string $page = 'aisea-settings'): void
    {
        $url = add_query_arg([
            'page' => $page,
            'aisea_notice' => $code,
            'aisea_notice_type' => $type,
        ], admin_url('admin.php'));

        wp_safe_redirect($url);
        exit;
    }
}
