<?php

declare(strict_types=1);

namespace App\Users;

use Orbel\Routing\Route;

/**
 * An entry of the cases of `domains.json`, whose path names it.
 */
final class UserV2Routes
{
    /**
     * @return list<Route>
     */
    public static function all(): array
    {
        return [Route::get('/users/routes/2', static fn(): null => null)];
    }
}
