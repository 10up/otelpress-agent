<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\SpanExporter;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\Behavior\SpanExporterDecoratorTrait;

abstract class AbstractDecorator
{
    use SpanExporterDecoratorTrait;
}
