<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Domain\FileId;
use Orbel\Domain\ValueObject;

final readonly class Photo extends ValueObject
{
    public function __construct(public string $title, public FileId $file) {}
}
