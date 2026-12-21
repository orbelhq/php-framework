<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Commands\MakeApiCommand;
use Orbel\Console\Output;
use Orbel\Filesystem\FilesystemException;
use Orbel\Filesystem\Folders;
use Orbel\Http\Json;
use Orbel\Routing\OpenApi;
use Orbel\Routing\Router;
use Orbel\Routing\SchemaRules;
use Orbel\Tests\Fixtures\ProjectFile;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MakeApiCommandTest extends TestCase
{
    private const array RULES = [
        'name' => 'required|string|max:80',
        'email' => 'required|email',
        'site' => 'nullable|url',
        'stock' => 'integer|min:0',
        'role' => 'string|in:admin,member',
    ];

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

    public function testTheRulesOfADocumentComeBackFromIt(): void
    {
        $route = new Router()->post('/products', static fn(): array => [])->rules(self::RULES);

        self::assertSame(self::RULES, SchemaRules::of(OpenApi::inputSchema($route)));
    }

    public function testEachResourceOfTheDocumentBecomesADomainAndItsRoutes(): void
    {
        file_put_contents($this->project . '/openapi.json', Json::encode(self::document()));
        file_put_contents(
            $this->project . '/routes/v1.php',
            "<?php\n\ndeclare(strict_types=1);\n\nuse App\\Users\\UserController;\nuse Orbel\\Routing\\Router;\n\n"
            . "return static function (Router \$router): void {\n"
            . "    \$router->get('/users', [UserController::class, 'index']);\n};\n",
        );
        mkdir($this->project . '/src/Users', 0o777, true);

        self::assertSame(['created' => ['Product'], 'skipped' => ['User']], $this->make(['--json']));
        self::assertFileExists($this->project . '/src/Products/ProductController.php');

        $routes = (string) file_get_contents($this->project . '/routes/v1.php');

        $uses = "use App\\Products\\ProductController;\nuse App\\Users\\UserController;\nuse Orbel\\Routing\\Router;\n";

        self::assertStringContainsString($uses, $routes);
        self::assertStringContainsString(
            "    \$router->get('/users', [UserController::class, 'index']);\n\n    \$router->get('/products', ",
            $routes,
        );
        self::assertStringContainsString("\$router->post('/products', [ProductController::class, 'store'])", $routes);
        self::assertStringEndsWith("->summary('Delete a product');\n};\n", $routes);
        self::assertStringContainsString(
            "        ->rules([\n            'name' => 'required|string|max:80',\n",
            $routes,
        );
        self::assertDoesNotMatchRegularExpression('/^.{121,}$/m', $routes);
    }

    public function testAListIsTypedForPhpStanAndIsNeitherAFilterNorASort(): void
    {
        $router = new Router();
        $router->version(1, static function (Router $router): void {
            $router->post('/posts', static fn(): array => [])
                ->rules(['title' => 'required|string', 'tags' => 'required|array|max:5', 'links' => 'array']);
        });
        file_put_contents(
            $this->project . '/openapi.json',
            Json::encode(new OpenApi()->document($router->routes, 'Blog', '1.0.0')),
        );
        file_put_contents($this->project . '/routes/v1.php', ProjectFile::routes());

        $this->make(['--json']);
        $model = (string) file_get_contents($this->project . '/src/Posts/Post.php');
        $routes = (string) file_get_contents($this->project . '/routes/v1.php');

        self::assertStringContainsString("        /** @var array<mixed> */\n        public array \$tags,\n", $model);
        self::assertStringContainsString(
            "        /** @var array<mixed>|null */\n        public ?array \$links = null,\n",
            $model,
        );
        self::assertStringContainsString("'title' => 'string', 'sort' => 'in:id,title,-id,-title'", $routes);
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
        $document = ['paths' => [
            '/v1/parts' => ['post' => ['requestBody' => ['content' => ['application/json' => [
                'schema' => ['type' => 'object', 'properties' => ['label' => ['type' => 'string']]],
            ]]]]],
            '/v1/gadgets' => ['post' => ['requestBody' => ['content' => ['application/json' => [
                'schema' => ['type' => 'object', 'properties' => $properties],
            ]]]]],
        ]];
        file_put_contents($this->project . '/openapi.json', Json::encode($document));

        try {
            $this->make(['--json']);
            self::fail('The document should be refused.');
        } catch (InvalidArgumentException $error) {
            self::assertStringContainsString($problem, $error->getMessage());
            self::assertStringContainsString('nothing was written', $error->getMessage());
        }

        self::assertDirectoryDoesNotExist($this->project . '/src');
        self::assertFileDoesNotExist($this->project . '/routes/v1.php');
    }

    public function testQuotesAndBackslashesOfADocumentStayText(): void
    {
        $schema = ['type' => 'object', 'properties' => [
            'mood' => ['type' => 'string', 'enum' => ["it's\\", 'say "hi"']],
        ]];
        $document = ['paths' => ['/v1/notes' => ['post' => [
            'summary' => "Create a note: it's \\ \"quoted\"",
            'requestBody' => ['content' => ['application/json' => ['schema' => $schema]]],
        ]]]];
        file_put_contents($this->project . '/openapi.json', Json::encode($document));

        self::assertSame(['created' => ['Note'], 'skipped' => []], $this->make(['--json']));

        $files = [$this->project . '/routes/v1.php', ...(array) glob($this->project . '/src/Notes/*.php')];

        foreach ($files as $file) {
            exec('php -l ' . escapeshellarg((string) $file) . ' 2>&1', $output, $status);
            self::assertSame(0, $status, implode("\n", $output));
        }

        $routes = (string) file_get_contents($this->project . '/routes/v1.php');
        self::assertStringContainsString('mood', $routes);
    }

    public function testAPathWithALineBreakIsNoResource(): void
    {
        $document = self::document();
        $paths = $document['paths'] ?? null;
        self::assertIsArray($paths);
        self::assertIsArray($paths['/v1/products'] ?? null);
        $document['paths'] = ["/v1/lamps\n" => $paths['/v1/products']];
        file_put_contents($this->project . '/openapi.json', Json::encode($document));

        self::assertSame(['created' => [], 'skipped' => []], $this->make(['--json']));
        self::assertDirectoryDoesNotExist($this->project . '/src');
    }

    public function testAMissingDocumentIsReported(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->make(['nowhere.json']);
    }

    public function testADocumentThatIsNotJsonIsReported(): void
    {
        file_put_contents($this->project . '/openapi.json', 'openapi: 3.1.0');

        $this->expectExceptionObject(
            new InvalidArgumentException('"openapi.json" is not an OpenAPI document in JSON: Syntax error.'),
        );
        $this->make([]);
    }

    public function testARoutesFileThatCannotBeWrittenIsReported(): void
    {
        file_put_contents($this->project . '/openapi.json', Json::encode(self::document()));
        mkdir($this->project . '/routes/v1.php');

        $file = $this->project . '/routes/v1.php';
        $this->expectException(FilesystemException::class);
        $this->expectExceptionMessage(sprintf('Cannot write "%s": ', $file));
        $this->make(['--json']);
    }

    public function testARoutesFileWithoutItsFunctionIsLeftAsItIs(): void
    {
        file_put_contents($this->project . '/openapi.json', Json::encode(self::document()));
        $code = "<?php\n\nreturn static function (\$router): void {\n};\n\n"
            . "\$router->get('/ping', static fn() => []);\n";
        file_put_contents($this->project . '/routes/v1.php', $code);

        try {
            $this->make(['--json']);
            self::fail('The routes file should be refused.');
        } catch (RuntimeException $error) {
            self::assertSame('routes/v1.php must end with the "};" of the function it returns.', $error->getMessage());
        }

        self::assertDirectoryDoesNotExist($this->project . '/src/Products');
        self::assertStringEqualsFile($this->project . '/routes/v1.php', $code);
    }

    /**
     * @return array<string, mixed>
     */
    private static function document(): array
    {
        $router = new Router();
        $router->version(1, static function (Router $router): void {
            $router->post('/products', static fn(): array => [])->rules(self::RULES);
            $router->post('/users', static fn(): array => [])->rules(['name' => 'required|string']);
        });

        return new OpenApi()->document($router->routes, 'Shop', '1.0.0');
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
        new MakeApiCommand($this->project)->run(Arguments::parse($argv), new Output($stream));
        rewind($stream);

        return Json::decode((string) stream_get_contents($stream));
    }
}
