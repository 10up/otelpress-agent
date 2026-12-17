<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\API\Metrics\Noop;

use OPA\VendorPrefixed\OpenTelemetry\API\Metrics\MeterInterface;
use OPA\VendorPrefixed\OpenTelemetry\API\Metrics\MeterProviderInterface;

final class NoopMeterProvider implements MeterProviderInterface
{
    #[\Override]
    public function getMeter(
        string $name,
        ?string $version = null,
        ?string $schemaUrl = null,
        iterable $attributes = [],
    ): MeterInterface {
        return new NoopMeter();
    }
}
