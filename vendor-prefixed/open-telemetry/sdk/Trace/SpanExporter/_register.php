<?php

declare(strict_types=1);
\OPA\VendorPrefixed\OpenTelemetry\SDK\Registry::registerSpanExporterFactory('console', \OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\SpanExporter\ConsoleSpanExporterFactory::class);
\OPA\VendorPrefixed\OpenTelemetry\SDK\Registry::registerSpanExporterFactory('memory', \OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\SpanExporter\InMemorySpanExporterFactory::class);

\OPA\VendorPrefixed\OpenTelemetry\SDK\Registry::registerTransportFactory('stream', \OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Export\Stream\StreamTransportFactory::class);
