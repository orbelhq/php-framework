<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use InvalidArgumentException;
use Orbel\Console\ActionStubs;
use Orbel\Console\ApiRoutes;
use Orbel\Console\Commands\MakeResourceCommand;
use Orbel\Console\DomainFiles;
use Orbel\Console\ResourceRoutes;
use Orbel\Filesystem\Folders;
use Orbel\Http\Json;
use Orbel\Tests\Fixtures\CommandRun;
use Orbel\Tests\Fixtures\ProjectFile;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MakeResourceOutputTest extends TestCase
{
    public const string FIELD_REFUSAL = '"%s" cannot be a field of a model: '
        . 'it is not a valid field name ([a-z_][a-z0-9_]*, not id).';

    /** The files of the SolarPanels domain, after `src/SolarPanels/`. */
    private const array FILES = [
        'SolarPanels',
        'Interface/SolarPanelController',
        'Interface/SolarPanelRoutes',
        'Interface/SolarPanelResource',
        'Application/SolarPanelService',
        'Domain/SolarPanel',
        'Infrastructure/SolarPanelRepository',
    ];

    private const string SNAPSHOTS = __DIR__ . '/../../Fixtures/MakeResource/';

    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-make-' . bin2hex(random_bytes(4));
        mkdir($this->project);
        copy(dirname(__DIR__, 2) . '/Fixtures/Make/phpstan.neon.dist', $this->project . '/phpstan.neon.dist');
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
        $test = 'tests/Feature/SolarPanelsTest.php';
        self::assertSame([...self::paths(), $test, 'routes/api.php', 'phpstan.neon.dist'], $printed['files'] ?? null);
        self::assertSame(self::snapshot('routes.snap'), $this->read('routes/api.php'));
        self::assertSame(self::snapshot('SolarPanelsTest.php.snap'), $this->read($test));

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
        new DomainFiles($this->project, ActionStubs::ALL)->write('Note', $rules, '/notes', 1);

        self::assertStringContainsString(
            "    public int \$id;\n\n    public string \$releasedAt;\n\n    public ?string \$note;\n",
            (string) file_get_contents($this->project . '/src/Notes/Domain/Note.php'),
        );
    }

    public function testAListIsOneFieldOfTheModelAndKeepsTheRulesOfItsElements(): void
    {
        $rules = ['lines' => 'required|array|max:9', 'lines.*.quantity' => 'required|integer'];
        new DomainFiles($this->project, ActionStubs::ALL)->write('Order', $rules, '/orders', 1);
        $read = fn(string $file): string => (string) file_get_contents($this->project . '/src/Orders/' . $file);

        self::assertStringEndsWith(
            "    public int \$id;\n\n    /** @var array<mixed> */\n    public array \$lines;\n}\n",
            $read('Domain/Order.php'),
        );
        self::assertStringNotContainsString('.*.', $read('Interface/OrderResource.php'));
        self::assertStringContainsString(
            "UPDATE = ['lines' => 'array|max:9', 'lines.*.quantity' => 'required|integer'];",
            $read('Interface/OrderController.php'),
        );
    }

    public function testNoCaseOfIdCanBeAField(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(sprintf(self::FIELD_REFUSAL, 'ID')));

        new DomainFiles($this->project, ActionStubs::ALL)->write('Note', ['ID' => 'string'], '/notes', 1);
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

        self::assertSame([2], new ApiRoutes($this->project)->versions());
        self::assertStringEqualsFile($this->project . '/routes/v1.php', ProjectFile::routes());
    }

    public function testAnEjectedResourceKeepsItsVersion(): void
    {
        mkdir($this->project . '/routes');
        file_put_contents($this->project . '/routes/v1.php', ProjectFile::routes("\$router->resource('notes', []);"));
        file_put_contents($this->project . '/routes/v2.php', ProjectFile::routes());

        $this->make(['Note', '--eject']);

        self::assertSame([1], new ApiRoutes($this->project)->versions());
        self::assertStringEqualsFile($this->project . '/routes/v2.php', ProjectFile::routes());
    }

    public function testATestOfTheDomainAlreadyThereIsRefusedBeforeAnyFile(): void
    {
        $file = 'tests/Feature/NotesTest.php';
        mkdir(dirname($this->project . '/' . $file), recursive: true);
        file_put_contents($this->project . '/' . $file, '<?php');
        $this->expectExceptionObject(new RuntimeException($file . ' already exists.'));

        try {
            $this->make(['Note']);
        } finally {
            self::assertDirectoryDoesNotExist($this->project . '/src');
            self::assertFileDoesNotExist($this->project . '/routes/api.php');
        }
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

    public function testTheCodeOfALongModelNameKeepsWithin120Characters(): void
    {
        $files = $this->make(['InternationalShippingContainerLabel', 'title:string', '--json'])[1]['files'] ?? null;

        self::assertIsArray($files);

        foreach ($files as $file) {
            self::assertIsString($file);
            self::assertDoesNotMatchRegularExpression(
                '/^.{121,}$/m',
                (string) file_get_contents($this->project . '/' . $file),
            );
        }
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

    private function read(string $file): string
    {
        return (string) file_get_contents($this->project . '/' . $file);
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
        [$exitCode, $text] = CommandRun::of(new MakeResourceCommand($this->project), $argv);

        return [$exitCode, str_starts_with($text, '{') ? Json::decode($text) : []];
    }
}
