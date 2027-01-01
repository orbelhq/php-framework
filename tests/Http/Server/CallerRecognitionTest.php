<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use DateTimeImmutable;
use Orbel\Clock\SystemClock;
use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\Request;
use Orbel\Http\Server\CallerRecognition;
use Orbel\Http\Server\ProjectCallers;
use Orbel\Security\ApiKeys\ApiKeyCallers;
use Orbel\Security\ApiKeys\ApiKeys;
use Orbel\Security\ApiKeys\SignedRequests;
use Orbel\Security\CallerCheck;
use Orbel\Security\Session\SignedInUser;
use Orbel\Security\Session\SignedInUsers;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Security\ApiKeys\KeySite;
use Orbel\Tests\Security\ApiKeys\SigningPartner;
use Override;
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

        $scope = BookRequest::at(SignedRequests::class, $request, $site->database);
        $known = self::recognition($site->database)->of($scope);

        self::assertSame($callerId, $known->caller->id);
    }

    public function testLooksAtTheSessionFirst(): void
    {
        $users = new class implements SignedInUsers {
            #[Override]
            public function find(string $tokenHash, DateTimeImmutable $now): SignedInUser
            {
                return new SignedInUser('ada', $now, 'password');
            }
        };
        $database = TestDatabase::empty('sqlite:');
        $token = 'Bearer ' . str_repeat('a', 43);
        $request = new Request('POST', '/v1/books', ['authorization' => $token], IncomingBody::of(''));
        $callers = new ProjectCallers([DoorCallers::class => new DoorCallers('tom')]);

        $known = new CallerRecognition(new CallerCheck(new SystemClock(), $users), null, null, $callers)
            ->of(BookRequest::at(DoorCallers::class, $request, $database));

        self::assertSame('ada', $known->caller->id);
    }

    public function testFindsTheUserOfAKeyAtAnAddressThatIsNotARoute(): void
    {
        $site = KeySite::inMemory();
        $token = $site->signIn($site->field('id', $site->call('POST /v1/users', '{"role":"seller"}')));
        $request = new Request('POST', '/mcp', ['authorization' => "Bearer {$site->createKey($token)}"], self::none());
        $keys = new ApiKeyCallers($site->database->readSide, $site->database->transaction);
        $recognition = new CallerRecognition(
            new CallerCheck(new SystemClock(), null),
            $keys,
            null,
            new ProjectCallers([]),
        );

        $known = $recognition->withoutRoute($request, '/mcp', [ApiKeys::class]);

        self::assertTrue($known->caller->id !== '' && $known->isAccepted([ApiKeys::class]));
    }

    public function testFindsNobodyBehindASignatureAtAnAddressThatIsNotARoute(): void
    {
        $site = KeySite::inMemory();
        $signed = ['content-type' => 'application/json', ...SigningPartner::of($site)->sign('POST /mcp')];
        $request = new Request('POST', '/mcp', $signed, self::none());

        $known = self::recognition($site->database)->withoutRoute($request, '/mcp', [SignedRequests::class]);

        self::assertSame('', $known->caller->id);
    }

    private static function none(): IncomingBody
    {
        return IncomingBody::of('');
    }

    private static function recognition(TestDatabase $database): CallerRecognition
    {
        return new CallerRecognition(
            new CallerCheck(new SystemClock(), null),
            null,
            new SignedRequests($database->readSide, $database->transaction),
            new ProjectCallers([]),
        );
    }
}
