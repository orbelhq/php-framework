<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Imports\Resources;

use Orbel\Http\Resource;
use Orbel\Tests\Fixtures\User;
use Override;

/**
 * A resource whose model is imported from another namespace, as in a module of a project.
 *
 * @extends Resource<User>
 */
final class AuthorResource extends Resource
{
    #[Override]
    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name];
    }
}
