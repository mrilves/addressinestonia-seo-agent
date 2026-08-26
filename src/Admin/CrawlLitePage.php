<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\CrawlLiteAudit;

final class CrawlLitePage
{
    private Logger $logger;
    private CrawlLiteAudit $audit;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
        $this->audit = new CrawlLiteAudit();
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }
        $this->logger->log('Crawl Lite audit screen viewed.');
        $report = $this->audit->summary();
        $latest = (array) ($report['latest'] ?? []);
        ?>
        <div class="wrap aisea-wrap">
            <div class="aisea-page-header"><div><p class="aisea-eyebrow">Technical visibility</p><h1>SEO Audit</h1><p class="aisea-lead">A capped same-origin crawl for indexability, metadata, structure, and internal-link review signals.</p></div><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aisea-dashboard')); ?>">← Overview</a></div>
            <?php if ('crawl_lite_completed' === sanitize_key($_GET['aisea_notice'] ?? '')): ?>
                <div class="notice notice-success is-dismissible"><p>Manual Crawl Lite audit completed. Review findings before deciding on any change.</p></div>
            <?php endif; ?>
            <div class="aisea-card">
                <p><strong>Status:</strong> <?php echo esc_html((string) ($report['status'] ?? 'not-run')); ?></p>
                <p><strong>Mode:</strong> <?php echo esc_html((string) ($report['mode'] ?? '')); ?></p>
                <p class="aisea-muted">This is an explicit, capped read-only check. It requests only public URLs on this WordPress site’s own host; it does not log in, submit forms, change metadata, or contact Google services.</p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('aisea_run_crawl_lite'); ?>
                    <input type="hidden" name="action" value="aisea_run_crawl_lite">
                    <p><button type="submit" class="button button-primary">Run manual read-only crawl</button> <span class="aisea-muted">Maximum <?php echo esc_html((string) ($report['limits']['maximum_urls'] ?? 100)); ?> public URLs; also refreshed weekly when automatic updates are on.</span></p>
                </form>
            </div>
            <?php if (!empty($latest)): ?>
                <div class="aisea-grid">
                    <div class="aisea-card"><h2>Coverage</h2><p><strong>Captured:</strong> <?php echo esc_html((string) ($latest['captured_at'] ?? '')); ?></p><p><strong>Audited URLs:</strong> <?php echo esc_html((string) ($latest['audited_url_count'] ?? 0)); ?></p><p><strong>Risk:</strong> <?php echo esc_html((string) ($latest['risk_level'] ?? 'unknown')); ?></p></div>
                    <div class="aisea-card"><h2>Discovery</h2><p><strong>Origin:</strong> <?php echo esc_html((string) ($latest['origin'] ?? '')); ?></p><p><strong>robots.txt:</strong> <?php echo esc_html((string) ($latest['robots']['status'] ?? '')); ?></p><p><strong>Sitemaps:</strong> <?php echo esc_html((string) ($latest['robots']['sitemap_count'] ?? 0)); ?></p></div>
                </div>
                <?php $this->table('Issue summary', (array) ($latest['issues'] ?? [])); ?>
                <div class="aisea-card"><h2>Page findings</h2><?php $this->rows((array) ($latest['rows'] ?? [])); ?></div>
                <div class="aisea-card"><h2>Limitations</h2><ul><?php foreach ((array) ($latest['limitations'] ?? []) as $note): ?><li><?php echo esc_html((string) $note); ?></li><?php endforeach; ?></ul></div>
            <?php endif; ?>
        </div>
        <?php
    }

    private function table(string $title, array $issues): void
    {
        ?><div class="aisea-card"><h2><?php echo esc_html($title); ?></h2><table class="aisea-table"><thead><tr><th>Issue</th><th>Count</th></tr></thead><tbody><?php foreach ($issues as $issue => $count): ?><tr><td><?php echo esc_html(str_replace('_', ' ', (string) $issue)); ?></td><td><?php echo esc_html((string) $count); ?></td></tr><?php endforeach; ?></tbody></table></div><?php
    }

    private function rows(array $rows): void
    {
        if (empty($rows)) {
            echo '<p class="aisea-muted">No public URLs were audited.</p>';
            return;
        }
        ?><table class="aisea-table"><thead><tr><th>URL</th><th>HTTP</th><th>Title</th><th>H1</th><th>Internal links</th><th>Flags</th></tr></thead><tbody><?php foreach ($rows as $row): ?><tr><td><a href="<?php echo esc_url((string) ($row['url'] ?? '')); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html((string) ($row['url'] ?? '')); ?></a></td><td><?php echo esc_html((string) ($row['status_code'] ?? 0)); ?></td><td><?php echo esc_html((string) ($row['title'] ?? '')); ?></td><td><?php echo esc_html((string) ($row['h1_count'] ?? 0)); ?></td><td><?php echo esc_html((string) ($row['internal_links'] ?? 0)); ?></td><td><?php echo esc_html(implode(', ', (array) ($row['flags'] ?? []))); ?></td></tr><?php endforeach; ?></tbody></table><?php
    }
}
