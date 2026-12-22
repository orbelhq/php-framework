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
                'routes/v1/lamps.php',
            ],
            $this->make(['Lamp', 'name:string', 'price:float', '--json'])['files'] ?? null,
        );
    }

    public function testTheRoutesOfADomainCarryTheRulesOfItsFields(): void
    {
        $this->make(['Lamp', 'name:string', 'price:float', '--json']);
        $controller = $this->read('src/Lamps/Interface/LampController.php');

        self::assertStringContainsString(
            "    public const array STORE = ['name' => 'required|string', 'price' => 'required|numeric'];",
            $controller,
        );
        self::assertStringContainsString(
            "    public const array UPDATE = ['name' => 'string', 'price' => 'numeric'];",
            $controller,
        );
        self::assertStringContainsString("        'sort' => 'in:id,name,price,-id,-name,-price',\n", $controller);
        self::assertStringContainsString(
            "    \$router->post('/lamps', [\$controller, 'store'])\n"
            . "        ->summary('Create a lamp')\n"
            . '        ->rules(LampController::STORE);',
            $this->read('routes/v1/lamps.php'),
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
        $this->make(['Lamp', '--eject', '--json']);
        $controller = $this->read('src/Lamps/Interface/LampController.php');

        self::assertStringContainsString(
            "STORE = ['name' => 'required|string|max:80', 'price' => 'numeric|min:0'];",
            $controller,
        );
        self::assertStringContainsString(
            "UPDATE = ['name' => 'string|max:80', 'price' => 'numeric|min:0'];",
            $controller,
        );
    }

    public function testEjectTurnsADeclaredResourceIntoCode(): void
    {
        $this->writeLamps();
        $this->make(['Lamp', '--eject', '--json']);

        self::assertStringContainsString(
            "public string \$name;\n\n    public ?float \$price;",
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

        $this->make(['OrderItem', '--eject', '--json']);

        self::assertStringContainsString("\$router->get('/order_items/{id}'", $this->read('routes/v1/order-items.php'));
        self::assertStringContainsString(
            'storage/data/order_items.json',
            $this->read('src/OrderItems/Application/OrderItemRepository.php'),
        );
    }

    public function testEjectTellsWhichLineToReplace(): void
    {
        mkdir($this->project . '/routes');
        file_put_contents($this->project . '/routes/v1.php', ProjectFile::routes("\$router->resource('notes', []);"));

        self::assertStringContainsString(
            "\nDelete the \$router->resource() line of its routes file: the application starts again once it is gone",
            $this->print(['Note', '--eject']),
        );
    }

    public function testEjectRefusesToReplaceTheRoutesFileThatDeclaresTheResource(): void
    {
        mkdir($this->project . '/routes/v1', recursive: true);
        $routes = ProjectFile::routes("\$router->resource('notes', []);");
        file_put_contents($this->project . '/routes/v1/notes.php', $routes);

        $this->expectExceptionObject(new RuntimeException(
            'routes/v1/notes.php already exists: rename the routes file that declares the resource, '
            . 'then eject it again.',
        ));
        $this->make(['Note', '--eject']);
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

    public function testWithoutFieldsTheRulesAreEmptyAndTheFilesArePrinted(): void
    {
        $printed = $this->print(['Note']);

        self::assertSame(
            'Created: src/Notes/Note.php, src/Notes/Notes.php, src/Notes/Application/NoteRepository.php, '
            . 'src/Notes/Interface/NoteResource.php, src/Notes/Interface/NoteController.php, routes/v1/notes.php'
            . "\nRun orbel check, then add the tests of the routes.\n",
            $printed,
        );
        self::assertStringContainsString(
            "    public const array STORE = [];\n",
            $this->read('src/Notes/Interface/NoteController.php'),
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
            new MakeResourceCommand($this->project)->write('Note', [$field => 'string'], '/notes', 1);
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
     * A file that the command wrote, from the project.
     */
    private function read(string $file): string
    {
        return (string) file_get_contents($this->project . '/' . $file);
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
