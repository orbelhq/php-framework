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
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MakeResourceOutputTest extends TestCase
{
    private const string SNAPSHOTS = __DIR__ . '/../../Fixtures/MakeResource/';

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

    public function testTheDescriptionShowsAnExample(): void
    {
        self::assertSame(
            'Create a domain: orbel make:resource Product name:string price:float (--eject: from $router->resource())',
            new MakeResourceCommand($this->project)->description(),
        );
    }

    public function testTheGeneratedCodeIsExactlyTheSkeletonStyle(): void
    {
        [$exitCode, $printed] = $this->make(['SolarPanel', 'title:string', 'watts:int', 'ready:bool', '--json']);

        self::assertSame(0, $exitCode);
        self::assertSame(self::snapshot('routes.snap'), $printed['routes'] ?? null);

        foreach (['SolarPanel', 'SolarPanelRepository', 'SolarPanelResource', 'SolarPanelController'] as $class) {
            self::assertSame(
                self::snapshot($class . '.php.snap'),
                file_get_contents(sprintf('%s/src/SolarPanels/%s.php', $this->project, $class)),
            );
        }
    }

    public function testAFieldWithoutTypeIsAString(): void
    {
        [, $printed] = $this->make(['Note', 'title', '--json']);

        self::assertIsString($printed['routes'] ?? null);
        self::assertStringContainsString("->rules(['title' => 'required|string']);", $printed['routes']);
    }

    public function testANameMustBeInPascalCase(): void
    {
        foreach (['solarPanel', 'Solar-panel'] as $name) {
            try {
                $this->make([$name]);
                self::fail(sprintf('"%s" should be refused.', $name));
            } catch (InvalidArgumentException $error) {
                self::assertStringStartsWith('Give a model name in PascalCase', $error->getMessage());
            }
        }
    }

    #[DataProvider('invalidFields')]
    public function testAFieldMustBeALowercaseNameWithAKnownType(string $definition): void
    {
        $this->expectExceptionMessage(sprintf('Invalid field "%s": use name:string', $definition));

        $this->make(['Note', $definition]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidFields(): array
    {
        return [
            'starting with a digit' => ['9title'],
            'with a dash' => ['title-x'],
            'in camelCase' => ['Title'],
            'with a second colon' => ['title:string:x'],
        ];
    }

    public function testAModelPutsItsRequiredFieldsFirstAndAcceptsCamelCase(): void
    {
        mkdir($this->project . '/src/Notes', 0o777, true);

        $rules = ['note' => 'string', 'releasedAt' => 'required|string'];
        new MakeResourceCommand($this->project)->write('Note', $rules);

        self::assertStringContainsString(
            "        public int \$id,\n        public string \$releasedAt,\n        public ?string \$note = null,\n",
            (string) file_get_contents($this->project . '/src/Notes/Note.php'),
        );
    }

    public function testNoCaseOfIdCanBeAField(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('"ID" cannot be a field of a model.'));

        new MakeResourceCommand($this->project)->write('Note', ['ID' => 'string']);
    }

    public function testEjectNeedsTheResourceOfThatExactPath(): void
    {
        mkdir($this->project . '/routes');
        file_put_contents(
            $this->project . '/routes/v1.php',
            ProjectFile::routes("\$router->resource('floorlamps', []);"),
        );

        $this->expectExceptionObject(new RuntimeException(
            "No \$router->resource('lamps', ...) with a store action in the routes.",
        ));

        $this->make(['Lamp', '--eject']);
    }

    public function testTheSummariesNameAnAcronymAsOneWord(): void
    {
        [, $routes] = MakeResourceCommand::routes('APIKey', []);

        self::assertStringContainsString("\$router->get('/api-keys', [APIKeyController::class, 'index'])", $routes);
        self::assertStringContainsString("->summary('List the api keys')", $routes);
        self::assertStringContainsString("->summary('Show an api key')", $routes);
    }

    public function testRulesUpTo120CharactersStayOnOneLine(): void
    {
        [, $short] = MakeResourceCommand::routes('Note', ['f' => str_repeat('x', 91)]);
        [, $long] = MakeResourceCommand::routes('Note', ['f' => str_repeat('x', 92)]);

        self::assertStringContainsString("\n        ->rules(['f' => '" . str_repeat('x', 91) . "']);\n", $short . "\n");
        self::assertStringContainsString(
            "\n        ->rules([\n            'f' => '" . str_repeat('x', 92) . "',\n        ]);",
            $long,
        );
    }

    private static function snapshot(string $name): string
    {
        return (string) file_get_contents(self::SNAPSHOTS . $name);
    }

    /**
     * @param list<string> $argv
     *
     * @return array{int, array<mixed>}
     */
    private function make(array $argv): array
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        $exitCode = new MakeResourceCommand($this->project)->run(Arguments::parse($argv), new Output($stream));
        rewind($stream);
        $text = (string) stream_get_contents($stream);

        return [$exitCode, str_starts_with($text, '{') ? Json::decode($text) : []];
    }
}
