<?php

declare(strict_types=1);

use Orbel\Tests\Http\Client\ReceivedS3Call;

require __DIR__ . '/../../../vendor/autoload.php';

ReceivedS3Call::ofPhp()->answer();
