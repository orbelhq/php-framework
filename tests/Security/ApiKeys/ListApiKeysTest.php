<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\ApiKeys;

use Orbel\Application\Caller;
use Orbel\Application\PageRequest;
use Orbel\Clock\SystemClock;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Persistence\Reads;
use Orbel\Security\ApiKeys\ApiKeyView;
use Orbel\Security\ApiKeys\ListApiKeys;
use Orbel\Tests\Persistence\CountedSource;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ListApiKeysTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testShowsTheKeysOfTheCallerWithoutTheirSecret(string $server): void
    {
        $site = new KeySite(TestDatabase::empty($server));
        $token = $site->signIn('ada');
        $site->createKey($token);
        $site->createKey($site->signIn('tom'));

        $page = $site->call('GET /v1/api-keys', token: $token)->content;

        self::assertStringMatchesFormat(
            '{"items":[{"id":"%x-%x-%x-%x-%x","name":"Till","expiresAt":"%s","lastUsedAt":null}],"nextCursor":null}',
            $page,
        );
    }

    public function testHidesTheKeysThatAreOver(): void
    {
        $site = KeySite::inMemory();
        $token = $site->signIn('ada');
        $site->createKey($token);
        $site->database->prepare("UPDATE api_keys SET expires_at = '{$site->database->hoursAgo(1)}'");

        self::assertSame(
            '{"items":[],"nextCursor":null}',
            $site->call('GET /v1/api-keys', token: $token)->content,
        );
    }

    #[TestWith([10, 10], '10 keys')]
    #[TestWith([1_000, 100], '1,000 keys')]
    public function testAsksOneQuestionWhateverTheNumberOfKeys(int $keys, int $shown): void
    {
        $base = TestDatabase::withCrates('sqlite:');
        KeySite::addKeys($base, $keys);
        $source = new CountedSource($base->readSide);
        $reads = new Reads($source, $base->connection->engine, new Mappings([ApiKeyView::class]));

        $page = new ListApiKeys($reads)->run(
            new Caller(new SystemClock()->now(), 'ada'),
            new PageRequest(PageRequest::MAX),
        );

        self::assertSame([$shown, 1], [count($page->items), $source->statements]);
    }
}
