<?php

declare(strict_types=1);

use Orbel\Foundation\Application;

return static fn(Application $app): Application => $app
    ->seeds('books');
