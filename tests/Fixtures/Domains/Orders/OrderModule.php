<?php

declare(strict_types=1);

namespace App\Orders;

use ArrayObject;
use Orbel\Foundation\Application;
use Orbel\Routing\Route;

/**
 * An entry of the cases of `domains.json`, whose path names it. It writes down each time that it is opened.
 */
final class OrderModule
{
    /**
     * @return list<Route>
     */
    public static function routes(Application $app): array
    {
        $app->service(ArrayObject::class)->append(self::class);

        return [Route::get('/orders/module/1', static fn(): null => null)];
    }
}
