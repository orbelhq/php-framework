<?php

declare(strict_types=1);

namespace Orbel\Tests\Console\Process;

use Orbel\Console\Process\FreePort;
use Orbel\Tests\Http\Client\Service;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class FreePortTest extends TestCase
{
    public function testSaysWhichSettingToChangeWhenAnotherProgramHasThePort(): void
    {
        $address = Service::address();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs(
            'The server cannot listen: another program has this port, or this machine refuses this address. '
            . 'Change METRICS_PORT.',
        );

        FreePort::check($address, 'METRICS_PORT');
    }

    public function testNeverShowsTheNameOfAMachineThatDoesNotExist(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageIs(
            'The server cannot listen: another program has this port, or this machine refuses this address. '
            . 'Change METRICS_PORT or METRICS_HOST.',
        );

        FreePort::check('secret.invalid:9464', 'METRICS_PORT or METRICS_HOST');
    }

    public function testLeavesTheFreePortToTheServer(): void
    {
        $address = Service::closed();

        FreePort::check($address, 'METRICS_PORT');

        self::assertIsResource(stream_socket_server("tcp://{$address}"));
    }
}
