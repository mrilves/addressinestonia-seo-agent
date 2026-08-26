<?php

namespace AddressInEstoniaSEOAgent\Connectors\Planned;

use AddressInEstoniaSEOAgent\Contracts\AttributionConnectorInterface;

final class SearchConsoleConnector extends AbstractPlannedConnector implements AttributionConnectorInterface
{
    public function key(): string
    {
        return 'search-console';
    }

    public function label(): string
    {
        return 'Google Search Console';
    }

    public function scope(): string
    {
        return 'attribution';
    }

    public function status(): string
    {
        return 'implemented-read-only';
    }

    public function supportsSourceMedium(): bool
    {
        return true;
    }

    public function supportsLandingPage(): bool
    {
        return true;
    }
}
