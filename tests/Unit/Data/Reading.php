<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

final readonly class Reading
{
    /**
     * @param array<mixed> $tags
     */
    public function __construct(
        public int $count,
        public float $ratio,
        public bool $on,
        public array $tags,
        public Level $level,
        public string $code,
        public mixed $raw,
        public ?string $note = null,
    ) {}
}
