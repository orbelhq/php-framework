<?php

declare(strict_types=1);

namespace App\Users;

use Orbel\Data\Tables;
use Psr\Http\Message\ServerRequestInterface;

final readonly class UserGuard
{
    public function __construct(private Tables $tables, private UserSearch $search) {} // want: UserSearch leads

    public function allows(ServerRequestInterface $request): bool
    {
        return $this->tables->database->inTransaction(); // want: Orbel\Data\Tables reaches the tables
    }
}
