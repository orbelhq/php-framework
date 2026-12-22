<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Commands\MakeResourceCommand;
use Orbel\Console\Output;
use Orbel\Console\ResourceRoutes;
use Orbel\Filesystem\Folders;
use Orbel\Http\Json;
use Orbel\Tests\Fixtures\ProjectFile;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MakeResourceOutputTest extends TestCase
{
    /** The files of the SolarPanels domain, after `src/SolarPanels/`. */
    private const array FILES = [
        'SolarPanel',
        'SolarPanels',
        'Application/SolarPanelRepository',
        'Interface/SolarPanelResource',
        'Interface/SolarPanelController',
    ];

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
        $routes = 'routes/v1/solar-panels.php';
        self::assertSame(['files' => [...self::paths(), $routes]], array_intersect_key($printed, ['files' => 0]));
        self::assertSame(self::snapshot('routes.snap'), file_get_contents($this->project . '/' . $routes));

        foreach (self::FILES as $file) {
            self::assertSame(
                self::snapshot(basename($file) . '.php.snap'),
                file_get_contents(sprintf('%s/src/SolarPanels/%s.php', $this->project, $file)),
            );
        }
    }

    public function testAFieldWithoutTypeIsAString(): void
    {
        $this->make(['Note', 'title', '--json']);

        self::assertStringContainsString(
            "public const array STORE = ['title' => 'required|string'];",
            (string) file_get_contents($this->project . '/src/Notes/Interface/NoteController.php'),
        );
    }

    #[TestWith(['solarPanel'])]
    #[TestWith(['Solar-panel'])]
    public function testANameMustBeInPascalCase(string $name): void
    {
        $this->expectExceptionObject(
            new InvalidArgumentException('Give a model name in PascalCase: orbel make:resource Product name:string'),
        );

        $this->make([$name]);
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
        new MakeResourceCommand($this->project)->write('Note', $rules, '/notes', 1);

        self::assertStringContainsString(
            "    public int \$id;\n\n    public string \$releasedAt;\n\n    public ?string \$note;\n",
            (string) file_get_contents($this->project . '/src/Notes/Note.php'),
        );
    }

    public function testNoCaseOfIdCanBeAField(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException('"ID" cannot be a field of a model.'));

        new MakeResourceCommand($this->project)->write('Note', ['ID' => 'string'], '/notes', 1);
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

    public function testANewDomainJoinsTheLastVersion(): void
    {
        mkdir($this->project . '/routes/v2', recursive: true);
        file_put_contents($this->project . '/routes/v1.php', ProjectFile::routes());
        file_put_contents($this->project . '/routes/v2/users.php', ProjectFile::routes());

        $this->make(['Note']);

        self::assertFileExists($this->project . '/routes/v2/notes.php');
        self::assertDirectoryDoesNotExist($this->project . '/routes/v1');
    }

    public function testAnExistingRoutesFileStopsTheDomainBeforeAnyFileIsWritten(): void
    {
        mkdir($this->project . '/routes/v1', recursive: true);
        file_put_contents($this->project . '/routes/v1/notes.php', ProjectFile::routes());

        try {
            $this->make(['Note']);
            self::fail('The domain should be refused.');
        } catch (RuntimeException $error) {
            self::assertSame('routes/v1/notes.php already exists.', $error->getMessage());
        }

        self::assertDirectoryDoesNotExist($this->project . '/src');
    }

    public function testAnEjectedResourceKeepsItsVersion(): void
    {
        mkdir($this->project . '/routes');
        file_put_contents($this->project . '/routes/v1.php', ProjectFile::routes("\$router->resource('notes', []);"));
        file_put_contents($this->project . '/routes/v2.php', ProjectFile::routes());

        $this->make(['Note', '--eject']);

        self::assertFileExists($this->project . '/routes/v1/notes.php');
        self::assertDirectoryDoesNotExist($this->project . '/routes/v2');
    }

    public function testTheSummariesNameAnAcronymAsOneWord(): void
    {
        $values = ResourceRoutes::values('APIKey', [], '/api-keys');

        self::assertSame(['an api key', 'api keys'], [$values['{{one}}'], $values['{{many}}']]);
    }

    public function testRulesThatFitIn120CharactersStayOnTheLineOfTheirConstant(): void
    {
        $short = ResourceRoutes::values('Note', ['f' => str_repeat('x', 77)], '/notes')['{{store}}'];
        $long = ResourceRoutes::values('Note', ['f' => str_repeat('x', 78)], '/notes')['{{store}}'];

        self::assertSame("['f' => '" . str_repeat('x', 77) . "']", $short);
        self::assertSame("[\n        'f' => '" . str_repeat('x', 78) . "',\n    ]", $long);
    }

    public function testARuleWhoseLineHas120CharactersStaysWhole(): void
    {
        $whole = ResourceRoutes::values('Note', ['f' => str_repeat('x', 100) . ',y'], '/notes')['{{store}}'];
        $cut = ResourceRoutes::values('Note', ['f' => str_repeat('x', 101) . ',y'], '/notes')['{{store}}'];

        self::assertSame("[\n        'f' => '" . str_repeat('x', 100) . ",y',\n    ]", $whole);
        self::assertStringContainsString("'f' => '" . str_repeat('x', 101) . ",'\n            . 'y',", $cut);
    }

    public function testARuleWithoutACommaStaysWholeHoweverLong(): void
    {
        $rule = 'required|string|regex:/^' . str_repeat('a', 130) . '$/';
        $store = ResourceRoutes::values('Note', ['code' => $rule], '/notes')['{{store}}'];

        self::assertSame("[\n        'code' => '" . $rule . "',\n    ]", $store);
    }

    public function testTheRoutesOfALongModelNameKeepWithin120Characters(): void
    {
        $this->make(['InternationalShippingContainerLabel', 'title:string']);
        $routes = (string) file_get_contents($this->project . '/routes/v1/international-shipping-container-labels.php');

        self::assertDoesNotMatchRegularExpression('/^.{121,}$/m', $routes);
    }

    public function testALongRuleIsCutAfterACommaIntoLinesOf120CharactersAtMost(): void
    {
        $rule = 'in:' . implode(',', range(1000, 1040));
        $store = ResourceRoutes::values('Note', ['size' => $rule], '/notes')['{{store}}'];
        $lines = explode("\n", $store);

        self::assertSame([], array_filter($lines, static fn(string $line): bool => strlen($line) > 120));
        self::assertGreaterThan(3, count($lines));
        self::assertStringContainsString($rule, str_replace("'\n            . '", '', $store));
    }

    /**
     * @return list<string> the files of the SolarPanels domain, from the project
     */
    private static function paths(): array
    {
        return array_map(static fn(string $file): string => sprintf('src/SolarPanels/%s.php', $file), self::FILES);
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
