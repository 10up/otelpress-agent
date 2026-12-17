<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\SpanExporter;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\SpanConverterInterface;

class NullSpanConverter implements SpanConverterInterface
{
    #[\Override]
    public function convert(iterable $spans): array
    {
        return [[]];
    }
}
