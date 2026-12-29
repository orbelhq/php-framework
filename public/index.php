<?php

declare(strict_types=1);

use Orbel\Orbel;

// FrankenPHP starts each worker in the folder of this file, so the command says where the project is.
$project = (string) getenv('ORBEL_PROJECT');

require "{$project}/vendor/autoload.php";

Orbel::serve($project);
