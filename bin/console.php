<?php

declare(strict_types=1);

use Orbel\Orbel;

$project = (string) getcwd();
$packages = "{$project}/vendor/autoload.php";

// The witness, in the tests of the kernel, uses the packages of the kernel.
require is_file($packages) ? $packages : dirname(__DIR__) . '/vendor/autoload.php';

exit(Orbel::command($project));
