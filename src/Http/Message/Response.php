<?php

declare(strict_types=1);

namespace Orbel\Http\Message;

/** @internal */
final readonly class Response
{
    /** @param array<string, string> $headers */
    public function __construct(public int $status, public string $content = '', public array $headers = []) {}
}
