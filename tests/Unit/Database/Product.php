<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Database;

use DateTimeImmutable;

final readonly class Product
{
    /**
     * @param list<string> $tags
     */
    public function __construct(
        public int $id,
        public string $name,
        public bool $available,
        public Status $status,
        public array $tags,
        public DateTimeImmutable $createdAt,
    ) {}
}
