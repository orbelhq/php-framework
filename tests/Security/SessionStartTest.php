<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use InvalidArgumentException;
use Orbel\Security\SessionStart;
use PHPUnit\Framework\TestCase;

final class SessionStartTest extends TestCase
{
    public function testRefusesASessionForNobody(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('the identifier of its user');

        new SessionStart('');
    }

    public function testAcceptsADeviceNameOf100Characters(): void
    {
        $name = str_repeat('é', 100);

        self::assertSame($name, new SessionStart('ada', $name)->deviceName);
    }

    public function testRefusesALongerDeviceName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('100 characters at most');

        new SessionStart('ada', str_repeat('é', 101));
    }
}
