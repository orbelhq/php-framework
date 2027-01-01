<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Body;

use DateTimeImmutable;
use Orbel\Application\Caller;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Body\JsonBodyReader;
use Orbel\Security\Limits\ConcurrencyLimitReached;
use Orbel\Tests\Http\Server\LargeRequests;
use PHPUnit\Framework\TestCase;

final class JsonBodyReaderTest extends TestCase
{
    public function testCountsThePlacesOfAPersonAtEachOfTheirAddresses(): void
    {
        $this->expectException(ConcurrencyLimitReached::class);

        self::servesDuringTheOnesOfAnn('ann', '203.0.113.9');
    }

    public function testServesAnotherPersonAtTheSameAddress(): void
    {
        self::assertSame(200, self::servesDuringTheOnesOfAnn('tom', '203.0.113.7')->status);
    }

    private static function servesDuringTheOnesOfAnn(string $user, string $ip): OutgoingResponse
    {
        $caller = new Caller(new DateTimeImmutable(), $user, $ip);
        $request = new Request('POST', '/v1/books', [], IncomingBody::of(str_repeat('a', 65_537)), $ip);
        $serve = static fn(): OutgoingResponse => new OutgoingResponse(200);

        return LargeRequests::duringTheOnesOf('user:ann', static fn(): OutgoingResponse
            => new JsonBodyReader(100_000)->inTurn($request, $caller, $serve));
    }
}
