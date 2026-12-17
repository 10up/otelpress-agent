<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\API\Instrumentation\Configuration\General\ConfigEnv;

use OPA\VendorPrefixed\OpenTelemetry\API\Configuration\ConfigEnv\EnvComponentLoader;
use OPA\VendorPrefixed\OpenTelemetry\API\Configuration\ConfigEnv\EnvComponentLoaderRegistry;
use OPA\VendorPrefixed\OpenTelemetry\API\Configuration\ConfigEnv\EnvResolver;
use OPA\VendorPrefixed\OpenTelemetry\API\Configuration\Context;
use OPA\VendorPrefixed\OpenTelemetry\API\Instrumentation\AutoInstrumentation\GeneralInstrumentationConfiguration;
use OPA\VendorPrefixed\OpenTelemetry\API\Instrumentation\Configuration\General\PeerConfig;

/**
 * @implements EnvComponentLoader<GeneralInstrumentationConfiguration>
 */
final class EnvComponentLoaderPeerConfig implements EnvComponentLoader
{
    #[\Override]
    public function load(EnvResolver $env, EnvComponentLoaderRegistry $registry, Context $context): GeneralInstrumentationConfiguration
    {
        return new PeerConfig([]);
    }

    #[\Override]
    public function name(): string
    {
        return PeerConfig::class;
    }
}
