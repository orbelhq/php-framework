<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Http\Page;
use Orbel\Http\Paginated;

final class UserRepository
{
    private const USERS = [1 => 'Ada', 2 => 'Grace'];

    /**
     * @return Paginated<UserResource>
     */
    public function paginate(Page $page): Paginated
    {
        $users = array_slice(self::USERS, $page->offset(), $page->size, true);
        $items = array_map(static fn(int $id): UserResource => new UserResource($id, $users[$id]), array_keys($users));

        return new Paginated($items, count(self::USERS), $page);
    }

    public function find(int $id): ?string
    {
        return self::USERS[$id] ?? null;
    }
}
