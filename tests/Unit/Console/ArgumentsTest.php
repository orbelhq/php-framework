<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\Arguments;
use PHPUnit\Framework\TestCase;

final class ArgumentsTest extends TestCase
{
    public function testOptionsAreSetApartFromThePositionalArguments(): void
    {
        $arguments = Arguments::parse(['--json', 'Product', '--sunset=2027-07-01', 'name:string']);

        self::assertSame(['Product', 'name:string'], $arguments->positional);
        self::assertSame(['json' => true, 'sunset' => '2027-07-01'], $arguments->options);
    }

    public function testAnOptionValueKeepsItsEqualSigns(): void
    {
        self::assertSame(['filter' => 'a=b'], Arguments::parse(['--filter=a=b'])->options);
    }
}
