<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\Contrib\Otlp;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Export\Stream\StreamTransportFactory;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Logs\LogRecordExporterFactoryInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Logs\LogRecordExporterInterface;

class StdoutLogsExporterFactory implements LogRecordExporterFactoryInterface
{
    #[\Override]
    public function create(): LogRecordExporterInterface
    {
        $transport = (new StreamTransportFactory())->create('php://stdout', ContentTypes::NDJSON);

        return new LogsExporter($transport);
    }
}
