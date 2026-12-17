<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\InstrumentationScope\Configurable;

interface MeterProviderInterface extends \OPA\VendorPrefixed\OpenTelemetry\API\Metrics\MeterProviderInterface, Configurable
{
    public function shutdown(): bool;

    public function forceFlush(): bool;
}
