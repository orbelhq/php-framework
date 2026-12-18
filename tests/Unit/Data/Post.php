<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use DateTimeImmutable;
use Orbel\Data\Model;
use Orbel\Http\JsonResource;

final readonly class Post implements JsonResource
{
    use Model;

    public function __construct(
        public int $id,
        public string $title,
        public Status $status = Status::Draft,
        public ?DateTimeImmutable $publishedAt = null,
    ) {}
}
