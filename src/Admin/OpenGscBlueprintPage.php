<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\OpenGscBlueprint;

final class OpenGscBlueprintPage
{
    private Logger $logger;
    private OpenGscBlueprint $blueprint;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
        $this->blueprint = new OpenGscBlueprint();
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        $this->logger->log('OpenGSC blueprint screen viewed.');
        $report = $this->blueprint->build();
        ?>
        <div class="wrap aisea-wrap">
            <h1><?php echo esc_html($report['title']); ?></h1>

            <div class="aisea-card">
                <p><strong>Status:</strong> <?php echo esc_html($report['status']); ?></p>
                <p class="aisea-muted"><?php echo esc_html($report['summary']); ?></p>
                <p class="aisea-muted"><?php echo esc_html($report['gate']); ?></p>
            </div>

            <div class="aisea-grid">
                <div class="aisea-card">
                    <h2>Auth profile</h2>
                    <p><strong><?php echo esc_html($report['auth']['provider']); ?></strong></p>
                    <p class="aisea-muted"><?php echo esc_html($report['auth']['mode']); ?></p>
                    <h3>Required fields</h3>
                    <ul>
                        <?php foreach ($report['auth']['required_fields'] as $field): ?>
                            <li><?php echo esc_html($field); ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>

                <div class="aisea-card">
                    <h2>Collection plan</h2>
                    <p><strong><?php echo esc_html($report['collection']['cadence']); ?></strong></p>
                    <p class="aisea-muted"><?php echo esc_html($report['collection']['freshness_rule']); ?></p>
                    <p class="aisea-muted"><?php echo esc_html($report['collection']['reconciliation_window']); ?></p>
                </div>
            </div>

            <div class="aisea-card">
                <h2>Source catalog</h2>
                <table class="aisea-table">
                    <thead>
                    <tr>
                        <th>Source</th>
                        <th>Role</th>
                        <th>Priority</th>
                        <th>Signals</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($report['sources'] as $source): ?>
                        <tr>
                            <td><?php echo esc_html($source['label']); ?></td>
                            <td><?php echo esc_html($source['role']); ?></td>
                            <td><?php echo esc_html($source['priority']); ?></td>
                            <td><?php echo esc_html(implode(', ', $source['signals'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="aisea-card">
                <h2>Chart catalog</h2>
                <table class="aisea-table">
                    <thead>
                    <tr>
                        <th>Chart</th>
                        <th>Source</th>
                        <th>Metrics</th>
                        <th>Purpose</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($report['charts'] as $chart): ?>
                        <tr>
                            <td><?php echo esc_html($chart['label']); ?></td>
                            <td><?php echo esc_html($chart['source']); ?></td>
                            <td><?php echo esc_html(implode(', ', $chart['metrics'])); ?></td>
                            <td><?php echo esc_html($chart['purpose']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="aisea-card">
                <h2>Storage plan</h2>
                <p class="aisea-muted"><?php echo esc_html($report['storage']['model']); ?></p>
                <ul>
                    <?php foreach ($report['storage']['entities'] as $entity): ?>
                        <li><?php echo esc_html($entity); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="aisea-card">
                <h2>Guardrails</h2>
                <ul>
                    <?php foreach ($report['guardrails'] as $guardrail): ?>
                        <li><?php echo esc_html($guardrail); ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>

            <div class="aisea-card">
                <h2>Next step</h2>
                <p class="aisea-muted"><?php echo esc_html($report['next_step']); ?></p>
            </div>
        </div>
        <?php
    }
}
