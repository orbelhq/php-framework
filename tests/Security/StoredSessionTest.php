<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use Orbel\Security\Proof;
use Orbel\Security\Session;
use Orbel\Security\StoredSession;
use Orbel\Tests\Clock\MovingClock;
use PHPUnit\Framework\TestCase;

final class StoredSessionTest extends TestCase
{
    public function testGivesTwoPlacesToTwoSessionsOfTheSameMoment(): void
    {
        $now = new MovingClock()->now();
        $session = new Session('ada', new Proof('password', null), '', $now, $now);

        $places = [
            StoredSession::opened($session, $now)->position(),
            StoredSession::opened($session, $now)->position(),
        ];

        self::assertNotSame($places[0], $places[1]);
    }
}
