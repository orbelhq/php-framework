<?php

declare(strict_types=1);

namespace Orbel\Observability\Export;

/**
 * What a service that observes the program receives.
 *
 * @internal
 */
final readonly class ExportMessage
{
    /** @param array<string, string> $headers */
    public function __construct(
        public string $url,
        public array $headers,
        public string $type,
        public string $body,
    ) {}
}
