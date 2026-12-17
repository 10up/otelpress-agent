<?php

declare(strict_types=1);
\OPA\VendorPrefixed\OpenTelemetry\SDK\Registry::registerSpanExporterFactory('otlp', \OPA\VendorPrefixed\OpenTelemetry\Contrib\Otlp\SpanExporterFactory::class);
\OPA\VendorPrefixed\OpenTelemetry\SDK\Registry::registerSpanExporterFactory('otlp/stdout', \OPA\VendorPrefixed\OpenTelemetry\Contrib\Otlp\StdoutSpanExporterFactory::class);

\OPA\VendorPrefixed\OpenTelemetry\SDK\Registry::registerMetricExporterFactory('otlp', \OPA\VendorPrefixed\OpenTelemetry\Contrib\Otlp\MetricExporterFactory::class);
\OPA\VendorPrefixed\OpenTelemetry\SDK\Registry::registerMetricExporterFactory('otlp/stdout', \OPA\VendorPrefixed\OpenTelemetry\Contrib\Otlp\StdoutMetricExporterFactory::class);

\OPA\VendorPrefixed\OpenTelemetry\SDK\Registry::registerTransportFactory('http', \OPA\VendorPrefixed\OpenTelemetry\Contrib\Otlp\OtlpHttpTransportFactory::class);

\OPA\VendorPrefixed\OpenTelemetry\SDK\Registry::registerLogRecordExporterFactory('otlp', \OPA\VendorPrefixed\OpenTelemetry\Contrib\Otlp\LogsExporterFactory::class);
\OPA\VendorPrefixed\OpenTelemetry\SDK\Registry::registerLogRecordExporterFactory('otlp/stdout', \OPA\VendorPrefixed\OpenTelemetry\Contrib\Otlp\StdoutLogsExporterFactory::class);
