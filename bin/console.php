<?php

declare(strict_types=1);

use Orbel\Orbel;

$project = (string) getcwd();

require "{$project}/vendor/autoload.php";

exit(Orbel::command($project));
