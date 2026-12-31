<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\Session;

use Orbel\Tests\Redis\TestRedis;
use Orbel\Tests\Security\AccountSite;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RedisSessionListTest extends TestCase
{
    public function testShowsTheSessionsOfTheCallerTheLastOneFirst(): void
    {
        $site = self::site();
        self::signIn($site, 'ada', 'phone');
        self::signIn($site, 'tom', 'tablet');

        $shown = $site->sessions(self::signIn($site, 'ada'));

        self::assertSame([null, 'phone'], array_column($shown, 'deviceName'));
        self::assertSame([true, false], array_column($shown, 'isCurrent'));
        self::assertSame(['password', 'password'], array_column($shown, 'method'));
        self::assertSame(
            ['id', 'deviceName', 'method', 'createdAt', 'expiresAt', 'isCurrent'],
            array_keys($shown[0] ?? []),
        );
    }

    public function testShowsOnePageAtATime(): void
    {
        $site = self::site();
        self::signIn($site, 'ada', 'phone');
        self::signIn($site, 'ada', 'tablet');
        $token = self::signIn($site, 'ada', 'computer');

        [$first, $cursor] = $site->page('limit=2', $token);
        [$second, $end] = $site->page("limit=2&cursor={$cursor}", $token);

        self::assertSame(['computer', 'tablet'], array_column($first, 'deviceName'));
        self::assertSame(['phone'], array_column($second, 'deviceName'));
        self::assertSame('', $end);
    }

    public function testHidesTheSessionsThatAreOver(): void
    {
        $redis = TestRedis::empty();
        $site = AccountSite::inRedis($redis, 'ada');
        self::signIn($site, 'ada', 'opened before the sessions moved here');
        self::signIn($site, 'ada', 'ended by the clock of the server');
        $token = self::signIn($site, 'ada', 'phone');

        self::moveBack($redis, 'createdAt', 'opened before');
        self::moveBack($redis, 'expiresAt', 'ended by');

        self::assertSame(['phone'], array_column($site->sessions($token), 'deviceName'));
    }

    #[TestWith(['1'])]
    #[TestWith(['1767090000000_ada'])]
    public function testRefusesACursorOfAnotherList(string $cursor): void
    {
        $site = self::site();
        $answer = $site->call("GET /v1/sessions?cursor={$cursor}", token: self::signIn($site, 'ada'));

        self::assertSame([422, 'invalid_cursor'], [$answer->status, $answer->errorCode]);
    }

    /** @param string $field one of the two times of a session */
    private static function moveBack(TestRedis $redis, string $field, string $device): void
    {
        foreach ($redis->server->keys('session:*') as $key) {
            $json = $redis->server->get($key);

            if (is_string($json) && str_contains($json, $device)) {
                $redis->server->set($key, str_replace("\"{$field}\":\"20", "\"{$field}\":\"19", $json));
            }
        }
    }

    private static function site(): AccountSite
    {
        return AccountSite::inRedis(TestRedis::empty(), 'ada', 'tom');
    }

    /** Never two of them in the same millisecond. */
    private static function signIn(AccountSite $site, string $name, string $deviceName = ''): string
    {
        usleep(2_000);

        return $site->signIn($name, $deviceName);
    }
}
