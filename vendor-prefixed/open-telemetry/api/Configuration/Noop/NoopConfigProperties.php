<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\API\Configuration\Noop;

use OPA\VendorPrefixed\OpenTelemetry\API\Configuration\ConfigProperties;

class NoopConfigProperties implements ConfigProperties
{
    #[\Override]
    public function get(string $id): mixed
    {
        return null;
    }
}
