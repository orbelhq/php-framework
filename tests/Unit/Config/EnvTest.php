<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Config;

use InvalidArgumentException;
use Orbel\Config\Env;
use Orbel\Tests\Fixtures\EnvFile;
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
        $file = EnvFile::write("ORBEL_ENV_TEST=from-file\nORBEL_ENV_ONLY_FILE=kept\n");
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

    #[TestWith(['production # live', 'production'])]
    #[TestWith([' # nothing', ''])]
    #[TestWith(["a \t# b # c", 'a'])]
    #[TestWith(['a#b', 'a#b'])]
    #[TestWith(['#fff', '#fff'])]
    #[TestWith(['"a # b"', 'a # b'])]
    #[TestWith(["'a # b' # c", 'a # b'])]
    #[TestWith(['"a" # say "b"', 'a'])]
    #[TestWith(['"it\'s"', "it's"])]
    #[TestWith(['"a" b', '"a" b'])]
    #[TestWith(['"a" "b"', '"a" "b"'])]
    #[TestWith(['"a # b" c', '"a'])]
    #[TestWith(['"', '"'])]
    public function testACommentIsNotPartOfAValue(string $text, string $value): void
    {
        self::assertSame(['NAME' => $value], Env::parse("NAME={$text}\n"));
    }

    public function testABooleanIsReadInAnyCase(): void
    {
        foreach (['1', 'TRUE', 'Yes', 'on'] as $value) {
            self::assertTrue(new Env(['A' => $value])->bool('A'), $value);
        }

        foreach (['0', 'FALSE', 'No', 'off'] as $value) {
            self::assertFalse(new Env(['A' => $value])->bool('A', default: true), $value);
        }
    }

    public function testAMissingOrEmptyVariableHasItsDefault(): void
    {
        $env = new Env(['EMPTY' => '']);

        self::assertSame([false, true], [$env->bool('MISSING'), $env->bool('EMPTY', default: true)]);
        self::assertSame([0, 5], [$env->int('MISSING'), $env->int('EMPTY', 5)]);
    }

    public function testABooleanOfAnotherValueIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('APP_DEBUG must be true or false, not "ture".'));
        new Env(['APP_DEBUG' => 'ture'])->bool('APP_DEBUG');
    }

    public function testAnIntegerIsRead(): void
    {
        self::assertSame([8080, -1], [new Env(['A' => '8080'])->int('A'), new Env(['A' => '-1'])->int('A')]);
    }

    #[TestWith(['many'])]
    #[TestWith(['1.5'])]
    #[TestWith(['60 s'])]
    #[TestWith(['007'])]
    public function testAnotherValueThanAnIntegerIsRefused(string $value): void
    {
        $this->expectExceptionObject(
            new InvalidArgumentException(sprintf('THROTTLE must be an integer, not "%s".', $value)),
        );
        new Env(['THROTTLE' => $value])->int('THROTTLE', 5);
    }

    public function testARelativePathOfALoadedFileStartsAtItsFolder(): void
    {
        $env = EnvFile::load("STORAGE_PATH=storage\nEMPTY=\n");
        $folder = EnvFile::folder();

        self::assertSame($folder . '/storage', $env->path('STORAGE_PATH'));
        self::assertSame($folder . '/cache', $env->path('EMPTY', 'cache'));
        self::assertSame('/srv/cache', $env->path('MISSING', '/srv/cache'));
        self::assertSame('', $env->path('MISSING'));
        self::assertSame('storage', new Env(['STORAGE_PATH' => 'storage'])->path('STORAGE_PATH'));
    }

    public function testTheStorageFolderIsAFolderOfTheProject(): void
    {
        self::assertSame(EnvFile::folder() . '/storage', EnvFile::load('')->storage());
        self::assertSame('/srv/api', EnvFile::load("STORAGE_PATH=/srv/api\n")->storage());
        self::assertSame('storage', new Env([])->storage());
    }

    public function testAProjectNamedFromTheWorkingFolderHasAbsolutePaths(): void
    {
        $name = 'orbel-env-' . bin2hex(random_bytes(4));
        mkdir(EnvFile::folder() . '/' . $name);

        try {
            $env = self::loadFromTheTemporaryFolder($name . '/.env');
        } finally {
            rmdir(EnvFile::folder() . '/' . $name);
        }

        $logs = EnvFile::folder() . "/{$name}/storage/logs";
        self::assertSame($logs, $env->path('LOG_PATH', $env->storage() . '/logs'));
    }

    public function testAProjectAtTheRootHasItsStorageAtTheRoot(): void
    {
        self::assertSame('/storage', Env::load('/.env')->storage());
    }

    public function testAPathFromARootIsKeptInALoadedFile(): void
    {
        $env = EnvFile::load("ROOTED=/srv/api\nDRIVE=C:\\data\nSLASH=c:/data\nBACKSLASH=\\data\nON_DRIVE=C:data\n");

        self::assertSame('/srv/api', $env->path('ROOTED'));
        self::assertSame('C:\\data', $env->path('DRIVE'));
        self::assertSame('c:/data', $env->path('SLASH'));
        self::assertSame('\\data', $env->path('BACKSLASH'));
        self::assertSame('C:data', $env->path('ON_DRIVE'));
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

    /**
     * The `.env` of this relative path, loaded with the temporary folder as the working folder.
     */
    private static function loadFromTheTemporaryFolder(string $file): Env
    {
        $folder = (string) getcwd();
        chdir(EnvFile::folder());

        try {
            return Env::load($file);
        } finally {
            chdir($folder);
        }
    }
}
