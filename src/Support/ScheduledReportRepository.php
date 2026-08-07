<?php

namespace AddressInEstoniaSEOAgent\Support;

final class ScheduledReportRepository
{
    private const OPTION_KEY = 'aisea_scheduled_reports';
    private const MAX_REPORTS = 20;

    public function all(): array
    {
        $reports = Options::get_option(self::OPTION_KEY, []);

        return is_array($reports) ? $reports : [];
    }

    public function latest(): array
    {
        $reports = $this->all();
        if (empty($reports)) {
            return [];
        }

        $latest = end($reports);

        return is_array($latest) ? $latest : [];
    }

    public function history_rows(): array
    {
        $reports = array_reverse($this->all());
        $rows = [];

        foreach ($reports as $report) {
            if (!is_array($report)) {
                continue;
            }

            $rows[] = [
                'saved_at' => (string) ($report['saved_at'] ?? ''),
                'title' => (string) ($report['title'] ?? ''),
                'status' => (string) ($report['status'] ?? ''),
                'window' => (string) ($report['window'] ?? ''),
                'summary' => (string) ($report['summary'] ?? ''),
            ];
        }

        return $rows;
    }

    public function export_markdown(): string
    {
        $rows = $this->history_rows();
        if (empty($rows)) {
            return "No scheduled reports have been generated yet.\n";
        }

        $lines = [];
        $lines[] = '# Scheduled Local Report History';
        $lines[] = '';

        foreach ($rows as $row) {
            $lines[] = '## ' . $row['title'];
            $lines[] = '- Saved at: ' . $row['saved_at'];
            $lines[] = '- Status: ' . $row['status'];
            $lines[] = '- Window: ' . $row['window'];
            $lines[] = '- Summary: ' . $row['summary'];
            $lines[] = '';
        }

        return implode("\n", $lines);
    }

    public function save(array $report): array
    {
        $reports = $this->all();
        $report['saved_at'] = gmdate('c');
        $reports[] = $report;
        $reports = array_slice($reports, -self::MAX_REPORTS);

        Options::update_option(self::OPTION_KEY, $reports, false);

        return $report;
    }
}
