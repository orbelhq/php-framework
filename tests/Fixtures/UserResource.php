<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Http\Resource;

/**
 * @extends Resource<User>
 */
final class UserResource extends Resource
{
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name];
    }
}
