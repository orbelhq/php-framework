<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\PhpstanExtensions;
use Orbel\Tests\Fixtures\CannedRunner;
use PHPUnit\Framework\TestCase;

final class PhpstanExtensionsTest extends TestCase
{
    public function testNoExtensionIsRefusedWhenPhpstanLoadsNone(): void
    {
        self::assertSame([], new PhpstanExtensions(new CannedRunner('[]'))->refused());
    }

    public function testTheExtensionsThatPhpstanLoadsAreRefused(): void
    {
        self::assertSame(
            ['PHPStan loads extensions, which the analysis of orbel check does not take: acme/quiet, acme/loud'],
            new PhpstanExtensions(new CannedRunner('["acme/quiet", 7, "acme/loud"]'))->refused(),
        );
    }

    public function testAListThatCannotBeReadIsRefused(): void
    {
        self::assertSame(
            ['The extensions of PHPStan cannot be read. PHP Warning: require(vendor/autoload.php): Failed'],
            new PhpstanExtensions(new CannedRunner('PHP Warning: require(vendor/autoload.php): Failed'))->refused(),
        );
    }
}
