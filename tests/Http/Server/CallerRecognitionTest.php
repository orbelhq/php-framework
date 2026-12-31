<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Orbel\ApiKeys\SignedRequests;
use Orbel\Clock\SystemClock;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\CallerRecognition;
use Orbel\Http\Server\RateLimiter;
use Orbel\Http\Server\RequestScope;
use Orbel\Observability\Steps;
use Orbel\Routing\Route;
use Orbel\Routing\RouteCollector;
use Orbel\Routing\RouteMatch;
use Orbel\Security\CallerCheck;
use Orbel\Security\Counters;
use Orbel\Tests\ApiKeys\KeySite;
use Orbel\Tests\ApiKeys\SigningPartner;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Library\AddBook;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CallerRecognitionTest extends TestCase
{
    /** @param array<string, string> $unsigned */
    #[TestWith([[], 'ada'], 'only what is signed')]
    #[TestWith([['x-shop' => 'north'], ''], 'a header that the action receives')]
    #[TestWith([['x-other' => 'north'], 'ada'], 'a header that nobody reads')]
    public function testRefusesAHeaderOfTheActionThatIsNotSigned(array $unsigned, string $callerId): void
    {
        $site = KeySite::inMemory();
        $signed = SigningPartner::of($site)->sign('POST /v1/books');
        $request = new Request(
            'POST',
            '/v1/books',
            ['content-type' => 'application/json', ...$signed, ...$unsigned],
            IncomingBody::of(''),
        );

        $known = self::recognition($site->database)->of(self::scope($request, $site->database));

        self::assertSame($callerId, $known->caller->id);
    }

    private static function recognition(TestDatabase $database): CallerRecognition
    {
        return new CallerRecognition(
            new CallerCheck(new SystemClock(), null),
            null,
            new SignedRequests($database->readSide, $database->transaction),
        );
    }

    private static function scope(Request $request, TestDatabase $database): RequestScope
    {
        $route = RouteCollector::in(
            static fn(): Route => Route::post('/v1/books', AddBook::class, 201)
                ->accepts(SignedRequests::class)
                ->header('X-Shop', 'shop'),
            'The test',
        )->routes[0] ?? self::fail('No route.');
        $limiter = new RateLimiter(Counters::inDatabase($database->transaction), $database->transaction, 600, 100);

        return new RequestScope(
            $request,
            new RouteMatch($route, isOpen: true, values: []),
            $limiter->forRequest($route),
            Steps::ofARequest(),
        );
    }
}
