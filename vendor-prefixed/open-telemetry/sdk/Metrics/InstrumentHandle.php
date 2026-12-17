<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics;

/**
 * @internal
 */
interface InstrumentHandle
{
    public function getHandle(): Instrument;
}
