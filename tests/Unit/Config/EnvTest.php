<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Config;

use InvalidArgumentException;
use Orbel\Config\Env;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class EnvTest extends TestCase
{
    public function testSpacesQuotesCommentsAndEqualSignsAreRead(): void
    {
        $contents = "  # PORT=1\n  NAME = ' Ada ' \nURL=https://example.com/?a=b\nnot a variable\n#=\n";

        self::assertSame(['NAME' => ' Ada ', 'URL' => 'https://example.com/?a=b'], Env::parse($contents));
    }

    public function testTheProcessEnvironmentWinsOverTheFile(): void
    {
        $file = self::file("ORBEL_ENV_TEST=from-file\nORBEL_ENV_ONLY_FILE=kept\n");
        putenv('ORBEL_ENV_TEST=from-process');

        try {
            $env = Env::load($file);
        } finally {
            putenv('ORBEL_ENV_TEST');
            unlink($file);
        }

        self::assertSame('from-process', $env->get('ORBEL_ENV_TEST'));
        self::assertSame('kept', $env->get('ORBEL_ENV_ONLY_FILE'));
    }

    public function testBooleansIgnoreLetterCaseAndAreFalseWhenMissing(): void
    {
        $env = new Env(['A' => 'TRUE', 'B' => 'Yes', 'C' => 'off']);

        self::assertTrue($env->bool('A'));
        self::assertTrue($env->bool('B'));
        self::assertFalse($env->bool('C'));
        self::assertFalse($env->bool('MISSING'));
    }

    public function testIntegersFallBackToTheirDefaultWhenMissingOrNotANumber(): void
    {
        $env = new Env(['PORT' => '8080', 'WORD' => 'many']);

        self::assertSame(8080, $env->int('PORT'));
        self::assertSame(0, $env->int('MISSING'));
        self::assertSame(5, $env->int('WORD', 5));
    }

    public function testAPathOfThisMachineIsRead(): void
    {
        $env = new Env(['STORAGE_PATH' => '/srv/api/storage', 'DB_DATABASE' => 'C:\\data\\api.sqlite']);

        self::assertSame('/srv/api/storage', $env->path('STORAGE_PATH'));
        self::assertSame('C:\\data\\api.sqlite', $env->path('DB_DATABASE'));
        self::assertSame('../default', $env->path('MISSING', '../default'));
        self::assertSame(':memory:', new Env(['DB_DATABASE' => ':memory:'])->path('DB_DATABASE'));
    }

    #[TestWith(['https://example.com/storage'])]
    #[TestWith(['/srv/../etc'])]
    #[TestWith(['C:\\data\\..\\secrets'])]
    #[TestWith(["/srv/api\0.php"])]
    #[TestWith(['data:text/plain,hi'])]
    #[TestWith(['PHAR:///srv/api.phar'])]
    #[TestWith(['//host/share/storage'])]
    #[TestWith(['\\\\host\\share\\storage'])]
    public function testAPathThatIsAUrlOrClimbsOutIsRefused(string $path): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('STORAGE_PATH must be a path of this machine, not "');
        new Env(['STORAGE_PATH' => $path])->path('STORAGE_PATH');
    }

    #[TestWith(['db'])]
    #[TestWith(['db.example.com'])]
    #[TestWith(['10.0.0.5'])]
    #[TestWith(['::1'])]
    #[TestWith(['db_primary'])]
    #[TestWith(['DB.Example.COM'])]
    public function testAHostNameOrAnIpAddressIsRead(string $host): void
    {
        self::assertSame($host, new Env(['DB_HOST' => $host])->host('DB_HOST'));
        self::assertSame('127.0.0.1', new Env([])->host('DB_HOST', '127.0.0.1'));
    }

    #[TestWith(['db.example.com/path'])]
    #[TestWith(['user@db'])]
    #[TestWith(['db.'])]
    #[TestWith(['-db'])]
    #[TestWith(["db\n"])]
    #[TestWith([''])]
    public function testAnythingElseIsNoHost(string $host): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(
            sprintf('DB_HOST must be a host name or an IP address, not "%s".', $host),
        ));
        new Env(['DB_HOST' => $host])->host('DB_HOST');
    }

    public function testAListOfHostsIsRead(): void
    {
        $env = new Env(['APP_HOSTS' => 'api.example.com, 192.0.2.1,,2001:db8::1 ']);

        self::assertSame(['api.example.com', '192.0.2.1', '2001:db8::1'], $env->hosts('APP_HOSTS'));
        self::assertSame([], $env->hosts('OTHER_HOSTS'));
    }

    #[TestWith(['https://api.example.com'])]
    #[TestWith(['api.example.com:8000'])]
    #[TestWith(['*.example.com'])]
    public function testAnEntryThatIsNoHostIsRefused(string $entry): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(
            sprintf('APP_HOSTS must be a host name or an IP address, not "%s".', $entry),
        ));
        new Env(['APP_HOSTS' => 'localhost,' . $entry])->hosts('APP_HOSTS');
    }

    private static function file(string $contents): string
    {
        $file = tempnam(sys_get_temp_dir(), 'orbel-env-');
        self::assertIsString($file);
        file_put_contents($file, $contents);

        return $file;
    }
}
