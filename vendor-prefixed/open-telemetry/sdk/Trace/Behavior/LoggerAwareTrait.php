<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\Behavior;

use OPA\VendorPrefixed\Psr\Log\LoggerAwareTrait as PsrTrait;
use OPA\VendorPrefixed\Psr\Log\LoggerInterface;
use OPA\VendorPrefixed\Psr\Log\LogLevel;
use OPA\VendorPrefixed\Psr\Log\NullLogger;

trait LoggerAwareTrait
{
    use PsrTrait;

    private string $defaultLogLevel = LogLevel::INFO;

    public function setDefaultLogLevel(string $logLevel): void
    {
        $this->defaultLogLevel = $logLevel;
    }

    protected function log(string $message, array $context = [], ?string $level = null): void
    {
        $this->getLogger()->log(
            $level ?? $this->defaultLogLevel,
            $message,
            $context
        );
    }

    protected function getLogger(): LoggerInterface
    {
        if ($this->logger !== null) {
            return $this->logger;
        }

        return new NullLogger();
    }
}
