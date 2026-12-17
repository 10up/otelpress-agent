<?php

declare(strict_types=1);

namespace OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\SpanExporter;

use OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\Behavior\LoggerAwareTrait;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\Behavior\SpanExporterDecoratorTrait;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\Behavior\UsesSpanConverterTrait;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\SpanConverterInterface;
use OPA\VendorPrefixed\OpenTelemetry\SDK\Trace\SpanExporterInterface;
use OPA\VendorPrefixed\Psr\Log\LoggerAwareInterface;
use OPA\VendorPrefixed\Psr\Log\LoggerInterface;
use OPA\VendorPrefixed\Psr\Log\LogLevel;
use OPA\VendorPrefixed\Psr\Log\NullLogger;

class LoggerDecorator implements SpanExporterInterface, LoggerAwareInterface
{
    use SpanExporterDecoratorTrait;
    use UsesSpanConverterTrait;
    use LoggerAwareTrait;

    public function __construct(
        SpanExporterInterface $decorated,
        ?LoggerInterface $logger = null,
        ?SpanConverterInterface $converter = null,
    ) {
        $this->setDecorated($decorated);
        $this->setLogger($logger ?? new NullLogger());
        $this->setSpanConverter($converter ?? new FriendlySpanConverter());
    }

    #[\Override]
    protected function beforeExport(iterable $spans): iterable
    {
        return $spans;
    }

    #[\Override]
    protected function afterExport(iterable $spans, bool $exportSuccess): void
    {
        if ($exportSuccess) {
            $this->log(
                'Status Success',
                $this->getSpanConverter()->convert($spans),
                LogLevel::INFO,
            );
        } else {
            $this->log(
                'Status Failed Retryable',
                $this->getSpanConverter()->convert($spans),
                LogLevel::ERROR,
            );
        }
    }
}
