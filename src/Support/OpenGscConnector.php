<?php

namespace AddressInEstoniaSEOAgent\Support;

final class OpenGscConnector
{
    private OpenGscDataMapper $mapper;
    private ConnectorSnapshotRepository $snapshots;
    private Ga4RequestAdapter $ga4_adapter;
    private SearchConsoleRequestAdapter $search_console_adapter;

    public function __construct(OpenGscDataMapper $mapper, ConnectorSnapshotRepository $snapshots, ?Ga4RequestAdapter $ga4_adapter = null, ?SearchConsoleRequestAdapter $search_console_adapter = null)
    {
        $this->mapper = $mapper;
        $this->snapshots = $snapshots;
        $this->ga4_adapter = $ga4_adapter ?: new Ga4RequestAdapter();
        $this->search_console_adapter = $search_console_adapter ?: new SearchConsoleRequestAdapter();
    }

    public function build_snapshot(string $label = 'OpenGSC local snapshot'): array
    {
        $mapped = $this->mapper->map_snapshot($label);
        $mapped['connector'] = 'opengsc';
        $mapped['mode'] = 'local-read-only';
        $mapped['collection_state'] = 'scaffold';
        $mapped['guardrails'] = [
            'no live API calls',
            'no token exchange',
            'no write paths',
            'no publishing automation',
        ];
        $mapped['adapters'] = [
            'ga4' => $this->ga4_adapter->build(),
            'search_console' => $this->search_console_adapter->build(),
        ];

        return $mapped;
    }

    public function refresh_snapshot(string $label = 'OpenGSC local snapshot'): array
    {
        $snapshot = $this->build_snapshot($label);

        return $this->snapshots->save('opengsc', $snapshot);
    }

    public function latest_snapshot(): array
    {
        return $this->snapshots->latest('opengsc');
    }

    public function summary(): array
    {
        $latest = $this->latest_snapshot();

        return [
            'key' => 'opengsc',
            'label' => 'OpenGSC',
            'mode' => 'local-read-only',
            'snapshot_count' => count($this->snapshots->get('opengsc')),
            'latest' => $latest,
            'adapters' => [
                'ga4' => $this->ga4_adapter->build(),
                'search_console' => $this->search_console_adapter->build(),
            ],
            'status' => empty($latest) ? 'empty' : 'ready',
        ];
    }
}
