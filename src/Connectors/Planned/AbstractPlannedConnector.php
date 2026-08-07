<?php

namespace AddressInEstoniaSEOAgent\Connectors\Planned;

use AddressInEstoniaSEOAgent\Contracts\ConnectorInterface;

abstract class AbstractPlannedConnector implements ConnectorInterface
{
    public function status(): string
    {
        return 'planned';
    }
}
