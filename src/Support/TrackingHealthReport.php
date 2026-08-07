<?php

namespace AddressInEstoniaSEOAgent\Support;

use AddressInEstoniaSEOAgent\Core\Logger;

final class TrackingHealthReport
{
    private Logger $logger;
    private Health $health;
    private TaskMinusOneChecklist $checklist;
    private ConnectorRegistry $connectors;

    public function __construct(Logger $logger, Health $health, TaskMinusOneChecklist $checklist, ConnectorRegistry $connectors)
    {
        $this->logger = $logger;
        $this->health = $health;
        $this->checklist = $checklist;
        $this->connectors = $connectors;
    }

    public function build(): array
    {
        $snapshot = $this->health->snapshot();
        $connector_rows = $this->connectors->as_array();
        $logs = $this->logger->get_entries();

        return [
            'title' => 'Tracking Health Report',
            'status' => 'DRAFT',
            'window' => 'Local state only',
            'summary' => 'This is a reporting shell. It does not pull live metrics and cannot validate revenue tracking by itself.',
            'gate' => 'Task -1 remains the first future validation gate.',
            'snapshot' => $snapshot,
            'connectors' => $connector_rows,
            'log_count' => count($logs),
            'recent_logs' => array_slice(array_reverse($logs), 0, 10),
            'checklist_sections' => $this->checklist->sections(),
            'next_step' => 'Populate Task -1 evidence before moving to Phase 0 analytics cleanup.',
        ];
    }
}
