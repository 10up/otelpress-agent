<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\StalenessHandler;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\ReferenceCounterInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\StalenessHandlerFactoryInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\StalenessHandlerInterface;

final class ImmediateStalenessHandlerFactory implements StalenessHandlerFactoryInterface
{
    #[\Override]
    public function create(): ReferenceCounterInterface&StalenessHandlerInterface
    {
        return new ImmediateStalenessHandler();
    }
}
