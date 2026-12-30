<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Orbel\Http\Message\Request;
use Orbel\Persistence\Row;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Security\AccountSite;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class IdempotencyKeyTest extends TestCase
{
    private const string KEY = '01a2bf1d-e9d1-7391-8617-055f7d613e48';

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsApartTheSameKeyOfTwoUsers(string $server): void
    {
        $site = AccountSite::withUsers($server, 'ada', 'bob');

        $adas = $site->writeNote($site->signIn('ada'), self::KEY);
        $bobs = $site->writeNote($site->signIn('bob'), self::KEY);

        self::assertStringContainsString('"ownerId":"ada"', $adas->response->content);
        self::assertStringContainsString('"ownerId":"bob"', $bobs->response->content);
    }

    public function testRecognizesAUserWhoSignedInAgain(): void
    {
        $site = AccountSite::withUsers('sqlite:', 'ada');

        $first = $site->writeNote($site->signIn('ada'), self::KEY)->response->content;

        self::assertSame($first, $site->writeNote($site->signIn('ada'), self::KEY)->response->content);
    }

    public function testNeverKeepsTheAnswerOfASignIn(): void
    {
        $site = AccountSite::withUsers('sqlite:', 'ada');

        $first = $site->signInWithKey('ada', self::KEY);

        self::assertNotSame($first, $site->signInWithKey('ada', self::KEY));
        self::assertSame([], $site->database->reads()->rows('SELECT key_hash FROM idempotency_keys'));
    }

    public function testHidesTheBodyThatItRecognizes(): void
    {
        $site = AccountSite::withUsers('sqlite:', 'ada');
        $request = new Request('POST', '/v1/notes', [], static fn(): string => AccountSite::NOTE);

        $site->writeNote($site->signIn('ada'), self::KEY);

        $kept = $site->database->reads()->rows('SELECT request_hash FROM idempotency_keys');
        self::assertCount(1, $kept);
        $guess = $request->fingerprint(strlen(AccountSite::NOTE));
        self::assertNotContains($guess, array_map(static fn(Row $row): string => $row->text('request_hash'), $kept));
    }
}
