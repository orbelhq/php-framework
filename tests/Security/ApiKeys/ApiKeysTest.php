<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\ApiKeys;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Security\ApiKeys\ApiKeys;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class ApiKeysTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEndsTheKeysOfAUserWhomTheProjectSuspends(string $server): void
    {
        $site = new KeySite(TestDatabase::empty($server));
        $token = $site->signIn('ada');
        $key = $site->createKey($token);
        $logs = Reader::ofTheLogs();

        self::assertSame(204, $site->call('POST /v1/users/ada/suspend', '{}', $token)->status);

        self::assertSame(['unauthenticated', 'unauthenticated'], [$site->profile($key), $site->profile($token)]);
        self::assertContains('The API keys of a user were ended', array_column($logs->lines(), 'message'));
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testLetsNoKeyBeCreatedUntilTheyAreEnded(string $server): void
    {
        $site = new KeySite(TestDatabase::empty($server));
        $token = $site->signIn('ada');
        $other = $site->database->again()->transaction;

        $created = $other->run(static function () use ($other, $site, $token): OutgoingResponse {
            new ApiKeys($other)->revokeAll('ada');

            return $site->call('POST /v1/api-keys', '{"name":"Till"}', $token);
        });

        self::assertSame([503, 'busy'], [$created->status, $created->errorCode]);
    }

    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testKeepsThemWhenTheActionIsRefused(string $server): void
    {
        $site = new KeySite(TestDatabase::empty($server));
        $token = $site->signIn('ada');
        $key = $site->createKey($token);

        self::assertSame(409, $site->call('POST /v1/users/ada/suspend', '{"isRefused":true}', $token)->status);

        self::assertSame('ada', $site->profile($key));
    }
}
