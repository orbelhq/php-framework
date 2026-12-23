<?php

declare(strict_types=1);

use Orbel\Foundation\Application;
use Orbel\Tests\Fixtures\Shop\Books\BookRoutes;

return static fn(Application $app): Application => $app
    ->version(1, BookRoutes::all())
    ->deprecate(1, '2027-01-01', '2027-07-01')
    ->version(2, BookRoutes::all())
    ->seeds('books');
