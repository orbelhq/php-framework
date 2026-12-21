<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Data;

use Orbel\Data\Model;

#[Model]
final readonly class Post
{
    public int $id;

    public string $title;

    public ?bool $published;
}
