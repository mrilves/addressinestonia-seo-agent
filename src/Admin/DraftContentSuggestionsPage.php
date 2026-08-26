<?php

namespace AddressInEstoniaSEOAgent\Admin;

use AddressInEstoniaSEOAgent\Core\Logger;
use AddressInEstoniaSEOAgent\Support\DraftContentSuggestions;

final class DraftContentSuggestionsPage
{
    private Logger $logger;
    private DraftContentSuggestions $suggestions;

    public function __construct(Logger $logger)
    {
        $this->logger = $logger;
        $this->suggestions = new DraftContentSuggestions();
    }

    public function render(): void
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'addressinestonia-seo-agent'));
        }

        $this->logger->log('Draft-only content suggestions viewed.');
        $report = $this->suggestions->build();
        ?>
        <div class="wrap aisea-wrap">
            <div class="aisea-page-header"><div><p class="aisea-eyebrow">Preparation only</p><h1>Draft briefs</h1><p class="aisea-lead">Structured implementation briefs derived from current growth actions. Nothing is written to WordPress.</p></div><a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aisea-dashboard')); ?>">← Overview</a></div>
            <div class="aisea-card">
                <p><span class="aisea-badge aisea-badge-neutral"><?php echo esc_html($report['status']); ?></span> <span class="aisea-badge aisea-badge-<?php echo 'evidence-backed' === ($report['evidence_mode'] ?? '') ? 'good' : 'warning'; ?>"><?php echo esc_html($report['evidence_mode']); ?></span></p>
                <p class="aisea-muted"><?php echo esc_html($report['summary']); ?></p>
            </div>

            <?php foreach (($report['suggestions'] ?? []) as $suggestion): ?>
                <div class="aisea-card">
                    <h2>#<?php echo esc_html((string) ($suggestion['rank'] ?? '')); ?> <?php echo esc_html((string) ($suggestion['type'] ?? 'draft brief')); ?></h2>
                    <table class="aisea-table">
                        <tbody>
                        <tr><th>Priority</th><td><?php echo esc_html((string) ($suggestion['priority_score'] ?? '')); ?> / <?php echo esc_html((string) ($suggestion['priority'] ?? '')); ?></td></tr>
                        <tr><th>Target page</th><td><?php echo esc_html((string) ($suggestion['target_page'] ?? '')); ?></td></tr>
                        <tr><th>Target query</th><td><?php echo esc_html((string) ($suggestion['target_keyword_query'] ?? '')); ?></td></tr>
                        <tr><th>Reason</th><td><?php echo esc_html((string) ($suggestion['reason'] ?? '')); ?></td></tr>
                        <tr><th>Expected impact</th><td><?php echo esc_html((string) ($suggestion['expected_impact'] ?? '')); ?></td></tr>
                        <tr><th>Effort</th><td><?php echo esc_html((string) ($suggestion['effort'] ?? '')); ?></td></tr>
                        <tr><th>Evidence</th><td><?php echo esc_html((string) ($suggestion['evidence'] ?? '')); ?></td></tr>
                        <tr><th>Draft scope</th><td><?php echo esc_html((string) ($suggestion['draft_scope'] ?? '')); ?></td></tr>
                        <tr><th>Legal warning</th><td><?php echo esc_html((string) ($suggestion['legal_risk_warning'] ?? '')); ?></td></tr>
                        <tr><th>Approval</th><td><?php echo esc_html((string) ($suggestion['approval_status'] ?? '')); ?></td></tr>
                        </tbody>
                    </table>
                    <h3>Review blocks</h3>
                    <ul>
                    <?php foreach (($suggestion['review_blocks'] ?? []) as $block): ?>
                        <li><?php echo esc_html((string) $block); ?></li>
                    <?php endforeach; ?>
                    </ul>
                    <p class="aisea-muted"><strong>Next:</strong> <?php echo esc_html((string) ($suggestion['suggested_next_step'] ?? '')); ?></p>
                    <p class="aisea-muted"><strong>Publishing:</strong> <?php echo esc_html((string) ($suggestion['publishing'] ?? 'manual only')); ?></p>
                </div>
            <?php endforeach; ?>

            <div class="aisea-card">
                <h2>Guardrails</h2>
                <ul>
                <?php foreach (($report['guardrails'] ?? []) as $guardrail): ?>
                    <li><?php echo esc_html((string) $guardrail); ?></li>
                <?php endforeach; ?>
                </ul>
                <p class="aisea-muted"><strong>Next step:</strong> <?php echo esc_html($report['next_step']); ?></p>
            </div>
        </div>
        <?php
    }
}
