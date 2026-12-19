<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Commands\MakeResourceCommand;
use Orbel\Console\Output;
use Orbel\Http\Json;
use PHPUnit\Framework\TestCase;

final class MakeResourceCommandTest extends TestCase
{
    private string $project;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-make-' . bin2hex(random_bytes(4));
        mkdir($this->project);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->project));
    }

    public function testItCreatesAWorkingDomain(): void
    {
        $printed = $this->make(['Lamp', 'name:string', 'price:float', '--json']);

        self::assertSame(
            ['src/Lamps/Lamp.php', 'src/Lamps/LampRepository.php', 'src/Lamps/LampResource.php', 'src/Lamps/LampController.php'],
            $printed['files'] ?? null,
        );
        self::assertIsString($printed['routes'] ?? null);
        self::assertStringContainsString("\$router->post('/lamps', [LampController::class, 'store'])\n    ->rules(['name' => 'required|string', 'price' => 'required|numeric']);", $printed['routes']);

        self::assertSame(['id' => 1, 'name' => 'Arc', 'price' => 9.5], $this->runGeneratedCode());
    }

    public function testItRejectsAnInvalidName(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->make(['lamp']);
    }

    /**
     * Stores a lamp with the generated repository and shows it with the generated controller, in a
     * separate PHP process since the classes belong to the project.
     *
     * @return array<mixed>
     */
    private function runGeneratedCode(): array
    {
        $script = <<<'PHP'
            <?php
            require $argv[1];
            foreach (glob($argv[2] . '/src/Lamps/*.php') as $file) {
                require_once $file;
            }
            $lamps = new App\Lamps\LampRepository(new Orbel\Data\Storage($argv[2] . '/storage'));
            $lamps->create(['name' => 'Arc', 'price' => 9.5]);
            echo json_encode((new App\Lamps\LampController($lamps))->show(1)->toArray());
            PHP;
        file_put_contents($this->project . '/run.php', $script);
        $autoload = dirname(__DIR__, 3) . '/vendor/autoload.php';
        $command = implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, $this->project . '/run.php', $autoload, $this->project]));

        return Json::decode((string) shell_exec($command));
    }

    /**
     * @param list<string> $argv
     *
     * @return array<mixed>
     */
    private function make(array $argv): array
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        (new MakeResourceCommand($this->project))->run(Arguments::parse($argv), new Output($stream));
        rewind($stream);

        return Json::decode((string) stream_get_contents($stream));
    }
}
