<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Time;

use OPA\VendorPrefixed\OpenTelemetry\API\Common\Time\Clock;
use OPA\VendorPrefixed\OpenTelemetry\API\Common\Time\ClockInterface;

/**
 * @deprecated Use OPA\VendorPrefixed\OpenTelemetry\API\Common\Time\Clock
 * @codeCoverageIgnore
 */
class ClockFactory
{
    public static function getDefault(): ClockInterface
    {
        return Clock::getDefault();
    }

    public static function setDefault(?ClockInterface $clock): void
    {
        if ($clock !== null) {
            Clock::setDefault($clock);
        } else {
            Clock::reset();
        }
    }
}
