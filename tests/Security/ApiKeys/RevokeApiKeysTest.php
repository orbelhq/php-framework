<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\ApiKeys;

use PHPUnit\Framework\TestCase;

final class RevokeApiKeysTest extends TestCase
{
    public function testEndsAllTheKeysOfTheCallerAndNoOtherOne(): void
    {
        $site = KeySite::inMemory();
        $token = $site->signIn('ada');
        $keys = [$site->createKey($token), $site->createKey($token), $site->createKey($site->signIn('tom'))];

        self::assertSame(204, $site->call('POST /v1/api-keys/revoke-all', token: $token)->status);

        self::assertSame(['unauthenticated', 'unauthenticated', 'tom'], array_map($site->profile(...), $keys));
        self::assertSame('ada', $site->profile($token));
    }
}
