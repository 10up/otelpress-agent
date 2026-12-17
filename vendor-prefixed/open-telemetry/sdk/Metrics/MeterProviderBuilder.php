<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics;

use OPA\VendorPrefixed\OpenTelemetry\API\Common\Time\Clock;
use OPA\VendorPrefixed\OpenTelemetry\API\Common\Time\ClockInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Attribute\Attributes;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Instrumentation\InstrumentationScopeFactory;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\InstrumentationScope\Configurator;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\Exemplar\ExemplarFilter\WithSampledTraceExemplarFilter;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\Exemplar\ExemplarFilterInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\StalenessHandler\NoopStalenessHandlerFactory;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\View\CriteriaViewRegistry;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Resource\ResourceInfo;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Resource\ResourceInfoFactory;

class MeterProviderBuilder
{
    // @var array<MetricReaderInterface>
    private array $metricReaders = [];
    private ?ResourceInfo $resource = null;
    private ?ExemplarFilterInterface $exemplarFilter = null;
    private ?Configurator $configurator = null;
    private ?ClockInterface $clock = null;

    public function setResource(ResourceInfo $resource): self
    {
        $this->resource = $resource;

        return $this;
    }

    public function setExemplarFilter(ExemplarFilterInterface $exemplarFilter): self
    {
        $this->exemplarFilter = $exemplarFilter;

        return $this;
    }

    public function addReader(MetricReaderInterface $reader): self
    {
        $this->metricReaders[] = $reader;

        return $this;
    }

    public function setConfigurator(Configurator $configurator): self
    {
        $this->configurator = $configurator;

        return $this;
    }

    public function setClock(ClockInterface $clock): self
    {
        $this->clock = $clock;

        return $this;
    }

    /**
     * @psalm-suppress PossiblyInvalidArgument
     */
    public function build(): MeterProviderInterface
    {
        return new MeterProvider(
            null,
            $this->resource ?? ResourceInfoFactory::emptyResource(),
            $this->clock ?? Clock::getDefault(),
            Attributes::factory(),
            new InstrumentationScopeFactory(Attributes::factory()),
            $this->metricReaders,
            new CriteriaViewRegistry(),
            $this->exemplarFilter ?? new WithSampledTraceExemplarFilter(),
            new NoopStalenessHandlerFactory(),
            configurator: $this->configurator ?? Configurator::meter(),
        );
    }
}
