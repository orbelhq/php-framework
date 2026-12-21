<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Http\Resource;
use Override;

/**
 * @extends Resource<User>
 */
final class UserResource extends Resource
{
    #[Override]
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name];
    }
}
