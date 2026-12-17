<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\Context;

if (ZendObserverFiber::isEnabled()) {
    ZendObserverFiber::init();
}
