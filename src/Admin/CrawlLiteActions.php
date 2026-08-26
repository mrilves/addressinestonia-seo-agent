<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\CrawlLiteAudit;

final class CrawlLiteActions
{
    private Logger $logger;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
    }

    public function register(): void
    {
        add_action('admin_post_aisea_run_crawl_lite', [$this, 'run']);
    }

    public function run(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to run this audit.', 'addressinestonia-seo-agent'));
        }
        check_admin_referer('aisea_run_crawl_lite');

        $snapshot = (new CrawlLiteAudit())->run();
        $this->logger->log('Manual Crawl Lite audit requested.', [
            'status' => (string) ($snapshot['status'] ?? 'unknown'),
            'audited_url_count' => (int) ($snapshot['audited_url_count'] ?? 0),
        ]);
        wp_safe_redirect(add_query_arg([
            'page' => 'aisea-crawl-audit',
            'aisea_notice' => 'crawl_lite_completed',
            'aisea_notice_type' => 'success',
        ], admin_url('admin.php')));
        exit;
    }
}
