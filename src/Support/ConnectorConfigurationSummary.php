<?php

namespace AddressInEstoniaSEOAgent\Support;

final class ConnectorConfigurationSummary
{
    private ConnectorSettingsRepository $settings;

    public function __construct(?ConnectorSettingsRepository $settings = null)
    {
        $this->settings = $settings ?: new ConnectorSettingsRepository();
    }

    public function build(): array
    {
        $connectors = $this->settings->public_summary();
        $rows = [];
        $enabled = 0;
        $tested = 0;
        $passed = 0;
        $warnings = 0;
        $failures = 0;
        $triage = [
            'critical' => 0,
            'review' => 0,
            'parked' => 0,
        ];

        foreach ($connectors as $connector) {
            $last_test = is_array($connector['last_test'] ?? null) ? $connector['last_test'] : [];
            $test_status = (string) ($last_test['status'] ?? 'not-tested');

            if (!empty($connector['enabled'])) {
                $enabled++;
            }

            if ('not-tested' !== $test_status) {
                $tested++;
            }

            if ('pass' === $test_status) {
                $passed++;
            } elseif ('warn' === $test_status || 'info' === $test_status) {
                $warnings++;
            } elseif ('fail' === $test_status) {
                $failures++;
            }

            $priority = $this->priority($connector, $test_status);
            $triage[$priority['bucket']]++;

            $rows[] = [
                'key' => (string) ($connector['key'] ?? ''),
                'label' => (string) ($connector['label'] ?? ''),
                'bucket' => (string) ($connector['bucket'] ?? ''),
                'phase' => (string) ($connector['phase'] ?? ''),
                'mode' => (string) ($connector['mode'] ?? ''),
                'enabled' => !empty($connector['enabled']),
                'state' => !empty($connector['enabled']) ? 'enabled' : 'disabled',
                'test_status' => $test_status,
                'last_test_at' => (string) ($last_test['tested_at'] ?? ''),
                'configured_field_count' => $this->configured_field_count($connector),
                'priority' => $priority['label'],
                'next_action' => $priority['action'],
            ];
        }

        return [
            'title' => 'Connector configuration summary',
            'status' => $this->status($connectors, $enabled),
            'mode' => 'local-configuration-only',
            'summary' => 'Shows local connector state and test metadata without returning credentials or calling external services.',
            'counts' => [
                'total' => count($rows),
                'enabled' => $enabled,
                'disabled' => count($rows) - $enabled,
                'tested' => $tested,
                'passed' => $passed,
                'warnings' => $warnings,
                'failures' => $failures,
            ],
            'triage' => [
                'critical' => $triage['critical'],
                'review' => $triage['review'],
                'parked' => $triage['parked'],
                'next_step' => $this->triage_next_step($rows),
            ],
            'ga4_setup_checklist' => [
                'confirm the GA4 property and administrator access',
                'enter the property ID, measurement ID, and confirmed property currency in WordPress settings',
                'enter OAuth values only in the protected WordPress settings fields; never paste them into chat or reports',
                'enable GA4 only after the fields are complete and the owner approves the connection',
                'enable opt-in funnel event tracking only after confirming the pricing, checkout, package, and contact selectors',
                'verify the five funnel events in GA4 Realtime / DebugView before relying on them for Phase 0',
                'run the explicit connector test and review the result',
                'refresh the read-only GA4 snapshot, then reconcile it against WooCommerce order evidence',
            ],
            'ga4_preflight' => $this->ga4_preflight(),
            'connectors' => $rows,
            'guardrails' => [
                'no credentials or secret values are returned',
                'no live API calls are made',
                'no connector settings are changed by this summary',
                'external connector tests remain explicit admin actions',
            ],
            'next_step' => 'Review the local configuration and test states before approving any live connector validation.',
        ];
    }

    private function configured_field_count(array $connector): int
    {
        $fields = $connector['fields'] ?? [];

        if (!is_array($fields)) {
            return 0;
        }

        return count(array_filter($fields, static function ($value): bool {
            return '' !== $value && null !== $value;
        }));
    }

    private function ga4_preflight(): array
    {
        $settings = $this->settings->get('ga4');
        $required = [
            'property_id',
            'measurement_id',
            'property_currency',
            'client_id',
            'client_secret',
            'refresh_token',
        ];
        $missing = [];
        foreach ($required as $field) {
            if (empty($settings[$field])) {
                $missing[] = $field;
            }
        }

        $last_test = is_array($settings['last_test'] ?? null) ? $settings['last_test'] : [];
        $test_status = (string) ($last_test['status'] ?? 'not-tested');
        $configured = empty($missing);
        $enabled = !empty($settings['enabled']);
        $ready = $enabled && $configured && 'pass' === $test_status;

        return [
            'status' => $ready ? 'ready-for-explicit-refresh' : ($configured ? 'needs-explicit-test' : 'incomplete'),
            'enabled' => $enabled,
            'configuration_complete' => $configured,
            'missing_fields' => $missing,
            'last_test_status' => $test_status,
            'last_test_at' => (string) ($last_test['tested_at'] ?? ''),
            'next_action' => $ready
                ? 'Refresh the read-only GA4 snapshot and review Task -1 reconciliation.'
                : ($configured
                    ? 'Run the explicit GA4 connector test; do not refresh until the test is reviewed.'
                    : 'Complete the listed settings in WordPress; no Google request has been attempted.'),
            'guardrails' => [
                'secret values are never returned',
                'configuration inspection does not call Google',
                'GA4 is never enabled automatically',
            ],
        ];
    }

    private function status(array $connectors, int $enabled): string
    {
        if (empty($connectors)) {
            return 'empty';
        }

        if (0 === $enabled) {
            return 'all-disabled';
        }

        return 'ready-for-settings-review';
    }

    private function priority(array $connector, string $test_status): array
    {
        $phase = (string) ($connector['phase'] ?? '');
        $enabled = !empty($connector['enabled']);
        $key = (string) ($connector['key'] ?? '');

        if (false === strpos($phase, 'Task -1') && false === strpos($phase, 'Phase 0')) {
            return [
                'bucket' => 'parked',
                'label' => 'parked',
                'action' => 'Park until the stated phase; no action is required for the current tracking gate.',
            ];
        }

        if ('ga4' === $key && (!$enabled || 'fail' === $test_status)) {
            return [
                'bucket' => 'critical',
                'label' => 'critical',
                'action' => 'Configure and explicitly test GA4 before Task -1 revenue reconciliation; do not enable automatically.',
            ];
        }

        if (!$enabled || 'fail' === $test_status) {
            return [
                'bucket' => 'review',
                'label' => 'review',
                'action' => 'Review the connector configuration and test result before relying on it for Phase 0.',
            ];
        }

        if ('warn' === $test_status || 'not-tested' === $test_status || 'info' === $test_status) {
            return [
                'bucket' => 'review',
                'label' => 'review',
                'action' => 'Resolve or document the warning before using this connector as tracking evidence.',
            ];
        }

        return [
            'bucket' => 'parked',
            'label' => 'clear',
            'action' => 'No immediate action; retain the recorded pass for the current phase.',
        ];
    }

    private function triage_next_step(array $rows): string
    {
        foreach ($rows as $row) {
            if ('critical' === ($row['priority'] ?? '')) {
                return (string) ($row['next_action'] ?? 'Resolve the critical connector first.');
            }
        }

        foreach ($rows as $row) {
            if ('review' === ($row['priority'] ?? '')) {
                return (string) ($row['next_action'] ?? 'Review the open connector warnings.');
            }
        }

        return 'No current Task -1 / Phase 0 connector action is flagged.';
    }
}
