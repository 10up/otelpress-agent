<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Logs;

use OPA\VendorPrefixed\OpenTelemetry\API\Logs as API;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\InstrumentationScope\Configurable;

interface LoggerProviderInterface extends API\LoggerProviderInterface, Configurable
{
    public function shutdown(): bool;
    public function forceFlush(): bool;
}
