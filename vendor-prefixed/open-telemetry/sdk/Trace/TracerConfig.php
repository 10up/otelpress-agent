<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Trace;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\InstrumentationScope\Config;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Common\InstrumentationScope\ConfigTrait;

class TracerConfig implements Config
{
    use ConfigTrait;

    public static function default(): self
    {
        return new self();
    }
}
