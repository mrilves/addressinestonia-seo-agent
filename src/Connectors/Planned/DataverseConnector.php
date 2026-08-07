<?php

namespace AddressInEstoniaSEOAgent\Connectors\Planned;

use AddressInEstoniaSEOAgent\Contracts\ReportingConnectorInterface;

final class DataverseConnector extends AbstractPlannedConnector implements ReportingConnectorInterface
{
    public function key(): string
    {
        return 'dataverse';
    }

    public function label(): string
    {
        return 'Dataverse';
    }

    public function scope(): string
    {
        return 'reporting';
    }

    public function supportsSnapshots(): bool
    {
        return true;
    }

    public function supportsRollups(): bool
    {
        return true;
    }
}
