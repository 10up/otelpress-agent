<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\SpanSuppression\SemanticConventionSuppressionStrategy;

use OPA\VendorPrefixed\OpenTelemetry\Context\ContextKeyInterface;

/**
 * @implements ContextKeyInterface<array<string, true>>
 *
 * @internal
 */
enum SemanticConventionSuppressionContextKey implements ContextKeyInterface
{
    case Internal;
    case Client;
    case Server;
    case Producer;
    case Consumer;
}
