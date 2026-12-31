<?php

declare(strict_types=1);

namespace Orbel\Tests\Config;

use InvalidArgumentException;
use Orbel\Config\EmailSettings;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class EmailSettingsTest extends TestCase
{
    private const string FROM = 'shop@example.com';

    public function testReadsTheServer(): void
    {
        $settings = EmailSettings::of('smtps://shop%40example.com:p%2Fss@Mail.Example.com:2465', self::FROM);

        self::assertSame(
            ['smtps://mail.example.com:2465', 'mail.example.com:2465', 'shop@example.com', 'p/ss'],
            [$settings->url, $settings->hostAndPort, $settings->user, $settings->password],
        );
    }

    #[TestWith(['smtps', 'mail.example.com:465'])]
    #[TestWith(['smtp', 'mail.example.com:587'])]
    public function testKnowsTheUsualPorts(string $scheme, string $expected): void
    {
        self::assertSame($expected, EmailSettings::of("{$scheme}://mail.example.com", self::FROM)->hostAndPort);
    }

    #[TestWith(['mail.example.com'], 'no scheme')]
    #[TestWith(['https://mail.example.com'], 'another protocol')]
    #[TestWith(['smtps://shop:p@ss@mail.example.com'], 'a password that is not encoded')]
    #[TestWith(['smtps://mail.example.com/shop'], 'a path')]
    #[TestWith(['smtps://mail.example.com:99999'], 'a port that does not exist')]
    public function testRefusesAnotherAddress(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/\AEMAIL_URL is written like (?!.*p@ss)/');

        EmailSettings::of($url, self::FROM);
    }
}
