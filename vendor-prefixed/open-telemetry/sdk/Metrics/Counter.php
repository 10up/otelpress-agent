<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics;

use OPA\VendorPrefixed\OpenTelemetry\API\Metrics\CounterInterface;

/**
 * @internal
 */
final class Counter implements CounterInterface, InstrumentHandle
{
    use SynchronousInstrumentTrait { write as add; }
}
