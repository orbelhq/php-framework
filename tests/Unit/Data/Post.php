<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

final readonly class Post
{
    public function __construct(
        public int $id,
        public string $title,
        public bool $published = false,
    ) {}
}
