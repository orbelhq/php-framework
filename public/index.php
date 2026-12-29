<?php

declare(strict_types=1);

use Orbel\Orbel;

// FrankenPHP starts each worker in the folder of this file, so the command says where the project is.
$project = (string) getenv('ORBEL_PROJECT');
$packages = "{$project}/vendor/autoload.php";

// The witness, in the tests of the kernel, uses the packages of the kernel.
require is_file($packages) ? $packages : dirname(__DIR__) . '/vendor/autoload.php';

Orbel::serve($project);
