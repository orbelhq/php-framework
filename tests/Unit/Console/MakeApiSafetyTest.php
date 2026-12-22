<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use InvalidArgumentException;
use Orbel\Console\Commands\MakeApiCommand;
use Orbel\Filesystem\Folders;
use Orbel\Http\Json;
use Orbel\Routing\OpenApi;
use Orbel\Routing\Route;
use Orbel\Routing\Router;
use Orbel\Tests\Fixtures\CommandRun;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What `make:api` refuses to write, and the text of a document that it writes as text.
 */
final class MakeApiSafetyTest extends TestCase
{
    /** A routes file that returns no function that Orbel can add a line to. */
    private const string FOREIGN_ROUTES = "<?php\n\nreturn App\\Routes::declare(...);\n";

    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-api-' . bin2hex(random_bytes(4));
        mkdir($this->project . '/routes', 0o777, true);
        copy(dirname(__DIR__, 2) . '/Fixtures/Make/phpstan.neon.dist', $this->project . '/phpstan.neon.dist');
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function trapped(): array
    {
        $code = "x = null) {} } file_put_contents('/tmp/orbel-pwned', 'x'); class Y { function z(\$a";

        return [
            'code in a name' => [[$code => ['type' => 'string']], 'is not a valid field name'],
            'a quote in a name' => [
                ["a' => 1] + [phpinfo()] + ['b" => ['type' => 'string']],
                'is not a valid field name',
            ],
            'the id' => [['id' => ['type' => 'integer']], 'is not a valid field name'],
            'a rule in an enum' => [['role' => ['type' => 'string', 'enum' => ['user', 'admin|unique:users']]], 'enum'],
            'a comma in an enum' => [['role' => ['type' => 'string', 'enum' => ['a,b']]], 'enum'],
            'a newline in an enum' => [['role' => ['type' => 'string', 'enum' => ["a\nb"]]], 'enum'],
            'an object in an enum' => [['role' => ['type' => 'string', 'enum' => [['a']]]], 'enum'],
            'a bound that is text' => [['name' => ['type' => 'string', 'maxLength' => '80|unique:users']], 'maxLength'],
        ];
    }

    /**
     * @param array<string, mixed> $properties
     */
    #[DataProvider('trapped')]
    public function testADocumentThatWouldWriteCodeWritesNothing(array $properties, string $problem): void
    {
        $this->writePartsAndGadgets($properties);

        try {
            $this->make();
            self::fail('The document should be refused.');
        } catch (InvalidArgumentException $error) {
            self::assertStringContainsString($problem, $error->getMessage());
            self::assertStringContainsString('nothing was written', $error->getMessage());
        }

        self::assertDirectoryDoesNotExist($this->project . '/src');
        self::assertFileDoesNotExist($this->project . '/routes/api.php');
    }

    public function testAnEnumReachedByAReferenceIsCheckedLikeAnother(): void
    {
        $schema = ['type' => 'object', 'properties' => ['role' => ['$ref' => '#/components/schemas/Role']]];
        file_put_contents($this->project . '/openapi.json', Json::encode([
            'paths' => ['/v1/members' => ['post' => ['requestBody' => ['content' => [
                'application/json' => ['schema' => $schema],
            ]]]]],
            'components' => ['schemas' => ['Role' => ['type' => 'string', 'enum' => ['user', 'admin|unique:users']]]],
        ]));

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('enum');

        try {
            $this->make();
        } finally {
            self::assertDirectoryDoesNotExist($this->project . '/src');
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function laterReferences(): iterable
    {
        $body = ['content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Missing']]]];

        yield 'a schema that is not there' => [['post' => ['requestBody' => $body]]];

        yield 'a path item of another file' => [['$ref' => 'paths.json#/books']];
    }

    /**
     * @param array<string, mixed> $booksPath
     */
    #[DataProvider('laterReferences')]
    public function testAReferenceThatCannotBeFollowedAfterAGoodResourceWritesNothing(array $booksPath): void
    {
        $schema = ['type' => 'object', 'properties' => ['name' => ['type' => 'string']]];
        $body = ['content' => ['application/json' => ['schema' => $schema]]];
        file_put_contents($this->project . '/openapi.json', Json::encode(['paths' => [
            '/v1/authors' => ['post' => ['requestBody' => $body]],
            '/v1/books' => $booksPath,
        ]]));

        $this->expectExceptionMessage('make:api cannot follow the reference');

        try {
            $this->make();
        } finally {
            self::assertDirectoryDoesNotExist($this->project . '/src');
            self::assertFileDoesNotExist($this->project . '/routes/api.php');
        }
    }

    public function testAFractionalBoundIsANumber(): void
    {
        $this->writePartsAndGadgets(['weight' => ['type' => 'number', 'minimum' => 0.5]]);

        self::assertSame(
            ['created' => ['Part', 'Gadget'], 'skipped' => [], 'ignored' => [], 'next' => MakeApiCommandTest::NEXT],
            $this->make(),
        );
    }

    public function testQuotesAndBackslashesOfADocumentStayText(): void
    {
        $this->writeNotes();

        self::assertSame(
            ['created' => ['Note'], 'skipped' => [], 'ignored' => [], 'next' => MakeApiCommandTest::NEXT],
            $this->make(),
        );

        $files = [
            $this->project . '/routes/api.php',
            $this->project . '/tests/Feature/NotesTest.php',
            ...(array) glob($this->project . '/src/Notes/{,*/}*.php', GLOB_BRACE),
        ];
        $lints = array_map(static fn(mixed $file): string => self::lint((string) $file), $files);

        self::assertCount(9, $lints);
        self::assertSame([], preg_grep('/^No syntax errors detected in /', $lints, PREG_GREP_INVERT));
        self::assertStringContainsString(
            'mood',
            (string) file_get_contents($this->project . '/src/Notes/Interface/NoteController.php'),
        );
    }

    public function testARoutesFileThatCannotListTheDomainStopsTheCommandBeforeAnyFile(): void
    {
        $this->writeShop('/apples', '/products');
        file_put_contents($this->project . '/routes/api.php', self::FOREIGN_ROUTES);
        $this->expectExceptionMessage('routes/api.php must return static function (Router $router) use ($v1)');

        try {
            $this->make();
        } finally {
            self::assertDirectoryDoesNotExist($this->project . '/src');
            self::assertStringEqualsFile($this->project . '/routes/api.php', self::FOREIGN_ROUTES);
        }
    }

    public function testAModuleMapThatCannotListTheDomainStopsTheCommandBeforeAnyFile(): void
    {
        $this->writeShop('/apples', '/products');
        file_put_contents($this->project . '/phpstan.neon.dist', "parameters:\n    orbel:\n        modules: {}\n");
        $this->expectExceptionMessage('phpstan.neon.dist cannot list App\\Apples: write "modules:" first');

        try {
            $this->make();
        } finally {
            self::assertDirectoryDoesNotExist($this->project . '/src');
            self::assertFileDoesNotExist($this->project . '/routes/api.php');
        }
    }

    public function testATestThereAlreadyStopsTheCommandBeforeAnyFile(): void
    {
        $this->writeShop('/apples', '/products');
        mkdir($this->project . '/tests/Feature', 0o777, true);
        file_put_contents($this->project . '/tests/Feature/ProductsTest.php', '<?php');
        $this->expectExceptionObject(new RuntimeException('tests/Feature/ProductsTest.php already exists.'));

        try {
            $this->make();
        } finally {
            self::assertDirectoryDoesNotExist($this->project . '/src');
        }
    }

    /**
     * A safe resource first, then one whose body has these properties.
     *
     * @param array<string, mixed> $properties
     */
    private function writePartsAndGadgets(array $properties): void
    {
        $body = static fn(array $properties): array => ['post' => ['requestBody' => ['content' => [
            'application/json' => ['schema' => ['type' => 'object', 'properties' => $properties]],
        ]]]];
        $document = ['paths' => [
            '/v1/parts' => $body(['label' => ['type' => 'string']]),
            '/v1/gadgets' => $body($properties),
        ]];
        file_put_contents($this->project . '/openapi.json', Json::encode($document));
    }

    private function writeNotes(): void
    {
        $schema = ['type' => 'object', 'properties' => [
            'mood' => ['type' => 'string', 'enum' => ["it's\\", 'say "hi"']],
        ]];
        $document = ['paths' => ['/v1/notes' => ['post' => [
            'summary' => "Create a note: it's \\ \"quoted\"",
            'requestBody' => ['content' => ['application/json' => ['schema' => $schema]]],
        ]]]];
        file_put_contents($this->project . '/openapi.json', Json::encode($document));
    }

    /**
     * The document of a shop whose resources, products by default, each take a required name.
     */
    private function writeShop(string ...$paths): void
    {
        $router = new Router();
        $router->version(1, static function (Router $router) use ($paths): void {
            $post = static fn(string $path): Route => $router->post($path, static fn(): array => [])
                ->rules(['name' => 'required|string']);
            array_map($post, $paths === [] ? ['/products'] : $paths);
        });
        $document = new OpenApi()->document($router->routes, 'Shop', '1.0.0');
        file_put_contents($this->project . '/openapi.json', Json::encode($document));
    }

    /**
     * What `php -l` says of a file.
     */
    private static function lint(string $file): string
    {
        exec('php -l ' . escapeshellarg($file) . ' 2>&1', $output);

        return implode("\n", $output);
    }

    /**
     * @return array<mixed>
     */
    private function make(): array
    {
        return Json::decode(CommandRun::of(new MakeApiCommand($this->project), ['--json'])[1]);
    }
}
