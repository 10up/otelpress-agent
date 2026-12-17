<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Common\Configuration\Resolver;

interface ResolverInterface
{
    public function retrieveValue(string $variableName): mixed;

    public function hasVariable(string $variableName): bool;
}
