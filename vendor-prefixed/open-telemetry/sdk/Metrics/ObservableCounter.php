<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics;

use OPA\VendorPrefixed\OpenTelemetry\API\Metrics\ObservableCounterInterface;

/**
 * @internal
 */
final class ObservableCounter implements ObservableCounterInterface, InstrumentHandle
{
    use ObservableInstrumentTrait;
}
