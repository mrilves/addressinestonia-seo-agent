<?php

namespace AddressInEstoniaSEOAgent\Core;

use AddressInEstoniaSEOAgent\Support\Options;

final class Activator
{
    public static function activate(): void
    {
        Options::update_settings([
            'reporting_window_days' => 7,
            'log_retention_days' => 30,
            'status' => 'parked-foundation',
        ]);

        Options::update_version(AISEA_VERSION);
        Scheduler::schedule_events();
    }
}
