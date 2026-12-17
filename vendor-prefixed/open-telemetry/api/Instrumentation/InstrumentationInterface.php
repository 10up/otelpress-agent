<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\API\Instrumentation;

use OPA\VendorPrefixed\OpenTelemetry\API\Metrics\MeterInterface;
use OPA\VendorPrefixed\OpenTelemetry\API\Metrics\MeterProviderInterface;
use OPA\VendorPrefixed\OpenTelemetry\API\Trace\TracerInterface;
use OPA\VendorPrefixed\OpenTelemetry\API\Trace\TracerProviderInterface;
use OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\ResponsePropagatorInterface;
use OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\TextMapPropagatorInterface;
use OPA\VendorPrefixed\Psr\Log\LoggerInterface;

interface InstrumentationInterface
{
    public function getName(): string;

    public function getVersion(): ?string;

    public function getSchemaUrl(): ?string;

    public function init(): bool;

    public function activate(): bool;

    public function setPropagator(TextMapPropagatorInterface $propagator): void;

    public function getPropagator(): TextMapPropagatorInterface;

    public function setTracerProvider(TracerProviderInterface $tracerProvider): void;

    public function getTracerProvider(): TracerProviderInterface;

    public function getTracer(): TracerInterface;

    public function setMeterProvider(MeterProviderInterface $meterProvider): void;

    public function getMeter(): MeterInterface;

    public function setLogger(LoggerInterface $logger): void;

    public function getLogger(): LoggerInterface;

    public function setResponsePropagator(ResponsePropagatorInterface $responsePropagator): void;

    public function getResponsePropagator(): ResponsePropagatorInterface;
}
