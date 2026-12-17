<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Logs\Exporter;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Logs\LogRecordExporterFactoryInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Logs\LogRecordExporterInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Registry;

class ConsoleExporterFactory implements LogRecordExporterFactoryInterface
{
    #[\Override]
    public function create(): LogRecordExporterInterface
    {
        $transport = Registry::transportFactory('stream')->create('php://stdout', 'application/json');

        return new ConsoleExporter($transport);
    }
}
