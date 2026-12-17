<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\Contrib\Otlp;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Export\Stream\StreamTransportFactory;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\SpanExporter\SpanExporterFactoryInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\SpanExporterInterface;

class StdoutSpanExporterFactory implements SpanExporterFactoryInterface
{
    #[\Override]
    public function create(): SpanExporterInterface
    {
        $transport = (new StreamTransportFactory())->create('php://stdout', ContentTypes::NDJSON);

        return new SpanExporter($transport);
    }
}
