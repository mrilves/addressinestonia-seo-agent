<?php

namespace AddressInEstoniaSEOAgent\Contracts;

interface ReportingConnectorInterface extends ConnectorInterface
{
    public function supportsSnapshots(): bool;

    public function supportsRollups(): bool;
}
