<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Tools;

use DateTimeImmutable;
use Orbel\Application\Caller;
use Orbel\Http\Server\Tools\GuardAnswers;
use Orbel\Security\Guard;
use PHPUnit\Framework\TestCase;

final class GuardAnswersTest extends TestCase
{
    public function testAsksEachGuardOnceForManyRoutes(): void
    {
        $caller = new Caller(new DateTimeImmutable(), 'ann');
        $guard = $this->createMock(Guard::class);
        $guard->expects(self::once())->method('allows')->with($caller)->willReturn(false);

        $answers = new GuardAnswers([Guard::class => $guard]);

        self::assertFalse($answers->allow([Guard::class], $caller));
        self::assertFalse($answers->allow([Guard::class], $caller));
        self::assertTrue($answers->allow([], $caller));
    }

    public function testAsksAgainForAnotherCaller(): void
    {
        $guard = self::createStub(Guard::class);
        $guard->method('allows')->willReturnCallback(static fn(Caller $caller): bool => $caller->id === 'chief');
        $answers = new GuardAnswers([Guard::class => $guard]);
        $now = new DateTimeImmutable();

        self::assertFalse($answers->allow([Guard::class], new Caller($now, 'ann')));
        self::assertTrue($answers->allow([Guard::class], new Caller($now, 'chief')));
    }
}
