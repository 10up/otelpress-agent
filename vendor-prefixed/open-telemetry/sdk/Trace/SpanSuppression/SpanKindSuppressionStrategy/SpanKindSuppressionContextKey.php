<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\SpanSuppression\SpanKindSuppressionStrategy;

use OPA\VendorPrefixed\OpenTelemetry\Context\ContextKeyInterface;

/**
 * @implements ContextKeyInterface<true>
 *
 * @internal
 */
enum SpanKindSuppressionContextKey implements ContextKeyInterface
{
    case Client;
    case Server;
    case Producer;
    case Consumer;
}
