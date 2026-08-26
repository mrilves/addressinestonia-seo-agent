<?php

namespace AddressInEstoniaSEOAgent\Support;

final class ConnectorSnapshotRepository
{
    private const OPTION_KEY = 'aisea_connector_snapshots';
    private const MAX_SNAPSHOTS = 20;

    public function all(): array
    {
        $snapshots = Options::get_option(self::OPTION_KEY, []);

        return is_array($snapshots) ? $snapshots : [];
    }

    public function get(string $key): array
    {
        $snapshots = $this->all();

        return $snapshots[$key] ?? [];
    }

    public function save(string $key, array $snapshot): array
    {
        $snapshots = $this->all();

        if (!isset($snapshots[$key]) || !is_array($snapshots[$key])) {
            $snapshots[$key] = [];
        }

        $snapshot['key'] = $key;
        $snapshot['saved_at'] = gmdate('c');

        $snapshots[$key][] = $snapshot;
        $snapshots[$key] = array_slice($snapshots[$key], -self::MAX_SNAPSHOTS);

        Options::update_option(self::OPTION_KEY, $snapshots, false);
        (new EvidenceSummaryRepository())->record($key, $snapshot);

        return $snapshot;
    }

    public function latest(string $key): array
    {
        $snapshots = $this->get($key);
        if (empty($snapshots)) {
            return [];
        }

        $latest = end($snapshots);

        return is_array($latest) ? $latest : [];
    }

    public function summary(): array
    {
        $summary = [];

        foreach ($this->all() as $key => $entries) {
            $latest = [];
            if (is_array($entries) && !empty($entries)) {
                $latest = end($entries);
                $latest = is_array($latest) ? $latest : [];
            }

            $summary[] = [
                'key' => $key,
                'count' => is_array($entries) ? count($entries) : 0,
                'latest' => $latest,
            ];
        }

        return $summary;
    }
}
