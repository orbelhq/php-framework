<?php

declare(strict_types=1);

namespace App\Users;

use Orbel\Database\Database;
use Psr\Http\Message\ServerRequestInterface;

final readonly class UserGuard
{
    public function __construct(private Database $database, private UserSearch $search) {} // want: UserSearch leads

    public function allows(ServerRequestInterface $request): bool
    {
        return $this->database->inTransaction(); // want: Orbel\Database\Database reaches the tables
    }
}
