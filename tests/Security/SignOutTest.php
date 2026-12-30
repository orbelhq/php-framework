<?php

declare(strict_types=1);

namespace Orbel\Tests\Security;

use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use PHPUnit\Framework\Attributes\DataProviderExternal;
use PHPUnit\Framework\TestCase;

final class SignOutTest extends TestCase
{
    #[DataProviderExternal(TestDatabase::class, 'servers')]
    public function testEndsOnlyTheSessionThatAsks(string $server): void
    {
        $site = AccountSite::withUsers($server, 'ada');
        [$phone, $computer] = [$site->signIn('ada'), $site->signIn('ada')];

        self::assertSame(204, $site->status('DELETE /v1/sessions/current', $phone));

        self::assertSame(401, $site->status('GET /v1/sessions', $phone));
        self::assertSame(200, $site->status('GET /v1/sessions', $computer));
    }

    public function testSaysItInTheLogs(): void
    {
        $site = AccountSite::withUsers('sqlite:', 'ada');
        $token = $site->signIn('ada');
        $logs = Reader::ofTheLogs();

        $site->call('DELETE /v1/sessions/current', token: $token);

        $line = $logs->lines()[0] ?? [];
        self::assertSame(
            ['authn_token_revoked', 'ada', '203.0.113.7'],
            [$line['event.name'] ?? '', $line['user.id'] ?? '', $line['client.address'] ?? ''],
        );
    }
}
