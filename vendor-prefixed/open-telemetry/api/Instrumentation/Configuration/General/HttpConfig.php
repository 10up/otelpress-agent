<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\API\Instrumentation\Configuration\General;

use OPA\VendorPrefixed\OpenTelemetry\API\Instrumentation\AutoInstrumentation\GeneralInstrumentationConfiguration;

class HttpConfig implements GeneralInstrumentationConfiguration
{
    public function __construct(public readonly array $config)
    {
    }
}
