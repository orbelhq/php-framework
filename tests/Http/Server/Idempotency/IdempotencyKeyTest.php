<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Idempotency;

use Orbel\Http\Message\IncomingBody;
use Orbel\Http\Message\Request;
use Orbel\Persistence\Row;
use Orbel\Routing\Route;
use Orbel\Tests\Http\Server\Site;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Routing\Library\AddBook;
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

        self::assertStringContainsString('"ownerId":"ada"', $adas->content);
        self::assertStringContainsString('"ownerId":"bob"', $bobs->content);
    }

    public function testRecognizesAUserWhoSignedInAgain(): void
    {
        $site = AccountSite::withUsers('sqlite:', 'ada');

        $first = $site->writeNote($site->signIn('ada'), self::KEY)->content;

        self::assertSame($first, $site->writeNote($site->signIn('ada'), self::KEY)->content);
    }

    public function testRecognizesAnotherValueOfAHeaderThatGivesAField(): void
    {
        $routes = static fn(): Route => Route::post('/v1/books', AddBook::class, 201)
            ->public()
            ->header('X-Shelf', 'shelf');
        $site = new Site($routes, TestDatabase::withCrates('sqlite:'));
        $add = static fn(string $shelf): int => $site->call(
            'POST /v1/books',
            '{"title":"Dune"}',
            ['idempotency-key' => self::KEY, 'x-shelf' => $shelf],
        )->status;

        self::assertSame([201, 201, 422], [$add('1'), $add('1'), $add('2')]);
    }

    public function testHidesTheBodyThatItRecognizes(): void
    {
        $site = AccountSite::withUsers('sqlite:', 'ada');
        $request = new Request('POST', '/v1/notes', [], IncomingBody::of(AccountSite::NOTE));

        $site->writeNote($site->signIn('ada'), self::KEY);

        $kept = $site->database->reads()->rows('SELECT request_hash FROM idempotency_keys');
        self::assertCount(1, $kept);
        $guess = $request->fingerprint([], [AccountSite::NOTE]);
        self::assertNotContains($guess, array_map(static fn(Row $row): string => $row->text('request_hash'), $kept));
    }
}
