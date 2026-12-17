<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\API\Instrumentation\AutoInstrumentation;

use OPA\VendorPrefixed\OpenTelemetry\API\Configuration\ConfigProperties;

interface Instrumentation
{
    public function register(HookManagerInterface $hookManager, ConfigProperties $configuration, Context $context): void;
}
