<?php

declare(strict_types=1);

namespace Orbel\Tests\Config;

use InvalidArgumentException;
use Orbel\Config\CoreSettings;
use Orbel\Observability\Export\ServiceResource;
use Orbel\Tests\Observability\Reader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\DoesNotPerformAssertions;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CoreSettingsTest extends TestCase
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
        new CoreSettings($values)->check();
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
        self::assertSame($expected, new CoreSettings(['PORT' => $given])->port());
    }

    public function testWarnsAboutANameThatIsAlmostRight(): void
    {
        $logs = Reader::ofTheLogs();

        new CoreSettings([...self::SERVER, 'SESION_STORE' => 'database', 'PATH' => '/bin', '123' => ''])
            ->warnAboutMisspelledNames([]);

        $lines = $logs->lines();
        self::assertSame(['settings.unknown'], array_column($lines, 'event.name'));
        self::assertSame(['warn'], array_column($lines, 'level'));
        self::assertSame(['SESION_STORE'], array_column($lines, 'setting.given'));
        self::assertSame(['SESSION_STORE'], array_column($lines, 'setting.expected'));
    }

    public function testReadsTheWebsitesThatCanCallTheApi(): void
    {
        self::assertSame([], new CoreSettings([])->allowedOrigins());
        $given = ['ALLOWED_ORIGINS' => 'https://shop.example.com, http://localhost:5173'];

        self::assertSame(
            ['https://shop.example.com', 'http://localhost:5173'],
            new CoreSettings($given)->allowedOrigins(),
        );
    }

    public function testKeepsIdempotencyKeysOnlyWhenItIsAsked(): void
    {
        self::assertFalse(new CoreSettings([])->stores->keepsKeysInDatabase());
        self::assertTrue(new CoreSettings(['IDEMPOTENCY_STORE' => 'database'])->stores->keepsKeysInDatabase());
    }

    public function testReadsHowLongAndHowManySessions(): void
    {
        $given = new CoreSettings(['SESSION_DAYS' => '365', 'SESSIONS_PER_USER' => '10000']);

        self::assertSame([365, 10_000], [$given->sessionDays(), $given->sessionsPerUser()]);
        self::assertSame([1, 100], [new CoreSettings([])->sessionDays(), new CoreSettings([])->sessionsPerUser()]);
    }

    public function testReadsHowManyDaysACopyStays(): void
    {
        self::assertSame(3_650, new CoreSettings(['BACKUP_DAYS' => '3650'])->backupDays());
        self::assertSame(30, new CoreSettings([])->backupDays());
    }

    public function testReadsHowManyRequestsACallerCanSend(): void
    {
        self::assertSame(20, new CoreSettings(['REQUESTS_PER_MINUTE' => '20'])->requestsPerMinute());
        self::assertSame(600, new CoreSettings([])->requestsPerMinute());
    }

    public function testReadsHowManyPasswordsAnAddressCanTry(): void
    {
        self::assertSame(20, new CoreSettings(['SIGN_INS_PER_IP' => '20'])->signInsPerIp());
        self::assertSame(100, new CoreSettings([])->signInsPerIp());
    }

    public function testReadsTheNewKeyThenTheOldOne(): void
    {
        [$new, $old] = [str_repeat('b', 32), str_repeat('a', 32)];
        $given = base64_encode($new) . ', ' . base64_encode($old);

        self::assertSame([$new, $old], new CoreSettings(['ENCRYPTION_KEY' => $given])->encryptionKeys());
        self::assertSame([], new CoreSettings([])->encryptionKeys());
    }

    #[TestDox('Refuses an ENCRYPTION_KEY with $_dataName, and does not show it')]
    #[TestWith([self::KEY . ','], 'nothing after the comma')]
    #[TestWith([',' . self::KEY], 'nothing before the comma')]
    #[TestWith(['c2hvcnRzaG9ydHNob3J0c2hvcnRzaG9ydHNob3J0'], '30 bytes')]
    #[TestWith(['????????????????????????????????????????????'], 'a text that is not in base64')]
    public function testRefusesAWrongEncryptionKeyWithoutShowingIt(string $given): void
    {
        try {
            new CoreSettings([...self::SERVER, 'ENCRYPTION_KEY' => $given])->check();
            self::fail('It is accepted.');
        } catch (InvalidArgumentException $refusal) {
            self::assertStringStartsWith('ENCRYPTION_KEY', $refusal->getMessage());
            self::assertStringNotContainsString(trim($given, ','), $refusal->getMessage());
        }
    }

    public function testHidesTheFieldsThatTheProjectAdds(): void
    {
        $hidden = new CoreSettings(['LOG_HIDDEN_FIELDS' => 'diagnosis, birth_date'])->observation->logger()->hidden;

        $shown = $hidden->hide(['diagnosis' => 'flu', 'patient.birthDate' => '1990-01-02', 'password' => 'x']);

        self::assertSame(['[redacted]', '[redacted]', '[redacted]'], array_values($shown));
        self::assertSame(['ward' => 'B'], $hidden->hide(['ward' => 'B']));
    }

    public function testNamesTheProgramInTheLogs(): void
    {
        $settings = new CoreSettings(['SERVICE_NAME' => 'shop', 'SERVICE_VERSION' => '1.4.0']);

        $usual = new CoreSettings([]);

        self::assertEquals(
            [new ServiceResource('shop', '1.4.0', 'production'), new ServiceResource('app', 'dev', 'production')],
            [$settings->observation->logger()->service, $usual->observation->logger()->service],
        );
    }

    public function testRefusesAMailServerWithoutASender(): void
    {
        $settings = new CoreSettings([...self::SERVER, 'EMAIL_URL' => 'smtps://mail.example.com']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('EMAIL_FROM');

        $settings->email();
    }

    public function testSendsNoEmailWithoutAMailServer(): void
    {
        self::assertNull(new CoreSettings([...self::SERVER, 'EMAIL_FROM' => 'shop@example.com'])->email());
    }

    #[TestDox('Names $name when its value is "$value", and never shows a secret')]
    #[TestWith(['DATABASE_URL', ''])]
    #[TestWith(['TRUSTED_PROXIES', ''])]
    #[TestWith(['DATABASE_CONNECTIONS', '1001'])]
    #[TestWith(['ALLOWED_PRIVATE_HOSTS', 'secret'])]
    #[TestWith(['IDEMPOTENCY_STORE', 'secret'])]
    #[TestWith(['SESSION_STORE', 'redis'])]
    #[TestWith(['BACKUP_DAYS', 'secret'])]
    #[TestWith(['BACKUP_DAYS', '0'])]
    #[TestWith(['BACKUP_DAYS', '3651'])]
    #[TestWith(['SESSION_DAYS', '366'])]
    #[TestWith(['SESSIONS_PER_USER', '10001'])]
    #[TestWith(['SIGN_INS_PER_IP', '0'])]
    #[TestWith(['REQUESTS_PER_MINUTE', '0'])]
    #[TestWith(['MEMORY_LIMIT', 'secret'])]
    #[TestWith(['PORT', '0'])]
    #[TestWith(['METRICS_PORT', '65536'])]
    #[TestWith(['METRICS_PORT', '8000'])]
    #[TestWith(['PORT', '65536'])]
    #[TestWith(['PORT', 'secret'])]
    #[TestWith(['OPENAPI', 'secret'])]
    #[TestWith(['FILE_STORE', 'secret'])]
    #[TestWith(['SENTRY_DSN', 'secret'])]
    #[TestWith(['OTEL_EXPORTER_OTLP_ENDPOINT', 'secret'])]
    #[TestWith(['LOG_LEVEL', 'secret'])]
    #[TestWith(['LOG_HIDDEN_FIELDS', 'my secret,'])]
    public function testNamesASettingThatIsMissingOrWrong(string $name, string $value): void
    {
        try {
            new CoreSettings([...self::SERVER, $name => $value])->check();
            self::fail("{$name} is accepted.");
        } catch (InvalidArgumentException $refusal) {
            self::assertStringContainsString($name, $refusal->getMessage());
            self::assertStringNotContainsString('secret', $refusal->getMessage());
        }
    }

    public function testShowsTheMetricsToThisMachineOnly(): void
    {
        $settings = new CoreSettings([]);

        self::assertSame(['127.0.0.1', 9_464], [$settings->metricsHost(), $settings->metricsPort()]);
    }

    public function testShowsTheWorkerToThisMachineOnly(): void
    {
        self::assertSame('127.0.0.1:9465', new CoreSettings([])->workerMetricsAddress());
    }

    public function testShowsTheWorkerWhereTheProjectAsks(): void
    {
        $settings = new CoreSettings(['METRICS_HOST' => '10.0.0.2', 'METRICS_WORKER_PORT' => '9500']);

        self::assertSame('10.0.0.2:9500', $settings->workerMetricsAddress());
    }

    public function testPutsAnIpv6AddressBetweenBrackets(): void
    {
        self::assertSame('[::1]:9464', new CoreSettings(['METRICS_HOST' => '::1'])->metricsAddress());
    }
}
