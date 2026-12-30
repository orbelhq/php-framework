<?php

declare(strict_types=1);

namespace Orbel\Tests\Testing;

use Orbel\Testing\TemporaryFiles;
use PHPUnit\Framework\TestCase;

final class TemporaryFilesTest extends TestCase
{
    public function testTakesItsFilesAway(): void
    {
        $files = new TemporaryFiles();
        $prefix = $files->prefix;
        array_map(touch(...), ["{$prefix}.db", "{$prefix}.db-wal"]);

        unset($files);

        self::assertSame([], glob("{$prefix}*"));
    }
}
