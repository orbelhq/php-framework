<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\ApiKeys;

use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class RevokeApiKeyTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEndsOneKeyAtOnce(string $server): void
    {
        $site = new KeySite(TestDatabase::empty($server));
        $token = $site->signIn('ada');
        $created = $site->call('POST /v1/api-keys', '{"name":"Till"}', $token);
        $other = $site->createKey($token);
        $logs = Reader::ofTheLogs();

        $answer = $site->call("DELETE /v1/api-keys/{$site->field('id', $created)}", token: $token);

        self::assertSame(204, $answer->status);
        self::assertSame(['authn_token_revoked'], array_column($logs->lines(), 'event.name'));
        self::assertSame('unauthenticated', $site->profile($site->field('key', $created)));
        self::assertSame('ada', $site->profile($other));
    }

    public function testDoesNotSayThatAnotherUserHasThisKey(): void
    {
        $site = KeySite::inMemory();
        $created = $site->call('POST /v1/api-keys', '{"name":"Till"}', $site->signIn('ada'));

        $answer = $site->call("DELETE /v1/api-keys/{$site->field('id', $created)}", token: $site->signIn('tom'));

        self::assertSame([404, 'api_key_not_found'], [$answer->status, $answer->errorCode]);
        self::assertSame('ada', $site->profile($site->field('key', $created)));
    }
}
