<?php

namespace AddressInEstoniaSEOAgent\Contracts;

interface AnalyticsConnectorInterface extends ConnectorInterface
{
    public function supportsEventTracking(): bool;
}
