<?php

declare(strict_types=1);

namespace Orbel\Tests\Observability\Logging;

use InvalidArgumentException;
use Orbel\Observability\Logging\Level;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class LevelTest extends TestCase
{
    #[DataProvider('settings')]
    public function testWritesFromTheLevelOfTheSetting(string $setting, string $written): void
    {
        $lowest = Level::lowest($setting);
        $levels = array_filter(Level::cases(), static fn(Level $level): bool => $level->reaches($lowest));

        self::assertSame($written, implode(' ', array_column($levels, 'value')));
    }

    /** @return iterable<string, array{string, string}> */
    public static function settings(): iterable
    {
        yield 'debug' => ['debug', 'debug info warn error'];
        yield 'info' => ['info', 'info warn error'];
        yield 'warn' => ['warn', 'warn error'];
        yield 'error does not turn warn off' => ['error', 'warn error'];
    }

    public function testRefusesAnUnknownLevel(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('LOG_LEVEL is wrong. Write debug, info, warn or error (P2).');

        Level::lowest('none');
    }
}
