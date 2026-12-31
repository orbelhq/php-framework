<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\Session;

use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Redis\TestRedis;
use Orbel\Tests\Security\AccountSite;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class EndSessionTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEndsAnotherSessionOfTheCaller(string $server): void
    {
        $site = AccountSite::withUsers($server, 'ada');
        [$phone, $computer] = [$site->signIn('ada', 'phone'), $site->signIn('ada')];

        self::assertSame(204, $site->status(self::requestFor('phone', $site, $computer), $computer));

        self::assertSame(401, $site->status('GET /v1/sessions', $phone));
        self::assertSame(200, $site->status('GET /v1/sessions', $computer));
    }

    public function testDoesNotFindTheSessionOfSomebodyElse(): void
    {
        $site = AccountSite::withUsers('sqlite:', 'ada', 'tom');
        $phone = $site->signIn('ada', 'phone');

        $response = $site->call(self::requestFor('phone', $site, $phone), token: $site->signIn('tom'));

        self::assertSame([404, 'session_not_found'], [$response->status, $response->errorCode]);
        self::assertSame(200, $site->status('GET /v1/sessions', $phone));
    }

    public function testSaysItInTheLogs(): void
    {
        $site = AccountSite::withUsers('sqlite:', 'ada');
        $token = $site->signIn('ada', 'phone');
        $request = self::requestFor('phone', $site, $token);
        $logs = Reader::ofTheLogs();

        $site->call($request, token: $token);

        self::assertSame(['authn_token_revoked'], array_column($logs->lines(), 'event.name'));
    }

    public function testEndsOneSessionOfTheCallerAndNoneOfSomebodyElseInRedis(): void
    {
        $redis = TestRedis::empty();
        $site = AccountSite::inRedis($redis, 'ada', 'tom');
        [$phone, $tablet] = [$site->signIn('ada', 'phone'), $site->signIn('tom', 'tablet')];
        $id = $site->sessions($phone)[0]['id'] ?? null;
        $request = 'DELETE /v1/sessions/' . (is_string($id) ? $id : '');

        self::assertSame(404, $site->status($request, $tablet));
        self::assertSame(200, $site->status('GET /v1/sessions', $phone));
        self::assertSame(204, $site->status($request, $phone));
        self::assertSame(401, $site->status('GET /v1/sessions', $phone));
    }

    private static function requestFor(string $device, AccountSite $site, string $token): string
    {
        $isIt = static fn(array $session): bool => ($session['deviceName'] ?? null) === $device;
        $id = array_find($site->sessions($token), $isIt)['id'] ?? null;

        return 'DELETE /v1/sessions/' . (is_string($id) ? $id : self::fail('No session.'));
    }
}
