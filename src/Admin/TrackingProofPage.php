<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\ConnectorRegistry;
use AddressInEstoniaSEOAgent\Support\TaskMinusOneChecklist;

final class TrackingProofPage
{
    private Logger $logger;
    private TaskMinusOneChecklist $checklist;
    private ConnectorRegistry $connectors;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
        $this->checklist = new TaskMinusOneChecklist();
        $this->connectors = new ConnectorRegistry();
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        $this->logger->log('Task -1 tracking proof screen viewed.');
        $sections = $this->checklist->sections();
        $connectors = $this->connectors->as_array();
        ?>
        <div class="wrap aisea-wrap">
            <h1>Task -1 Tracking Proof</h1>

            <div class="aisea-card">
                <p><strong>Decision gate:</strong> This screen is for manual verification only. It does not connect any live services.</p>
                <p class="aisea-muted"><?php echo esc_html($this->checklist->passThreshold()); ?></p>
                <p class="aisea-muted"><?php echo esc_html($this->checklist->fallbackRule()); ?></p>
            </div>

            <div class="aisea-grid">
                <?php foreach ($connectors as $connector): ?>
                    <div class="aisea-card">
                        <h2><?php echo esc_html($connector['label']); ?></h2>
                        <p><strong><?php echo esc_html(strtoupper($connector['status'])); ?></strong></p>
                        <p class="aisea-muted"><?php echo esc_html($connector['scope']); ?></p>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php foreach ($sections as $section): ?>
                <div class="aisea-card">
                    <h2><?php echo esc_html($section['title']); ?></h2>
                    <?php if (!empty($section['note'])): ?>
                        <p class="aisea-muted"><?php echo esc_html($section['note']); ?></p>
                    <?php endif; ?>
                    <ul>
                        <?php foreach ($section['items'] as $item): ?>
                            <li><?php echo esc_html($item); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endforeach; ?>

            <div class="aisea-card">
                <h2>Final decision format</h2>
                <p><code>Task -1 decision: GO</code> or <code>Task -1 decision: NO-GO</code></p>
                <ul>
                    <li>decision date</li>
                    <li>reviewed window</li>
                    <li>GA4 purchase coverage percentage</li>
                    <li>WooCommerce paid order count</li>
                    <li>WooCommerce payment-method breakdown, when relevant</li>
                    <li>fallback metric status, if used</li>
                    <li>key risks</li>
                    <li>next action</li>
                </ul>
            </div>
        </div>
        <?php
    }
}
