<?php

declare(strict_types=1);

namespace Orbel\Tests\Console;

use InvalidArgumentException;
use Orbel\Composition\Discovery\ProjectFolder;
use Orbel\CompositionRoot;
use Orbel\Config\CoreSettings;
use Orbel\Console\RoutesCommand;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class RoutesCommandTest extends TestCase
{
    /** @param array<string, string> $settings */
    #[TestWith([[]], 'without any setting')]
    #[TestWith([['REQUESTS_PER_MINUTE' => '7', 'SERVICE_NAME' => 'shop', 'OPENAPI' => 'public']], 'with some settings')]
    #[TestWith([['SESSION_DAYS' => '0']], 'with a wrong setting')]
    public function testAlwaysWritesTheSameTextForTheSameCode(array $settings): void
    {
        self::assertSame(self::write([]), self::write($settings));
    }

    /** @param list<string> $words */
    #[TestWith([[]], 'nothing')]
    #[TestWith([['--yaml']], 'another form')]
    #[TestWith([['--json', 'orders']], 'one word more')]
    public function testSaysWhichCommandShowsTheListToAPerson(array $words): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('To read the list, run: orbel routes (A2).');

        new RoutesCommand(static fn(): string => '{}')->run($words, static function (): void {});
    }

    /** @param array<string, string> $settings */
    private static function write(array $settings): string
    {
        $project = new ProjectFolder(dirname(__DIR__) . '/Witness/accounts');
        $commands = CompositionRoot::commands(new CoreSettings($settings), $project);
        $written = '';

        ($commands['routes'] ?? self::fail('No command.'))()->run(
            ['--json'],
            static function (string $text) use (&$written): void {
                $written .= $text;
            },
        );

        return $written;
    }
}
