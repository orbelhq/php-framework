<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Imports;

use LogicException;
use Orbel\Domain\Paginated;
use Orbel\Tests\Fixtures\Imports\Resources\AuthorResource;

/**
 * A controller whose resource is imported from another namespace, as in a module of a project.
 */
final class AuthorController
{
    /**
     * @return Paginated<AuthorResource>
     */
    public function index(): Paginated
    {
        throw new LogicException('Only its return type is read.');
    }

    public function show(): AuthorResource
    {
        throw new LogicException('Only its return type is read.');
    }
}
