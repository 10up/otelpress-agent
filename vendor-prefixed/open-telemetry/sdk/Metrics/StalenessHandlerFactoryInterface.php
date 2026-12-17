<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics;

interface StalenessHandlerFactoryInterface
{
    public function create(): StalenessHandlerInterface&ReferenceCounterInterface;
}
