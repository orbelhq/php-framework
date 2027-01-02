<?php

declare(strict_types=1);

namespace Orbel\Observability\Export;

use InvalidArgumentException;
use Orbel\Observability\Log;
use Orbel\Observability\Tracing\Span;
use Override;
use Uri\WhatWg\Url;

/**
 * The traces that wait for a service that reads OTLP (O22): https://opentelemetry.io/docs/specs/otlp/
 *
 * @internal
 */
final readonly class TraceExport implements Export
{
    private const string PATH = '/v1/traces';

    private const string TYPE = 'application/json';

    /** A service refuses a message that is too big: OpenTelemetry advises 4 MB at least for what it receives. */
    private const int BYTES_OF_A_MESSAGE = 1_048_576;

    private const int JSON = JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES;

    /** The name of the one that gives the address. */
    public string $setting;

    private SendingQueue $waiting;

    private function __construct(
        #[Override]
        public string $url,
        private ServiceResource $service,
    ) {
        $this->setting = 'OTEL_EXPORTER_OTLP_ENDPOINT';
        $this->waiting = new SendingQueue('traces');
    }

    public static function to(string $endpoint, ServiceResource $service): self
    {
        $address = Url::parse($endpoint);
        $isRight = $address !== null && in_array($address->getScheme(), ['http', 'https'], true)
            && $address->getUsername() === null && $address->getQuery() === null && $address->getFragment() === null;

        if (!$isRight) {
            throw new InvalidArgumentException(
                'OTEL_EXPORTER_OTLP_ENDPOINT is written like https://otlp.example.com:4318, without /v1/traces (O22).',
            );
        }

        $path = rtrim($address->getPath(), '/') . self::PATH;

        return new self($address->withPath($path)->toAsciiString(), $service);
    }

    /** @param non-empty-list<Span> $spans of one trace */
    public function keep(array $spans): void
    {
        $epoch = (int) (microtime(true) * 1_000_000) * 1_000 - hrtime(true);
        $texts = array_map(static fn(Span $span): string => json_encode($span->fields($epoch), self::JSON), $spans);
        $this->waiting->add(implode(',', $texts));
    }

    #[Override]
    public function isEmpty(): bool
    {
        return $this->waiting->isEmpty();
    }

    #[Override]
    public function next(): ?ExportMessage
    {
        $spans = $this->waiting->take();

        for ($more = $spans; $more !== null && strlen((string) $spans) < self::BYTES_OF_A_MESSAGE;) {
            $more = $this->waiting->take();
            $spans .= $more === null ? '' : ",{$more}";
        }

        return $spans === null ? null : new ExportMessage($this->url, [], self::TYPE, $this->message($spans));
    }

    #[Override]
    public function logLoss(string $errorType): void
    {
        Log::warn('otlp.failed', "{$this->setting} did not receive traces", ['error.type' => $errorType]);
    }

    private function message(string $spans): string
    {
        $resource = json_encode(['attributes' => Span::attributes($this->service->fields())], self::JSON);

        return "{\"resourceSpans\":[{\"resource\":{$resource},\"scopeSpans\":[{\"spans\":[{$spans}]}]}]}";
    }
}
