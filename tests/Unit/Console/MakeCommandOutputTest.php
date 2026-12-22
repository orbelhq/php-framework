<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Commands\MakeCommand;
use Orbel\Console\Output;
use Orbel\Filesystem\Folders;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class MakeCommandOutputTest extends TestCase
{
    /** The kind, the name, the file written and the next step of each `orbel make:*`. */
    private const array KINDS = [
        'controller' => [
            'controller',
            'Order',
            'src/Orders/Interface/OrderController.php',
            'Add its methods, each returning a resource, and their routes in src/Orders/Interface/OrderRoutes.php.',
        ],
        'middleware' => [
            'middleware',
            'RequireAdmin',
            'src/Http/RequireAdmin.php',
            'Add it to a route with ->middleware(...) or to every route with $app->middleware(...).',
        ],
        'command' => [
            'command',
            'SendReport',
            'src/Console/SendReportCommand.php',
            'List App\Console\SendReportCommand in composer.json, under extra.orbel.commands.',
        ],
        'test' => [
            'test',
            'BlogPost',
            'tests/Feature/BlogPostsTest.php',
            'It fails until GET /v1/blog-posts exists: write the cases of each endpoint.',
        ],
    ];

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

    /**
     * @return array<string, array{'controller'|'middleware'|'command'|'test', string, string, string}>
     */
    public static function kinds(): array
    {
        return self::KINDS;
    }

    /**
     * @param 'controller'|'middleware'|'command'|'test' $kind
     */
    #[DataProvider('kinds')]
    public function testEachKindWritesItsFileAndSaysWhatComesNext(
        string $kind,
        string $name,
        string $file,
        string $next,
    ): void {
        [$exitCode, $printed] = $this->make($kind, [$name]);

        self::assertSame([0, "Created: {$file}\n{$next}\n"], [$exitCode, $printed]);
        self::assertFileEquals(
            __DIR__ . '/../../Fixtures/Make/' . basename($file) . '.snap',
            $this->project . '/' . $file,
        );
    }

    #[TestWith(['xOrder'])]
    #[TestWith(['ShippingContainerLabelOfAnInternational12'])]
    #[TestWith(['Order-x'])]
    public function testTheNameMustBeWholePascalCase(string $name): void
    {
        $usage = 'Give a name in PascalCase, of at most 40 characters: orbel make:controller Order';

        try {
            $this->make('controller', [$name]);
        } catch (InvalidArgumentException $error) {
            self::assertSame($usage, $error->getMessage());

            return;
        }

        self::fail(sprintf('"%s" should be refused.', $name));
    }

    public function testTheDescriptionEndsWithTheCommandAndAName(): void
    {
        self::assertSame(
            'Create a PSR-15 middleware in src/Http: orbel make:middleware RequireAdmin',
            new MakeCommand($this->project, 'middleware')->description(),
        );
    }

    public function testAVagueNameIsRefusedAsOrbelCheckRefusesIt(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(
            'The name UserData is vague (data): name what it holds or does: orbel make:controller Order',
        ));

        $this->make('controller', ['UserData']);
    }

    public function testANameWhosePluralIsVagueIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(
            'The name ADATAS is vague (data): name what it holds or does: orbel make:controller Order',
        ));

        $this->make('controller', ['ADATAS']);
    }

    #[TestWith(['Class'])]
    #[TestWith(['List'])]
    #[TestWith(['Die'])]
    #[TestWith(['Page'])]
    #[TestWith(['Model'])]
    #[TestWith(['Override'])]
    #[TestWith(['Implement'])]
    #[TestWith(['Extend'])]
    #[TestWith(['Thi'])]
    public function testAWordOfPhpOrAClassOfTheGeneratedCodeIsRefused(string $name): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(
            $name . ' is a word of PHP or a class that the generated code uses: orbel make:controller Order',
        ));

        $this->make('controller', [$name]);
    }

    public function testEachVagueWordOfANameIsNamed(): void
    {
        $this->expectExceptionMessage('The name TempDataManager is vague (temp, data, manager)');

        $this->make('test', ['TempDataManager']);
    }

    public function testAMissingNameShowsTheCommandWithAName(): void
    {
        $this->expectExceptionObject(
            new InvalidArgumentException(
                'Give a name in PascalCase, of at most 40 characters: orbel make:middleware RequireAdmin',
            ),
        );

        $this->make('middleware', []);
    }

    /**
     * @param 'controller'|'middleware'|'command'|'test' $kind
     * @param list<string> $argv
     *
     * @return array{int, string}
     */
    private function make(string $kind, array $argv): array
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        $exitCode = new MakeCommand($this->project, $kind)->run(Arguments::parse($argv), new Output($stream));

        return [$exitCode, (string) stream_get_contents($stream, offset: 0)];
    }
}
