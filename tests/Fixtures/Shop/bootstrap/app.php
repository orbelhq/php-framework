<?php

declare(strict_types=1);

use Orbel\Foundation\Application;

return static fn(Application $app): Application => $app
    ->versions(2)
    ->deprecate(1, '2027-01-01', '2027-07-01');
