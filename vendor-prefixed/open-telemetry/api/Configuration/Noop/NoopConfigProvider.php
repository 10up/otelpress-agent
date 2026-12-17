<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\API\Configuration\Noop;

use OPA\VendorPrefixed\OpenTelemetry\API\Configuration\ConfigProperties;
use OPA\VendorPrefixed\OpenTelemetry\API\Configuration\ConfigProviderInterface;

class NoopConfigProvider implements ConfigProviderInterface
{
    #[\Override]
    public function getInstrumentationConfig(): ConfigProperties
    {
        return new NoopConfigProperties();
    }
}
