<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Routing;

use DateTimeImmutable;
use Orbel\Tests\Unit\Database\Status;

final readonly class Gadget
{
    /**
     * @param list<string> $tags
     */
    public function __construct(
        public int $id,
        public float $price,
        public bool $available,
        public array $tags,
        public DateTimeImmutable $releasedAt,
        public Status $status,
        public ?string $note = null,
    ) {}
}
