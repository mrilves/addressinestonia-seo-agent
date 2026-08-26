<?php

namespace AddressInEstoniaSEOAgent\Connectors\Planned;

use AddressInEstoniaSEOAgent\Contracts\AnalyticsConnectorInterface;

final class ClarityConnector extends AbstractPlannedConnector implements AnalyticsConnectorInterface
{
    public function key(): string
    {
        return 'clarity';
    }

    public function label(): string
    {
        return 'Microsoft Clarity';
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
        return false;
    }
}
