<?php

declare(strict_types=1);

namespace Orbel\Tests\Config;

use InvalidArgumentException;
use Orbel\Config\Settings;
use Orbel\Observability\ServiceResource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    private const array SERVER = [
        'DATABASE_URL' => 'postgresql://ann:secret@db/shop',
        'TRUSTED_PROXIES' => '10.0.0.0/8, 2001:db8::/32,192.0.2.1',
    ];

    /** @param array<string, string> $values */
    #[DoesNotPerformAssertions]
    #[DataProvider('rightSettings')]
    public function testStartsWithRightSettings(array $values): void
    {
        new Settings($values)->check();
    }

    /** @return iterable<string, array{array<string, string>}> */
    public static function rightSettings(): iterable
    {
        yield 'the machine of a developer' => [['ENVIRONMENT' => 'local', 'DATABASE_URL' => 'sqlite:data/app.db']];
        yield 'PostgreSQL' => [self::SERVER];
        yield 'MySQL' => [[...self::SERVER, 'DATABASE_URL' => 'mysql://ann:secret@db/shop']];
        yield 'SQLite' => [[...self::SERVER, 'DATABASE_URL' => 'sqlite:/data/shop.db']];
        yield 'no proxy' => [[...self::SERVER, 'TRUSTED_PROXIES' => 'none']];
        yield 'one address of IPv6' => [[...self::SERVER, 'TRUSTED_PROXIES' => '2001:db8::1/128']];
    }

    #[TestWith(['', 8_000])]
    #[TestWith(['1', 1])]
    #[TestWith(['65535', 65_535])]
    public function testReadsThePort(string $given, int $expected): void
    {
        self::assertSame($expected, new Settings(['PORT' => $given])->port());
    }

    public function testKeepsIdempotencyKeysOnlyWhenItIsAsked(): void
    {
        self::assertFalse(new Settings([])->isIdempotencyEnabled());
        self::assertTrue(new Settings(['IDEMPOTENCY_STORE' => 'database'])->isIdempotencyEnabled());
    }

    public function testHidesTheFieldsThatTheProjectAdds(): void
    {
        $hidden = new Settings(['LOG_HIDDEN_FIELDS' => 'diagnosis, birth_date'])->logger()->hidden;

        $shown = $hidden->hide(['diagnosis' => 'flu', 'patient.birthDate' => '1990-01-02', 'password' => 'x']);

        self::assertSame(['[redacted]', '[redacted]', '[redacted]'], array_values($shown));
        self::assertSame(['ward' => 'B'], $hidden->hide(['ward' => 'B']));
    }

    public function testNamesTheProgramInTheLogs(): void
    {
        $settings = new Settings(['SERVICE_NAME' => 'shop', 'SERVICE_VERSION' => '1.4.0']);

        self::assertEquals(new ServiceResource('shop', '1.4.0', 'production'), $settings->logger()->service);
        self::assertEquals(new ServiceResource('app', 'dev', 'production'), new Settings([])->logger()->service);
    }

    #[TestDox('Names $name when its value is $value')]
    #[TestWith(['DATABASE_URL', ''])]
    #[TestWith(['TRUSTED_PROXIES', ''])]
    #[TestWith(['DATABASE_CONNECTIONS', '1001'])]
    #[TestWith(['ALLOWED_PRIVATE_HOSTS', 'db.internal'])]
    #[TestWith(['IDEMPOTENCY_STORE', 'redis'])]
    #[TestWith(['IDEMPOTENCY_STORE', 'memory'])]
    #[TestWith(['PORT', '0'])]
    #[TestWith(['PORT', '65536'])]
    #[TestWith(['PORT', 'web'])]
    #[TestWith(['LOG_LEVEL', 'loud'])]
    #[TestWith(['LOG_HIDDEN_FIELDS', 'birth date,'])]
    public function testNamesASettingThatIsMissingOrWrong(string $name, string $value): void
    {
        try {
            new Settings([...self::SERVER, $name => $value])->check();
            self::fail("{$name} is accepted.");
        } catch (InvalidArgumentException $refusal) {
            self::assertStringContainsString($name, $refusal->getMessage());
            self::assertStringNotContainsString('secret', $refusal->getMessage());
        }
    }
}
