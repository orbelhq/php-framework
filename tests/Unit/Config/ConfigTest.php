<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Config;

use Orbel\Config\Config;
use Orbel\Config\Env;
use PHPUnit\Framework\TestCase;

final class ConfigTest extends TestCase
{
    public function testEnvParsesDotEnvFiles(): void
    {
        $values = Env::parse("# comment\nAPP_NAME=\"My API\"\nAPP_DEBUG=true\n\nPORT=8000\n");
        $env = new Env($values);

        self::assertSame('My API', $env->get('APP_NAME'));
        self::assertTrue($env->bool('APP_DEBUG'));
        self::assertSame(8000, $env->int('PORT'));
        self::assertSame('fallback', $env->get('MISSING', 'fallback'));
    }

    public function testConfigReadsWithDotNotation(): void
    {
        $config = new Config(['app' => ['debug' => true, 'name' => 'api']]);

        self::assertTrue($config->bool('app.debug'));
        self::assertSame('api', $config->string('app.name'));
        self::assertNull($config->get('app.missing.key'));
    }

    public function testConfigLoadsFilesWithTheEnv(): void
    {
        $directory = sys_get_temp_dir() . '/orbel-config-' . bin2hex(random_bytes(4));
        mkdir($directory);
        file_put_contents($directory . '/app.php', "<?php return ['name' => \$env->get('APP_NAME')];");

        $config = Config::load($directory, new Env(['APP_NAME' => 'demo']));

        self::assertSame('demo', $config->string('app.name'));
        unlink($directory . '/app.php');
        rmdir($directory);
    }
}
