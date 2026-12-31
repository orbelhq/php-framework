<?php

declare(strict_types=1);

use Orbel\Tests\Filesystem\ReceivedS3Call;

require __DIR__ . '/../../vendor/autoload.php';

ReceivedS3Call::ofPhp()->answer();
