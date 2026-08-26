<?php

namespace AddressInEstoniaSEOAgent\Support;

use AddressInEstoniaSEOAgent\Core\Logger;

final class TrackingHealthReport
{
    private Logger $logger;
    private Health $health;
    private TaskMinusOneChecklist $checklist;
    private ConnectorRegistry $connectors;
    private PhaseZeroReadiness $phase_zero_readiness;

    public function __construct(Logger $logger, Health $health, TaskMinusOneChecklist $checklist, ConnectorRegistry $connectors)
    {
        $this->logger = $logger;
        $this->health = $health;
        $this->checklist = $checklist;
        $this->connectors = $connectors;
        $this->phase_zero_readiness = new PhaseZeroReadiness();
    }

    public function build(): array
    {
        $snapshot = $this->health->snapshot();
        $connector_rows = $this->connectors->as_array();
        $logs = $this->logger->get_entries();

        $phase_zero_readiness = $this->phase_zero_readiness->build();

        return [
            'title' => 'Tracking Health Report',
            'status' => $this->health->status_label(),
            'window' => 'Saved read-only evidence and local system state',
            'summary' => 'System health is calculated from saved connector evidence, automatic update state, and the recorded human phase decisions. Opening this page does not refresh a connector.',
            'gate' => !empty($phase_zero_readiness['phase_0_allowed']) ? 'Task -1 baseline approved' : 'Task -1 evidence requires attention',
            'snapshot' => $snapshot,
            'connectors' => $connector_rows,
            'log_count' => count($logs),
            'recent_logs' => array_slice(array_reverse($logs), 0, 10),
            'checklist_sections' => $this->checklist->sections(),
            'phase_zero_readiness' => $phase_zero_readiness,
            'next_step' => !empty($phase_zero_readiness['phase_0_allowed'])
                ? 'Monitor the automatic evidence pipeline and review the Top 3 Growth Actions.'
                : 'Resolve the failed evidence checks and retain the human approval boundary.',
        ];
    }
}
