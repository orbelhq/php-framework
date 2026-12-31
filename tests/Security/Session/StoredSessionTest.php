<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\Session;

use Orbel\Security\Session\Session;
use Orbel\Security\Session\StoredSession;
use Orbel\Security\SignIn\Proof;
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
