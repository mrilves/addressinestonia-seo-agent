<?php

namespace AddressInEstoniaSEOAgent\Support;

/**
 * Resolve the shared WooCommerce/GA4 reporting window.
 *
 * A fixed UTC start date is an explicit diagnostic baseline. When it is
 * empty, the existing rolling-day default remains in effect.
 */
final class ReportingWindow
{
    public static function current(int $fallback_days = 7): array
    {
        $settings = Options::get_settings();
        $days = max(1, min(31, absint($settings['reporting_window_days'] ?? $fallback_days)));
        $today = gmdate('Y-m-d');
        $start_date = self::valid_date((string) ($settings['reporting_start_date'] ?? ''));

        if ('' === $start_date || $start_date > $today) {
            $start_date = '';
        }

        return [
            'days' => $days,
            'start_date' => $start_date,
            'end_date' => $today,
            'is_fixed' => '' !== $start_date,
            'rule' => '' !== $start_date
                ? 'fixed start date ' . $start_date . ' through ' . $today . ' (UTC)'
                : 'rolling ' . $days . '-day reconciliation window',
        ];
    }

    public static function label(): string
    {
        return (string) (self::current()['rule'] ?? 'rolling 7-day reconciliation window');
    }

    private static function valid_date(string $value): string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? $value : '';
    }
}
