<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

use Composer\Autoload\ClassLoader;
use PHPUnit\Framework\TestCase;

final class ShopTest extends TestCase
{
    private const string SHOP = __DIR__ . '/../../examples/shop';

    public function testThePublishedExamplePassesItsOwnTests(): void
    {
        $vendor = (string) array_key_first(ClassLoader::getRegisteredLoaders());
        $asked = ['--do-not-record-test-run-history', '--fail-on-empty-test-suite', '--fail-on-all-issues'];
        $shown = sys_get_temp_dir() . '/shop_' . bin2hex(random_bytes(6));
        $command = [PHP_BINARY, "{$vendor}/bin/phpunit", ...$asked];
        $process = proc_open($command, [1 => ['file', $shown, 'w']], $pipes, self::SHOP);
        self::assertIsResource($process);
        $status = proc_close($process);
        $text = (string) file_get_contents($shown);
        unlink($shown);

        self::assertSame(0, $status, $text);
    }
}
