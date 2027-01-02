<?php

declare(strict_types=1);

namespace Orbel\Tests\Config;

use InvalidArgumentException;
use Orbel\Config\SettingName;
use Orbel\Config\SettingValues;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class SettingValuesTest extends TestCase
{
    #[DataProvider('addresses')]
    public function testRefusesAnotherValueAfterAnAddressWithoutShowingIt(SettingName $name, string $address): void
    {
        try {
            new SettingValues([$name->value => "{$address} secret"])->text($name);
            self::fail('Two values are accepted.');
        } catch (InvalidArgumentException $refusal) {
            self::assertStringContainsString($name->value, $refusal->getMessage());
            self::assertStringNotContainsString('secret', $refusal->getMessage());
        }
    }

    /** @return iterable<string, array{SettingName, string}> */
    public static function addresses(): iterable
    {
        yield 'the database' => [SettingName::DatabaseUrl, 'mysql://ann:p@db/shop'];
        yield 'its replica' => [SettingName::DatabaseReplicaUrl, 'postgresql://ann:p@db/shop'];
        yield 'the mail server' => [SettingName::EmailUrl, 'smtps://mail.example.com'];
        yield 'Memcached' => [SettingName::MemcachedUrl, 'memcached://cache'];
        yield 'the traces' => [SettingName::OtlpEndpoint, 'https://otlp.example.com:4318/'];
        yield 'Redis' => [SettingName::RedisUrl, 'redis://cache'];
        yield 'the bucket' => [SettingName::S3Url, 'https://s3.example.com/'];
        yield 'the failures' => [SettingName::SentryDsn, 'https://k1@sentry.example.com/42'];
    }

    #[TestWith(["redis://cache\tsecret"], 'a tab')]
    #[TestWith(["redis://cache\nsecret"], 'a new line')]
    #[TestWith(["redis://cache\u{a0}secret"], 'the space of a web page')]
    #[TestWith(["redis://cache\u{200b}secret"], 'a space without width')]
    #[TestWith(["redis://cache\x07secret"], 'a control character')]
    #[TestWith(["redis://cache\xff"], 'not UTF-8')]
    #[TestWith(["sqlite:data/app.db\r"], 'the end of a line of Windows')]
    public function testRefusesWhatNobodySeesInAnAddress(string $address): void
    {
        $this->expectException(InvalidArgumentException::class);

        new SettingValues(['DATABASE_URL' => $address])->text(SettingName::DatabaseUrl);
    }

    public function testAcceptsASpaceInTheNameOfAFile(): void
    {
        $values = new SettingValues(['DATABASE_URL' => 'sqlite:my shop/app.db']);

        self::assertSame('sqlite:my shop/app.db', $values->text(SettingName::DatabaseUrl));
    }

    public function testAcceptsASpaceInWhatIsNotAnAddress(): void
    {
        $values = new SettingValues(['EMAIL_FROM' => 'The shop <shop@example.com>']);

        self::assertSame('The shop <shop@example.com>', $values->text(SettingName::EmailFrom));
    }
}
