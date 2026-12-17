<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Trace;

use OPA\VendorPrefixed\OpenTelemetry\API\Trace as API;

interface ReadWriteSpanInterface extends API\SpanInterface, ReadableSpanInterface
{
}
