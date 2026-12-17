<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\API\Configuration;

interface ConfigProviderInterface
{
    public function getInstrumentationConfig(): ConfigProperties;
}
