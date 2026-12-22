<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Data\Model;
use Orbel\Domain\Page;
use Orbel\Domain\Pages;
use Orbel\Domain\Paginated;

final class UserRepository
{
    private const array USERS = [1 => 'Ada', 2 => 'Grace'];

    /**
     * @return Paginated<User>
     */
    public function paginate(Page $page): Paginated
    {
        $names = array_slice(self::USERS, $page->offset(), $page->size, true);
        $users = array_map(static fn(int $id): User => self::user($id, $names[$id]), array_keys($names));

        return new Paginated($users, new Pages($page, count(self::USERS)));
    }

    public function find(int $id): ?User
    {
        return isset(self::USERS[$id]) ? self::user($id, self::USERS[$id]) : null;
    }

    private static function user(int $id, string $name): User
    {
        return Model::make(User::class, ['id' => $id, 'name' => $name]);
    }
}
