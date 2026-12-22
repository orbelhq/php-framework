<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Commands\MakeApiCommand;
use Orbel\Console\Output;
use Orbel\Filesystem\Folders;
use Orbel\Http\Json;
use Orbel\Routing\OpenApi;
use Orbel\Routing\Route;
use Orbel\Routing\Router;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * What `make:api` refuses to write, and the text of a document that it writes as text.
 */
final class MakeApiSafetyTest extends TestCase
{
    /** The routes of products that the project has already, without their domain. */
    private const string PRODUCTS_ROUTES = "<?php\n\nreturn static function (\$router): void {\n};\n";

    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-api-' . bin2hex(random_bytes(4));
        mkdir($this->project . '/routes', 0o777, true);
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
        self::assertDirectoryDoesNotExist($this->project . '/routes/v1');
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
            self::assertDirectoryDoesNotExist($this->project . '/routes/v1');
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
            $this->project . '/routes/v1/notes.php',
            $this->project . '/tests/Feature/NotesTest.php',
            ...(array) glob($this->project . '/src/Notes/{,*/}*.php', GLOB_BRACE),
        ];
        $lints = array_map(static fn(mixed $file): string => self::lint((string) $file), $files);

        self::assertCount(8, $lints);
        self::assertSame([], preg_grep('/^No syntax errors detected in /', $lints, PREG_GREP_INVERT));
        self::assertStringContainsString(
            'mood',
            (string) file_get_contents($this->project . '/src/Notes/Interface/NoteController.php'),
        );
    }

    public function testARoutesFileOfTheDomainAlreadyThereIsRefusedBeforeAnyFile(): void
    {
        $this->writeShop();
        $routes = $this->writeProductsRoutes();
        $this->expectExceptionObject(new RuntimeException('routes/v1/products.php already exists.'));

        try {
            $this->make();
        } finally {
            self::assertDirectoryDoesNotExist($this->project . '/src/Products');
            self::assertStringEqualsFile($routes, self::PRODUCTS_ROUTES);
        }
    }

    public function testARoutesFileThereAlreadyAfterANewDomainStopsTheCommandBeforeAnyFile(): void
    {
        $this->writeShop('/apples', '/products');
        $this->writeProductsRoutes();
        $this->expectExceptionObject(new RuntimeException('routes/v1/products.php already exists.'));

        try {
            $this->make();
        } finally {
            self::assertDirectoryDoesNotExist($this->project . '/src');
            self::assertFileDoesNotExist($this->project . '/routes/v1/apples.php');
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
     * The routes file of products, which the project has without their domain.
     */
    private function writeProductsRoutes(): string
    {
        $routes = $this->project . '/routes/v1/products.php';
        mkdir(dirname($routes), 0o777, true);
        file_put_contents($routes, self::PRODUCTS_ROUTES);

        return $routes;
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
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        new MakeApiCommand($this->project)->run(Arguments::parse(['--json']), new Output($stream));

        return Json::decode((string) stream_get_contents($stream, offset: 0));
    }
}
