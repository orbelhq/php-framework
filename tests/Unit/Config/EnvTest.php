<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Config;

use Orbel\Config\Env;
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
        $file = tempnam(sys_get_temp_dir(), 'orbel-env-');
        self::assertIsString($file);
        file_put_contents($file, "ORBEL_ENV_TEST=from-file\nORBEL_ENV_ONLY_FILE=kept\n");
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
}
