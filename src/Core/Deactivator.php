<?php

namespace AddressInEstoniaSEOAgent\Core;

final class Deactivator
{
    public static function deactivate(): void
    {
        Scheduler::unschedule_events();
    }
}
