<?php

declare(strict_types=1);

namespace Errands\Services\Domain;

use Orbel\Domain\AggregateRoot;

final class Answer extends AggregateRoot
{
    private function __construct(
        public readonly AnswerId $id,
        public readonly CallId $callId,
        public readonly string $url,
        public readonly int $bytes,
    ) {}

    public static function keep(AnswerId $id, CallId $callId, string $url, int $bytes): self
    {
        return new self($id, $callId, $url, $bytes);
    }
}
