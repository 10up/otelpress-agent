<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics;

use OPA\VendorPrefixed\OpenTelemetry\API\Metrics\UpDownCounterInterface;

/**
 * @internal
 */
final class UpDownCounter implements UpDownCounterInterface, InstrumentHandle
{
    use SynchronousInstrumentTrait { write as add; }
}
