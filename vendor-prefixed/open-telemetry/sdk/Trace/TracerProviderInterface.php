<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Trace;

use OPA\VendorPrefixed\OpenTelemetry\API\Trace as API;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Future\CancellationInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\InstrumentationScope\Configurable;

interface TracerProviderInterface extends API\TracerProviderInterface, Configurable
{
    public function forceFlush(?CancellationInterface $cancellation = null): bool;

    public function shutdown(?CancellationInterface $cancellation = null): bool;
}
