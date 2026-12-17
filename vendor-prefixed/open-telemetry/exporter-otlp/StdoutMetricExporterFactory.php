<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\Contrib\Otlp;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Export\Stream\StreamTransportFactory;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricExporterFactoryInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MetricExporterInterface;

class StdoutMetricExporterFactory implements MetricExporterFactoryInterface
{
    #[\Override]
    public function create(): MetricExporterInterface
    {
        $transport = (new StreamTransportFactory())->create('php://stdout', ContentTypes::NDJSON);

        return new MetricExporter($transport);
    }
}
