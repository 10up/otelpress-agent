<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics;

use OPA\VendorPrefixed\OpenTelemetry\API\Metrics\GaugeInterface;

/**
 * @internal
 */
final class Gauge implements GaugeInterface, InstrumentHandle
{
    use SynchronousInstrumentTrait { write as record; }
}
