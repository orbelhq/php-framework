<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Http\JsonResource;

final readonly class UserResource implements JsonResource
{
    public function __construct(private int $id, private string $name) {}

    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name];
    }
}
