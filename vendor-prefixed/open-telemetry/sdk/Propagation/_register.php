<?php

declare(strict_types=1);

\OPA\VendorPrefixed\OpenTelemetry\SDK\Registry::registerTextMapPropagator(
    \OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Configuration\KnownValues::VALUE_BAGGAGE,
    \OPA\VendorPrefixed\OpenTelemetry\API\Baggage\Propagation\BaggagePropagator::getInstance()
);
\OPA\VendorPrefixed\OpenTelemetry\SDK\Registry::registerTextMapPropagator(
    \OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Configuration\KnownValues::VALUE_TRACECONTEXT,
    \OPA\VendorPrefixed\OpenTelemetry\API\Trace\Propagation\TraceContextPropagator::getInstance()
);
\OPA\VendorPrefixed\OpenTelemetry\SDK\Registry::registerTextMapPropagator(
    \OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Configuration\KnownValues::VALUE_NONE,
    \OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\NoopTextMapPropagator::getInstance()
);

\OPA\VendorPrefixed\OpenTelemetry\SDK\Registry::registerResponsePropagator(
    \OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Configuration\KnownValues::VALUE_NONE,
    \OPA\VendorPrefixed\OpenTelemetry\Context\Propagation\NoopResponsePropagator::getInstance()
);
