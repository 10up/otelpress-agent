<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\API\Instrumentation\AutoInstrumentation;

use OPA\VendorPrefixed\OpenTelemetry\API\Logs\LoggerProviderInterface;
use OPA\VendorPrefixed\OpenTelemetry\API\Logs\NoopLoggerProvider;
use OPA\VendorPrefixed\OpenTelemetry\API\Metrics\MeterProviderInterface;
use OPA\VendorPrefixed\OpenTelemetry\API\Metrics\Noop\NoopMeterProvider;
use OPA\VendorPrefixed\OpenTelemetry\API\Trace\NoopTracerProvider;
use OPA\VendorPrefixed\OpenTelemetry\API\Trace\TracerProviderInterface;
use OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\NoopResponsePropagator;
use OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\NoopTextMapPropagator;
use OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\ResponsePropagatorInterface;
use OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\TextMapPropagatorInterface;

/**
 * Context used for component creation.
 */
final class Context
{
    public function __construct(
        public readonly TracerProviderInterface $tracerProvider = new NoopTracerProvider(),
        public readonly MeterProviderInterface $meterProvider = new NoopMeterProvider(),
        public readonly LoggerProviderInterface $loggerProvider = new NoopLoggerProvider(),
        public readonly TextMapPropagatorInterface $propagator = new NoopTextMapPropagator(),
        public readonly ResponsePropagatorInterface $responsePropagator = new NoopResponsePropagator(),
    ) {
    }
}
