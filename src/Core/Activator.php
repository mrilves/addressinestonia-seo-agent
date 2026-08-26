<?php

namespace AddressInEstoniaSEOAgent\Core;

use AddressInEstoniaSEOAgent\Support\Options;
use AddressInEstoniaSEOAgent\Support\ClarityHeadTag;

final class Activator
{
    public static function activate(): void
    {
        $defaults = [
            'reporting_window_days' => 7,
            'reporting_start_date' => '',
            'log_retention_days' => 30,
            'status' => 'parked-foundation',
            'automatic_refresh_enabled' => true,
            'clarity_head_enabled' => false,
            'clarity_project_id' => ClarityHeadTag::DEFAULT_PROJECT_ID,
        ];

        Options::update_settings(array_merge($defaults, Options::get_settings()));

        Options::update_version(AISEA_VERSION);
        Scheduler::schedule_events();
    }
}
