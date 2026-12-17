<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Trace;

use OPA\VendorPrefixed\OpenTelemetry\API\Trace as API;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Attribute\AttributesInterface;

final class Link implements LinkInterface
{
    public function __construct(
        private readonly API\SpanContextInterface $context,
        private readonly AttributesInterface $attributes,
    ) {
    }

    #[\Override]
    public function getSpanContext(): API\SpanContextInterface
    {
        return $this->context;
    }

    #[\Override]
    public function getAttributes(): AttributesInterface
    {
        return $this->attributes;
    }
}
