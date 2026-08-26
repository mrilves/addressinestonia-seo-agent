<?php

namespace AddressInEstoniaSEOAgent\Support;

final class Health
{
    public function snapshot(): array
    {
        $dashboard = (new DashboardSummary())->build();
        $checks = [];
        foreach ((array) ($dashboard['sources'] ?? []) as $source) {
            $checks[] = [
                'label' => (string) ($source['label'] ?? ''),
                'state' => strtoupper((string) ($source['state_label'] ?? 'unknown')),
                'detail' => empty($source['captured_at'])
                    ? 'No saved snapshot; scheduled ' . (string) ($source['schedule'] ?? '') . '.'
                    : 'Last captured ' . (string) $source['captured_at'] . '; scheduled ' . (string) ($source['schedule'] ?? '') . '.',
            ];
        }

        $snapshot = [
            'status_label' => (string) ($dashboard['phase']['label'] ?? 'Task -1 evidence gate'),
            'status_detail' => (string) ($dashboard['overall']['detail'] ?? ''),
            'checks' => $checks,
            'automatic_refresh' => (array) ($dashboard['automatic_refresh'] ?? []),
            'captured_at' => gmdate('c'),
        ];

        Options::update_option(Options::LAST_HEALTH_KEY, $snapshot, false);

        return $snapshot;
    }

    public function status_label(): string
    {
        $phase_zero = (new PhaseZeroDecisionRepository())->latest();
        if (
            'COMPLETE' === strtoupper((string) ($phase_zero['decision'] ?? ''))
            && 'passed' === (string) ($phase_zero['guardrail_status'] ?? '')
        ) {
            return 'Phase 1 active';
        }

        $task = (new TaskMinusOneDecisionRepository())->latest();
        if (
            'GO' === strtoupper((string) ($task['decision'] ?? ''))
            && 'passed' === (string) ($task['guardrail_status'] ?? '')
        ) {
            return 'Phase 0 active';
        }

        return 'Task -1 evidence gate';
    }
}
