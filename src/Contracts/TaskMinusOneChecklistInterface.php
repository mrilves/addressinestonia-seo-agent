<?php

namespace AddressInEstoniaSEOAgent\Contracts;

interface TaskMinusOneChecklistInterface
{
    public function sections(): array;

    public function passThreshold(): string;

    public function fallbackRule(): string;
}
