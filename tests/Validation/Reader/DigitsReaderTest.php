<?php

declare(strict_types=1);

namespace Orbel\Tests\Validation\Reader;

use Orbel\Validation\Reader\DigitsReader;
use Orbel\Validation\Schema\NamedSchemas;
use PHPUnit\Framework\TestCase;

final class DigitsReaderTest extends TestCase
{
    public function testSaysThatAServiceWritesANumberOrAText(): void
    {
        $schema = new DigitsReader()->schema(new NamedSchemas(static fn(string $class): string => $class, '#/$defs/'));

        self::assertSame('{"type":["number","string"]}', json_encode($schema));
    }
}
