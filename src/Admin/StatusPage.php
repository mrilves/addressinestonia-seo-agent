<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\Health;

final class StatusPage
{
    private Logger $logger;
    private Health $health;

    public function __construct(Logger $logger, Health $health)
    {
        $this->logger = $logger;
        $this->health = $health;
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        $snapshot = $this->health->snapshot();
        $logs = $this->logger->get_entries();
        ?>
        <div class="wrap aisea-wrap">
            <h1>Address in Estonia SEO Agent</h1>

            <div class="aisea-card">
                <h2>Current state</h2>
                <p><strong><?php echo esc_html($snapshot['status_label']); ?></strong></p>
                <p class="aisea-muted"><?php echo esc_html($snapshot['status_detail']); ?></p>
            </div>

            <div class="aisea-grid">
                <?php foreach ($snapshot['checks'] as $check): ?>
                    <div class="aisea-card">
                        <h3><?php echo esc_html($check['label']); ?></h3>
                        <p><strong><?php echo esc_html($check['state']); ?></strong></p>
                        <p class="aisea-muted"><?php echo esc_html($check['detail']); ?></p>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="aisea-card">
                <h2>Recent log entries</h2>
                <table class="aisea-table">
                    <thead>
                    <tr>
                        <th>Time</th>
                        <th>Message</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach (array_slice(array_reverse($logs), 0, 10) as $entry): ?>
                        <tr>
                            <td><?php echo esc_html($entry['time'] ?? ''); ?></td>
                            <td><?php echo esc_html($entry['message'] ?? ''); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php
    }
}
