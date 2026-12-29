<?php

declare(strict_types=1);

namespace Orbel\Tests\Config;

use InvalidArgumentException;
use Orbel\Config\Settings;
use Orbel\Observability\ServiceResource;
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

    #[DoesNotPerformAssertions]
    public function testAcceptsAServerAndTheMachineOfADeveloper(): void
    {
        new Settings(self::SERVER)->check();
        new Settings(['ENVIRONMENT' => 'local'])->check();
    }

    public function testHidesTheFieldsThatTheProjectAdds(): void
    {
        $hidden = new Settings(['LOG_HIDDEN_FIELDS' => 'diagnosis, birth_date'])->hiddenFields();

        $shown = $hidden->hide(['diagnosis' => 'flu', 'patient.birthDate' => '1990-01-02', 'password' => 'x']);

        self::assertSame(['[redacted]', '[redacted]', '[redacted]'], array_values($shown));
        self::assertSame(['ward' => 'B'], $hidden->hide(['ward' => 'B']));
    }

    public function testNamesTheProgramInTheLogs(): void
    {
        $settings = new Settings(['SERVICE_NAME' => 'shop', 'SERVICE_VERSION' => '1.4.0']);

        self::assertEquals(new ServiceResource('shop', '1.4.0', 'production'), $settings->program());
        self::assertEquals(new ServiceResource('app', 'dev', 'production'), new Settings([])->program());
    }

    #[TestDox('Names $name when its value is $value')]
    #[TestWith(['DATABASE_URL', ''])]
    #[TestWith(['DATABASE_URL', 'oracle://ann:secret@db/shop'])]
    #[TestWith(['TRUSTED_PROXIES', ''])]
    #[TestWith(['TRUSTED_PROXIES', 'proxy.example'])]
    #[TestWith(['TRUSTED_PROXIES', '10.0.0.0/33'])]
    #[TestWith(['TRUSTED_PROXIES', '10.0.0.0/8,'])]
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
