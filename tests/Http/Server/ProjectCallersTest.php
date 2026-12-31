<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use DateTimeImmutable;
use LogicException;
use Orbel\Application\Caller;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\Callers;
use Orbel\Http\Server\ProjectCallers;
use Orbel\Security\Authentication;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Security\ApiKeys\KeySite;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use stdClass;

final class ProjectCallersTest extends TestCase
{
    private const string PROFILE = 'GET /v1/badge-profiles/current';

    public function testOpenTheRouteThatNamesThem(): void
    {
        $site = KeySite::inMemory();
        $userId = self::user($site, 'seller');

        self::assertSame($userId, $site->field('id', self::showBadge($site, self::PROFILE, $userId)));
    }

    #[TestWith(['GET /v1/profiles/current'], 'a route that accepts keys')]
    #[TestWith(['GET /v1/private-profiles/current'], 'a route for the sessions alone')]
    #[TestWith(['GET /v1/api-keys'], 'an address of the core')]
    #[TestWith(['POST /v1/profiles/current/close'], 'a route that asks a recent sign in')]
    public function testOpenNoOtherRoute(string $request): void
    {
        $site = KeySite::inMemory();

        $answer = self::showBadge($site, $request, self::user($site, 'seller'));

        self::assertSame([403, 'caller_not_accepted'], [$answer->status, $answer->errorCode]);
    }

    public function testLeaveOutWhomTheyDoNotKnow(): void
    {
        $answer = self::showBadge(KeySite::inMemory(), self::PROFILE, 'unknown');

        self::assertSame([401, 'unauthenticated'], [$answer->status, $answer->errorCode]);
    }

    public function testDoNotOpenTheirRouteToAKey(): void
    {
        $site = KeySite::inMemory();
        $key = $site->createKey($site->signIn(self::user($site, 'seller')));

        self::assertSame('caller_not_accepted', $site->call(self::PROFILE, token: $key)->errorCode);
    }

    public function testDoNotCloseTheirRouteToASession(): void
    {
        $site = KeySite::inMemory();

        self::assertSame(200, $site->call(self::PROFILE, token: $site->signIn(self::user($site, 'seller')))->status);
    }

    #[TestWith(['seller', 403])]
    #[TestWith(['admin', 204])]
    #[TestDox('A guard answers $status to the badge of a user whose role is $role')]
    public function testGiveTheRightsOfTheUser(string $role, int $status): void
    {
        $site = KeySite::inMemory();

        $answer = self::showBadge($site, 'POST /v1/badge-admin-greetings', self::user($site, $role));

        self::assertSame($status, $answer->status);
    }

    public function testShareTheLimitOfTheUser(): void
    {
        $open = KeySite::inMemory();
        $userId = self::user($open, 'seller');
        $token = $open->signIn($userId);
        $site = new KeySite($open->database, requestsPerMinute: '2');

        $statuses = [
            $site->call(self::PROFILE, token: $token)->status,
            self::showBadge($site, self::PROFILE, $userId)->status,
            self::showBadge($site, self::PROFILE, $userId)->status,
        ];

        self::assertSame([200, 200, 429], $statuses);
    }

    public function testAreClassesThatImplementTheContract(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('The core does not know the callers of stdClass.');

        ProjectCallers::of([stdClass::class], static fn(): never => self::fail('Nobody builds it.'));
    }

    public function testAreAskedFirstWhenTheRouteNamesThem(): void
    {
        $known = self::knownBy([
            Callers::class => new DoorCallers('tom'),
            DoorCallers::class => new DoorCallers('ada'),
        ]);

        self::assertSame(['ada', '203.0.113.7'], [$known?->caller->id, $known?->caller->address]);
        self::assertTrue($known?->isAccepted([DoorCallers::class]));
    }

    public function testKnowNobodyWithAnEmptyIdentifier(): void
    {
        self::assertNull(self::knownBy([DoorCallers::class => new DoorCallers('')]));
    }

    /** @param array<string, Callers> $callers */
    private static function knownBy(array $callers): ?Authentication
    {
        $request = new Request('POST', '/v1/books', [], IncomingBody::of(''));
        $visitor = new Caller(new DateTimeImmutable(), '', '203.0.113.7');

        return new ProjectCallers($callers)
            ->authenticate(BookRequest::at(DoorCallers::class, $request, TestDatabase::empty('sqlite:')), $visitor);
    }

    private static function user(KeySite $site, string $role): string
    {
        return $site->field('id', $site->call('POST /v1/users', "{\"role\":\"{$role}\"}"));
    }

    private static function showBadge(KeySite $site, string $request, string $userId): OutgoingResponse
    {
        return $site->send($request, '', ['authorization' => "Badge {$userId}"]);
    }
}
