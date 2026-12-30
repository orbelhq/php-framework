<?php

declare(strict_types=1);

namespace Orbel\Tests\Config;

use InvalidArgumentException;
use Orbel\Config\Settings;
use Orbel\Observability\ServiceResource;
use Orbel\Tests\Observability\Reader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SettingsTest extends TestCase
{
    /** 32 times the letter a. */
    private const string KEY = 'YWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWFhYWE=';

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

    public function testWarnsAboutANameThatIsAlmostRight(): void
    {
        $logs = Reader::ofTheLogs();

        new Settings([...self::SERVER, 'SESION_STORE' => 'database', 'PATH' => '/bin', '123' => ''])->check();

        $lines = $logs->lines();
        self::assertSame(['settings.unknown'], array_column($lines, 'event.name'));
        self::assertSame(['warn'], array_column($lines, 'level'));
        self::assertSame(['SESION_STORE'], array_column($lines, 'setting.given'));
        self::assertSame(['SESSION_STORE'], array_column($lines, 'setting.expected'));
    }

    public function testWarnsBeforeItRefusesWhatIsMissing(): void
    {
        $logs = Reader::ofTheLogs();

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('DATABASE_URL is missing');

        try {
            new Settings(['DATABSE_URL' => 'sqlite:data/app.db'])->check();
        } finally {
            self::assertSame(['DATABASE_URL'], array_column($logs->lines(), 'setting.expected'));
        }
    }

    public function testReadsTheWebsitesThatCanCallTheApi(): void
    {
        self::assertSame([], new Settings([])->allowedOrigins());
        self::assertSame(
            ['https://shop.example.com', 'http://localhost:5173'],
            new Settings(['ALLOWED_ORIGINS' => 'https://shop.example.com, http://localhost:5173'])->allowedOrigins(),
        );
    }

    public function testKeepsIdempotencyKeysOnlyWhenItIsAsked(): void
    {
        self::assertFalse(new Settings([])->isIdempotencyEnabled());
        self::assertTrue(new Settings(['IDEMPOTENCY_STORE' => 'database'])->isIdempotencyEnabled());
    }

    public function testReadsHowLongAndHowManySessions(): void
    {
        $given = new Settings(['SESSION_DAYS' => '365', 'SESSIONS_PER_USER' => '10000']);

        self::assertSame([365, 10_000], [$given->sessionDays(), $given->sessionsPerUser()]);
        self::assertSame([1, 100], [new Settings([])->sessionDays(), new Settings([])->sessionsPerUser()]);
    }

    public function testReadsHowManyRequestsACallerCanSend(): void
    {
        self::assertSame(20, new Settings(['REQUESTS_PER_MINUTE' => '20'])->requestsPerMinute());
        self::assertSame(600, new Settings([])->requestsPerMinute());
    }

    public function testReadsHowManyPasswordsAnAddressCanTry(): void
    {
        self::assertSame(20, new Settings(['SIGN_INS_PER_IP' => '20'])->signInsPerIp());
        self::assertSame(100, new Settings([])->signInsPerIp());
    }

    public function testReadsTheNewKeyThenTheOldOne(): void
    {
        [$new, $old] = [str_repeat('b', 32), str_repeat('a', 32)];
        $given = base64_encode($new) . ', ' . base64_encode($old);

        self::assertSame([$new, $old], new Settings(['ENCRYPTION_KEY' => $given])->encryptionKeys());
        self::assertSame([], new Settings([])->encryptionKeys());
    }

    #[TestDox('Refuses an ENCRYPTION_KEY with $_dataName, and does not show it')]
    #[TestWith([self::KEY . ','], 'nothing after the comma')]
    #[TestWith([',' . self::KEY], 'nothing before the comma')]
    #[TestWith(['c2hvcnRzaG9ydHNob3J0c2hvcnRzaG9ydHNob3J0'], '30 bytes')]
    #[TestWith(['????????????????????????????????????????????'], 'a text that is not in base64')]
    public function testRefusesAWrongEncryptionKeyWithoutShowingIt(string $given): void
    {
        try {
            new Settings([...self::SERVER, 'ENCRYPTION_KEY' => $given])->check();
            self::fail('It is accepted.');
        } catch (InvalidArgumentException $refusal) {
            self::assertStringStartsWith('ENCRYPTION_KEY', $refusal->getMessage());
            self::assertStringNotContainsString(trim($given, ','), $refusal->getMessage());
        }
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
    #[TestWith(['SESSION_STORE', 'redis'])]
    #[TestWith(['SESSION_DAYS', '366'])]
    #[TestWith(['SESSIONS_PER_USER', '10001'])]
    #[TestWith(['SIGN_INS_PER_IP', '0'])]
    #[TestWith(['RATE_LIMIT_STORE', 'redis'])]
    #[TestWith(['REQUESTS_PER_MINUTE', '0'])]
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
