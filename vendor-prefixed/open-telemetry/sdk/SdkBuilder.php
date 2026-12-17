<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK;

use OPA\VendorPrefixed\OpenTelemetry\API\Instrumentation\Configurator;
use OPA\VendorPrefixed\OpenTelemetry\API\Logs\EventLoggerProviderInterface;
use OPA\VendorPrefixed\OpenTelemetry\API\Logs\NoopEventLoggerProvider;
use OPA\VendorPrefixed\OpenTelemetry\Context\Context;
use OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\NoopResponsePropagator;
use OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\NoopTextMapPropagator;
use OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\ResponsePropagatorInterface;
use OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\TextMapPropagatorInterface;
use OPA\VendorPrefixed\OpenTelemetry\Context\ScopeInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Util\ShutdownHandler;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Logs\LoggerProviderInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Logs\NoopLoggerProvider;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\MeterProviderInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\NoopMeterProvider;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\NoopTracerProvider;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\TracerProviderInterface;

class SdkBuilder
{
    private ?TracerProviderInterface $tracerProvider = null;
    private ?MeterProviderInterface $meterProvider = null;
    private ?LoggerProviderInterface $loggerProvider = null;
    private ?EventLoggerProviderInterface $eventLoggerProvider = null;
    private ?TextMapPropagatorInterface $propagator = null;
    private ?ResponsePropagatorInterface $responsePropagator = null;
    private bool $autoShutdown = false;

    /**
     * Automatically shut down providers on process completion. If not set, the user is responsible for calling `shutdown`.
     */
    public function setAutoShutdown(bool $shutdown): self
    {
        $this->autoShutdown = $shutdown;

        return $this;
    }

    public function setTracerProvider(TracerProviderInterface $provider): self
    {
        $this->tracerProvider = $provider;

        return $this;
    }

    public function setMeterProvider(MeterProviderInterface $meterProvider): self
    {
        $this->meterProvider = $meterProvider;

        return $this;
    }

    public function setLoggerProvider(LoggerProviderInterface $loggerProvider): self
    {
        $this->loggerProvider = $loggerProvider;

        return $this;
    }

    /**
     * @deprecated
     */
    public function setEventLoggerProvider(EventLoggerProviderInterface $eventLoggerProvider): self
    {
        $this->eventLoggerProvider = $eventLoggerProvider;

        return $this;
    }

    public function setPropagator(TextMapPropagatorInterface $propagator): self
    {
        $this->propagator = $propagator;

        return $this;
    }

    // @experimental
    public function setResponsePropagator(ResponsePropagatorInterface $responsePropagator): self
    {
        $this->responsePropagator = $responsePropagator;

        return $this;
    }

    public function build(): Sdk
    {
        $tracerProvider = $this->tracerProvider ?? new NoopTracerProvider();
        $meterProvider = $this->meterProvider ?? new NoopMeterProvider();
        $loggerProvider = $this->loggerProvider ?? new NoopLoggerProvider();
        $eventLoggerProvider = $this->eventLoggerProvider ?? new NoopEventLoggerProvider();
        if ($this->autoShutdown) {
            // rector rule disabled in config, because ShutdownHandler::register() does not keep a strong reference to $this
            ShutdownHandler::register($tracerProvider->shutdown(...));
            ShutdownHandler::register($meterProvider->shutdown(...));
            ShutdownHandler::register($loggerProvider->shutdown(...));
        }

        return new Sdk(
            $tracerProvider,
            $meterProvider,
            $loggerProvider,
            $eventLoggerProvider,
            $this->propagator ?? NoopTextMapPropagator::getInstance(),
            $this->responsePropagator ?? NoopResponsePropagator::getInstance(),
        );
    }

    /**
     * @phan-suppress PhanDeprecatedFunction
     */
    public function buildAndRegisterGlobal(): ScopeInterface
    {
        $sdk = $this->build();
        $context = Configurator::create()
            ->withPropagator($sdk->getPropagator())
            ->withTracerProvider($sdk->getTracerProvider())
            ->withMeterProvider($sdk->getMeterProvider())
            ->withLoggerProvider($sdk->getLoggerProvider())
            ->withEventLoggerProvider($sdk->getEventLoggerProvider())
            ->withResponsePropagator($sdk->getResponsePropagator())
            ->storeInContext();

        return Context::storage()->attach($context);
    }
}
