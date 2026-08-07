<?php

namespace AddressInEstoniaSEOAgent\Contracts;

interface ConnectorInterface
{
    public function key(): string;

    public function label(): string;

    public function scope(): string;

    public function status(): string;
}
