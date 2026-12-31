<?php

declare(strict_types=1);

use Orbel\Orbel;

// The command `orbel` reads the list of the routes: a warning of PHP in the middle would break it.
if ((bool) ini_get('display_errors')) {
    ini_set('display_errors', 'stderr');
}

$project = (string) getcwd();

require "{$project}/vendor/autoload.php";

exit(Orbel::command($project));
