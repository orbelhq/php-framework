<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\Limits;

use Orbel\Routing\Route;
use Orbel\Tests\Http\Server\Site;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Library\SignInWithCard;
use Orbel\Tests\Security\AccountSite;
use PHPUnit\Framework\TestCase;

final class SignInLimitsTest extends TestCase
{
    private const string OTHER_ADDRESS = '203.0.113.8';

    public function testLetOneAddressTryTenPasswordsOfOneUser(): void
    {
        $site = self::site();
        array_map(static fn(): int => self::signIn($site, 'ada'), range(1, 9));

        self::assertSame([201, 429, 201, 201], [
            self::signIn($site, 'Ada '),
            self::signIn($site, 'ada'),
            self::signIn($site, 'tom'),
            self::signIn($site->from(self::OTHER_ADDRESS), 'ada'),
        ]);
    }

    public function testLetOneAddressTryTheUsersThatTheProjectAccepts(): void
    {
        $site = self::site();
        array_map(static fn(int $number): int => self::signIn($site, "user {$number}"), range(1, 12));

        self::assertSame([429, 201], [
            self::signIn($site, 'ada'),
            self::signIn($site->from(self::OTHER_ADDRESS), 'ada'),
        ]);
    }

    public function testKeepTheAddressForTheOtherUsers(): void
    {
        $site = self::site();
        array_map(static fn(): int => self::signIn($site, 'ada'), range(1, 30));

        self::assertSame([201, 201, 429], [
            self::signIn($site, 'tom'),
            self::signIn($site, 'eve'),
            self::signIn($site, 'max'),
        ]);
    }

    public function testCountTheTriesOfEveryRouteTogether(): void
    {
        $site = self::site();
        array_map(static fn(): int => self::signIn($site, 'ada'), range(1, 10));

        self::assertSame(429, self::signIn($site, 'ada', '/v1/badge-sessions'));
    }

    public function testStartAgainFifteenMinutesAfterTheFirstTry(): void
    {
        $site = self::site();
        self::signIn($site, 'ada');
        $site->clock->advance('14 minutes');
        array_map(static fn(): int => self::signIn($site, 'ada'), range(1, 10));
        $refused = self::signIn($site, 'ada');
        $site->clock->advance('1 minute');

        self::assertSame([429, 201], [$refused, self::signIn($site, 'ada')]);
    }

    public function testAreSaidExceptWhatRemainsForOneUser(): void
    {
        $headers = self::site()->call('POST /v1/sessions', '{"card":"ada"}')->headers;

        self::assertStringEndsWith(
            '"10 per 15 minutes per card and ip";q=10;w=900, "12 per 15 minutes per ip";q=12;w=900',
            $headers['RateLimit-Policy'] ?? '',
        );
        self::assertStringEndsWith(';w=60, "12 per 15 minutes per ip";a=11;w=900', $headers['RateLimit'] ?? '');
    }

    public function testAcceptWhatTheProjectSets(): void
    {
        $headers = AccountSite::withBadges()->call('POST /v1/badge-sessions', '{"badge":"ada"}')->headers;

        self::assertStringContainsString('"7000 per 15 minutes per ip"', $headers['RateLimit-Policy'] ?? '');
    }

    /** A site accepts 12 tries from one address. */
    private static function site(): Site
    {
        return new Site(static fn(): array => [
            Route::post('/v1/sessions', SignInWithCard::class, 201)->public()->limitSignInAttempts('card'),
            Route::post('/v1/badge-sessions', SignInWithCard::class, 201)->public()->limitSignInAttempts('card'),
        ], TestDatabase::withCrates('sqlite:'));
    }

    private static function signIn(Site $site, string $user, string $path = '/v1/sessions'): int
    {
        return $site->call("POST {$path}", "{\"card\":\"{$user}\"}")->status;
    }
}
