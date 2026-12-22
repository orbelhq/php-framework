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
use PHPUnit\Framework\TestCase;

final class MakeApiCommandTest extends TestCase
{
    public const string NEXT = 'The rules come from the POST body; summaries, query parameters, responses, keywords '
        . 'beside a $ref, array item types and nested properties are not read. Run orbel check, add the tests of the '
        . 'routes, and a migration of each table for STORAGE_DRIVER=database.';

    private const array RULES = [
        'name' => 'required|string|max:80',
        'email' => 'required|email',
        'site' => 'nullable|url',
        'stock' => 'integer|min:0',
        'role' => 'string|in:admin,member',
    ];

    private const string USERS_ROUTES = "<?php\n\ndeclare(strict_types=1);\n\n"
        . "use App\\Users\\UserController;\nuse Orbel\\Routing\\Router;\n\n"
        . "return static function (Router \$router): void {\n"
        . "    \$router->get('/users', [UserController::class, 'index']);\n};\n";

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

    public function testEachResourceOfTheDocumentBecomesADomainUnlessItIsThere(): void
    {
        $this->writeShopWithUsers();

        self::assertSame(
            ['created' => ['Product'], 'skipped' => ['User'], 'ignored' => ['POST /v1/users'], 'next' => self::NEXT],
            $this->make(['--json']),
        );
        self::assertFileExists($this->project . '/src/Products/Interface/ProductController.php');
    }

    public function testTheRoutesOfANewDomainAreAFunctionOfTheRoutesFile(): void
    {
        $this->writeShopWithUsers();
        $this->make(['--json']);

        self::assertStringContainsString(
            "return static function (Router \$router) use (\$products): void {\n"
            . "    \$router->get('/users', [UserController::class, 'index']);\n\n    \$products(\$router);\n};\n",
            $this->routes(),
        );
        self::assertStringContainsString(
            "    \$router->post(\$path, [\$controller, 'store'])\n"
            . "        ->summary('Create a product')\n"
            . '        ->rules(ProductController::STORE);',
            $this->routes(),
        );
        self::assertStringNotContainsString("'destroy'", $this->routes());
    }

    public function testTheRulesOfANewDomainAreThoseOfItsBody(): void
    {
        $this->writeShopWithUsers();
        $this->make(['--json']);
        $controller = $this->controller('Products', 'Product');

        self::assertStringContainsString(
            "    public const array STORE = [\n        'name' => 'required|string|max:80',\n",
            $controller,
        );
        self::assertDoesNotMatchRegularExpression('/^.{121,}$/m', $controller . $this->routes());
    }

    public function testAListIsTypedForPhpStanAndIsNeitherAFilterNorASort(): void
    {
        $this->writePosts();
        $this->make(['--json']);
        $model = (string) file_get_contents($this->project . '/src/Posts/Domain/Post.php');

        self::assertStringContainsString("    /** @var array<mixed> */\n    public array \$tags;\n", $model);
        self::assertStringContainsString(
            "    /** @var array<mixed>|null */\n    public ?array \$links;\n",
            $model,
        );
        self::assertStringContainsString(
            "'title' => 'string', 'sort' => 'in:id,title,-id,-title'",
            $this->controller('Posts', 'Post'),
        );
    }

    public function testAPathWithALineBreakIsNoResource(): void
    {
        $document = self::document();
        $paths = $document['paths'] ?? null;
        self::assertIsArray($paths);
        self::assertIsArray($paths['/v1/products'] ?? null);
        $document['paths'] = ["/v1/lamps\n" => $paths['/v1/products']];
        file_put_contents($this->project . '/openapi.json', Json::encode($document));

        self::assertSame(
            ['created' => [], 'skipped' => [], 'ignored' => ["POST /v1/lamps\n"], 'next' => null],
            $this->make(['--json']),
        );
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

    /**
     * The document of products and users, in a project that has its users already.
     */
    private function writeShopWithUsers(): void
    {
        file_put_contents($this->project . '/openapi.json', Json::encode(self::document()));
        file_put_contents($this->project . '/routes/v1.php', self::USERS_ROUTES);
        mkdir($this->project . '/src/Users', 0o777, true);
    }

    /**
     * The document of posts with a required list of tags and an optional list of links.
     */
    private function writePosts(): void
    {
        $router = new Router();
        $router->version(1, static function (Router $router): void {
            $router->get('/posts', static fn(): array => []);
            $router->post('/posts', static fn(): array => [])
                ->rules(['title' => 'required|string', 'tags' => 'required|array|max:5', 'links' => 'array']);
        });
        $document = new OpenApi()->document($router->routes, 'Blog', '1.0.0');
        file_put_contents($this->project . '/openapi.json', Json::encode($document));
        file_put_contents($this->project . '/routes/v1.php', ProjectFile::routes());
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

    private function routes(): string
    {
        return (string) file_get_contents($this->project . '/routes/v1.php');
    }

    private function controller(string $domain, string $model): string
    {
        return (string) file_get_contents(
            sprintf('%s/src/%s/Interface/%sController.php', $this->project, $domain, $model),
        );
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

        return Json::decode((string) stream_get_contents($stream, offset: 0));
    }
}
