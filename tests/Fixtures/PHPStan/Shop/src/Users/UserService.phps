<?php

declare(strict_types=1);

namespace App\Users;

use Orbel\Data\Table;
use Orbel\Data\Tables;

final readonly class UserService
{
    public function __construct(private Tables $tables, private UserSearch $search, private UserLookup $lookup) {}

    /**
     * @return Table<User>
     */
    public function table(): Table
    {
        return $this->tables->of(User::class);
    }

    public function search(): UserSearch
    {
        return $this->search;
    }

    public function count(): int
    {
        return $this->search->count() + rows($this->tables) + $this->lookup->count();
    }
}
