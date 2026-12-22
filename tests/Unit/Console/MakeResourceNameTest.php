<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Commands\MakeResourceCommand;
use Orbel\Console\Output;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * `orbel make:resource` refuses a name or a field that `orbel check` refuses, before any file is written.
 */
final class MakeResourceNameTest extends TestCase
{
    #[TestWith(['solarPanel'])]
    #[TestWith(['Solar-panel'])]
    public function testANameMustBeInPascalCase(string $name): void
    {
        $usage = 'Give a name in PascalCase, of at most 40 characters: orbel make:resource Product name:string';
        $this->expectExceptionObject(new InvalidArgumentException($usage));

        $this->make([$name]);
    }

    public function testAVagueNameIsRefusedAsOrbelCheckRefusesIt(): void
    {
        $this->expectExceptionMessage('The name OrderItem is vague (item)');
        $this->make(['OrderItem']);
    }

    public function testAResourceOfAVagueNameIsRenamedBeforeItIsEjected(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(
            'The name OrderItem is vague (item): name what it holds or does: '
            . 'orbel make:resource Product --eject, after renaming the resource and its table',
        ));

        $this->make(['OrderItem', '--eject']);
    }

    public function testEjectWithNoNameShowsTheCommandWithAName(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(
            'Give a name in PascalCase, of at most 40 characters: '
            . 'orbel make:resource Product --eject, after renaming the resource and its table',
        ));

        $this->make(['--eject']);
    }

    public function testAVagueFieldIsRefused(): void
    {
        $this->expectExceptionObject(
            new InvalidArgumentException(
                '"item_count" cannot be a field of a model: it is vague (item): name what it holds.',
            ),
        );

        $this->make(['Order', 'item_count:int']);
    }

    /**
     * @param list<string> $argv
     */
    private function make(array $argv): void
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        $command = new MakeResourceCommand(sys_get_temp_dir() . '/orbel-never-written');
        $command->run(Arguments::parse($argv), new Output($stream));
    }
}
