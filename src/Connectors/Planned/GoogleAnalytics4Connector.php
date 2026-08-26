<?php

namespace AddressInEstoniaSEOAgent\Connectors\Planned;

use AddressInEstoniaSEOAgent\Contracts\AnalyticsConnectorInterface;

final class GoogleAnalytics4Connector extends AbstractPlannedConnector implements AnalyticsConnectorInterface
{
    public function key(): string
    {
        return 'ga4';
    }

    public function label(): string
    {
        return 'Google Analytics 4';
    }

    public function scope(): string
    {
        return 'analytics';
    }

    public function status(): string
    {
        return 'implemented-read-only';
    }

    public function supportsEventTracking(): bool
    {
        return true;
    }
}
