<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Commands\MakeResourceCommand;
use Orbel\Console\Output;
use Orbel\Filesystem\Folders;
use Orbel\Http\Json;
use Orbel\Tests\Fixtures\ProjectFile;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MakeResourceCommandTest extends TestCase
{
    /** Stores a lamp with the generated façade, changes it and prints it with the generated controller. */
    private const string RUN_LAMPS = <<<'PHP'
        <?php
        require $argv[1];
        foreach (glob($argv[2] . '/src/Lamps/{,Application/,Interface/}*.php', GLOB_BRACE) as $file) {
            require_once $file;
        }
        $storage = new Orbel\Data\Storage($argv[2] . '/storage');
        $lamps = new App\Lamps\Lamps(new App\Lamps\Application\LampRepository($storage));
        $lamps->create(new Orbel\Http\Input(['name' => 'Arc', 'price' => 9.5]));
        $controller = new App\Lamps\Interface\LampController($lamps);
        $controller->update(1, new Orbel\Http\Input(['price' => 12.5]));
        echo json_encode($controller->show(1)->toArray());
        PHP;

    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-make-' . bin2hex(random_bytes(4));
        mkdir($this->project);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testItCreatesTheFilesOfADomain(): void
    {
        self::assertSame(
            [
                'src/Lamps/Lamp.php',
                'src/Lamps/Lamps.php',
                'src/Lamps/Application/LampRepository.php',
                'src/Lamps/Interface/LampResource.php',
                'src/Lamps/Interface/LampController.php',
            ],
            $this->make(['Lamp', 'name:string', 'price:float', '--json'])['files'] ?? null,
        );
    }

    public function testTheRoutesOfADomainCarryTheRulesOfItsFields(): void
    {
        $routes = $this->routes(['Lamp', 'name:string', 'price:float', '--json']);

        self::assertStringContainsString(
            "    \$router->post('/lamps', [LampController::class, 'store'])\n"
            . "        ->summary('Create a lamp')\n"
            . "        ->rules(['name' => 'required|string', 'price' => 'required|numeric']);",
            $routes,
        );
        self::assertStringContainsString(
            "    \$router->patch('/lamps/{id}', [LampController::class, 'update'])\n"
            . "        ->summary('Change a lamp')\n"
            . "        ->rules(['name' => 'string', 'price' => 'numeric']);",
            $routes,
        );
        self::assertStringContainsString(
            "    ->rules(['name' => 'string', 'price' => 'numeric', 'sort' => 'in:id,name,price,-id,-name,-price']);",
            $routes,
        );
    }

    public function testTheCodeOfADomainStoresAndShowsItsModel(): void
    {
        $this->make(['Lamp', 'name:string', 'price:float', '--json']);

        self::assertSame(['id' => 1, 'name' => 'Arc', 'price' => 12.5], $this->runGeneratedCode());
    }

    public function testEjectKeepsTheRulesOfTheDeclaredResource(): void
    {
        $this->writeLamps();
        $routes = $this->routes(['Lamp', '--eject', '--json']);

        self::assertStringContainsString(
            "->rules(['name' => 'required|string|max:80', 'price' => 'numeric|min:0']);",
            $routes,
        );
        self::assertStringContainsString("->rules(['name' => 'string|max:80', 'price' => 'numeric|min:0']);", $routes);
    }

    public function testEjectTurnsADeclaredResourceIntoCode(): void
    {
        $this->writeLamps();
        $this->make(['Lamp', '--eject', '--json']);

        self::assertStringContainsString(
            "public string \$name,\n        public ?float \$price = null,",
            (string) file_get_contents($this->project . '/src/Lamps/Lamp.php'),
        );
        self::assertSame(['id' => 1, 'name' => 'Arc', 'price' => 12.5], $this->runGeneratedCode());
    }

    public function testAnEjectedResourceOfTwoWordsKeepsItsPathAndTable(): void
    {
        mkdir($this->project . '/routes');
        file_put_contents(
            $this->project . '/routes/v1.php',
            ProjectFile::routes("\$router->resource('order_items', []);"),
        );

        $printed = $this->make(['OrderItem', '--eject', '--json']);

        self::assertIsString($printed['routes'] ?? null);
        self::assertStringContainsString("\$router->get('/order_items/{id}'", $printed['routes']);
        self::assertStringContainsString(
            'storage/data/order_items.json',
            (string) file_get_contents($this->project . '/src/OrderItems/Application/OrderItemRepository.php'),
        );
    }

    public function testEjectTellsWhichLineToReplace(): void
    {
        mkdir($this->project . '/routes');
        file_put_contents($this->project . '/routes/v1.php', ProjectFile::routes("\$router->resource('notes', []);"));

        self::assertStringContainsString(
            "\nReplace the \$router->resource() line of the routes file with:\n\n",
            $this->print(['Note', '--eject']),
        );
    }

    public function testEjectNeedsTheResourceInTheRoutes(): void
    {
        $this->expectException(RuntimeException::class);

        $this->make(['Lamp', '--eject']);
    }

    /**
     * @param list<string> $argv
     */
    #[TestWith([['lamp']])]
    #[TestWith([["Lamp\n"]])]
    #[TestWith([['Lamp', "name\n:string"]])]
    public function testItRejectsAnInvalidNameOrField(array $argv): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->make($argv);
    }

    public function testWithoutFieldsTheRoutesHaveNoRulesAndArePrinted(): void
    {
        $printed = $this->print(['Note']);

        self::assertStringStartsWith(
            'Created: src/Notes/Note.php, src/Notes/Notes.php, src/Notes/Application/NoteRepository.php, '
            . "src/Notes/Interface/NoteResource.php, src/Notes/Interface/NoteController.php\n"
            . "Add the routes to the function of a routes file, such as routes/v1.php:\n\n",
            $printed,
        );
        self::assertStringContainsString(
            "    \$router->post('/notes', [NoteController::class, 'store'])\n        ->summary('Create a note');\n",
            $printed,
        );
    }

    public function testAnExistingDomainIsNotOverwritten(): void
    {
        $this->print(['Note']);

        $this->expectExceptionObject(new RuntimeException('src/Notes/Note.php already exists.'));
        $this->print(['Note']);
    }

    #[TestWith(['x = null) {} } phpinfo(); class Y { function z($a'])]
    #[TestWith(['id'])]
    public function testAFieldThatIsNotAPlainNameIsNeverWritten(string $field): void
    {
        try {
            new MakeResourceCommand($this->project)->write('Note', [$field => 'string']);
            self::fail('The field should be refused.');
        } catch (InvalidArgumentException $error) {
            self::assertSame(sprintf('"%s" cannot be a field of a model.', $field), $error->getMessage());
        }

        self::assertDirectoryDoesNotExist($this->project . '/src');
    }

    public function testItRejectsAnUnknownFieldType(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(
            'Invalid field "body:text": use name:string, name:int, name:float or name:bool.',
        ));

        $this->print(['Note', 'body:text']);
    }

    /**
     * Routes declared with `$router->resource('lamps', ...)`, a required name and an optional price.
     */
    private function writeLamps(): void
    {
        mkdir($this->project . '/routes');
        file_put_contents($this->project . '/routes/v1.php', <<<'PHP'
            <?php
            return static function (Orbel\Routing\Router $router): void {
                $router->resource('lamps', ['name' => 'required|string|max:80', 'price' => 'numeric|min:0']);
            };
            PHP);
    }

    /**
     * The routes that `make:resource --json` prints.
     *
     * @param list<string> $argv
     */
    private function routes(array $argv): string
    {
        $routes = $this->make($argv)['routes'] ?? null;
        self::assertIsString($routes);

        return $routes;
    }

    /**
     * Stores a lamp with the generated façade and shows it with the generated controller, in a
     * separate PHP process since the classes belong to the project.
     *
     * @return array<mixed>
     */
    private function runGeneratedCode(): array
    {
        file_put_contents($this->project . '/run.php', self::RUN_LAMPS);
        $autoload = dirname(__DIR__, 3) . '/vendor/autoload.php';
        $command = implode(
            ' ',
            array_map(escapeshellarg(...), [PHP_BINARY, $this->project . '/run.php', $autoload, $this->project]),
        );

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
        new MakeResourceCommand($this->project)->run(Arguments::parse($argv), new Output($stream));
        rewind($stream);

        return Json::decode((string) stream_get_contents($stream));
    }

    /**
     * @param list<string> $argv
     */
    private function print(array $argv): string
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        $exitCode = new MakeResourceCommand($this->project)->run(Arguments::parse($argv), new Output($stream));
        self::assertSame(0, $exitCode);
        rewind($stream);

        return (string) stream_get_contents($stream);
    }
}
