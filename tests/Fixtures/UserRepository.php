<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Http\Page;
use Orbel\Http\Pages;
use Orbel\Http\Paginated;

final class UserRepository
{
    private const array USERS = [1 => 'Ada', 2 => 'Grace'];

    /**
     * @return Paginated<User>
     */
    public function paginate(Page $page): Paginated
    {
        $names = array_slice(self::USERS, $page->offset(), $page->size, true);
        $users = array_map(static fn(int $id): User => new User($id, $names[$id]), array_keys($names));

        return new Paginated($users, new Pages($page, count(self::USERS)));
    }

    public function find(int $id): ?User
    {
        return isset(self::USERS[$id]) ? new User($id, self::USERS[$id]) : null;
    }
}
