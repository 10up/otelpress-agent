<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\View\SelectionCriteria;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Instrumentation\InstrumentationScopeInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\Instrument;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Metrics\View\SelectionCriteriaInterface;

final class InstrumentationScopeVersionCriteria implements SelectionCriteriaInterface
{
    public function __construct(private readonly ?string $version)
    {
    }

    #[\Override]
    public function accepts(Instrument $instrument, InstrumentationScopeInterface $instrumentationScope): bool
    {
        return $this->version === $instrumentationScope->getVersion();
    }
}
