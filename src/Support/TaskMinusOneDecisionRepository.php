<?php

namespace AddressInEstoniaSEOAgent\Support;

final class TaskMinusOneDecisionRepository
{
    private const OPTION_KEY = 'aisea_task_minus_one_decisions';
    private const MAX_DECISIONS = 30;

    public function all(): array
    {
        $decisions = Options::get_option(self::OPTION_KEY, []);

        return is_array($decisions) ? $decisions : [];
    }

    public function latest(): array
    {
        $decisions = $this->all();
        if (empty($decisions)) {
            return [];
        }

        $latest = end($decisions);

        return is_array($latest) ? $latest : [];
    }

    public function save(array $decision): array
    {
        $decisions = $this->all();
        $decision['saved_at'] = gmdate('c');
        $decisions[] = $decision;
        $decisions = array_slice($decisions, -self::MAX_DECISIONS);
        Options::update_option(self::OPTION_KEY, $decisions, false);

        return $decision;
    }

    public function history_rows(): array
    {
        $rows = [];
        foreach (array_reverse($this->all()) as $decision) {
            if (!is_array($decision)) {
                continue;
            }

            $rows[] = [
                'decision' => (string) ($decision['decision'] ?? ''),
                'saved_at' => (string) ($decision['saved_at'] ?? ''),
                'threshold_result' => (string) ($decision['threshold_result'] ?? ''),
                'match_percentage' => $decision['match_percentage'] ?? null,
                'reviewer_id' => (int) ($decision['reviewer_id'] ?? 0),
                'guardrail_status' => (string) ($decision['guardrail_status'] ?? ''),
            ];
        }

        return $rows;
    }
}
