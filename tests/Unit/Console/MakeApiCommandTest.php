<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Commands\MakeApiCommand;
use Orbel\Console\Output;
use Orbel\Http\Json;
use Orbel\Routing\OpenApi;
use Orbel\Routing\Router;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class MakeApiCommandTest extends TestCase
{
    private const RULES = [
        'name' => 'required|string|max:80',
        'email' => 'required|email',
        'site' => 'nullable|url',
        'stock' => 'integer|min:0',
        'role' => 'string|in:admin,member',
    ];

    private string $project;

    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-api-' . bin2hex(random_bytes(4));
        mkdir($this->project . '/routes', 0o777, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->project));
    }

    public function testTheRulesOfADocumentComeBackFromIt(): void
    {
        $route = (new Router())->post('/products', static fn(): array => [])->rules(self::RULES);

        self::assertSame(self::RULES, OpenApi::rules(OpenApi::inputSchema($route)));
    }

    public function testEachResourceOfTheDocumentBecomesADomainAndItsRoutes(): void
    {
        file_put_contents($this->project . '/openapi.json', Json::encode(self::document()));
        file_put_contents(
            $this->project . '/routes/v1.php',
            "<?php\n\ndeclare(strict_types=1);\n\nuse App\\Users\\UserController;\nuse Orbel\\Routing\\Router;\n\n"
            . "\$router->get('/users', [UserController::class, 'index']);\n",
        );
        mkdir($this->project . '/src/Users', 0o777, true);

        self::assertSame(['created' => ['Product'], 'skipped' => ['User']], $this->make(['--json']));
        self::assertFileExists($this->project . '/src/Products/ProductController.php');

        $routes = (string) file_get_contents($this->project . '/routes/v1.php');

        $uses = "use App\\Products\\ProductController;\nuse App\\Users\\UserController;\nuse Orbel\\Routing\\Router;\n";

        self::assertStringContainsString($uses, $routes);
        self::assertStringContainsString("\$router->post('/products', [ProductController::class, 'store'])", $routes);
        self::assertStringEndsWith("->summary('Delete a product');\n", $routes);
        self::assertStringContainsString("    ->rules([\n        'name' => 'required|string|max:80',\n", $routes);
        self::assertDoesNotMatchRegularExpression('/^.{121,}$/m', $routes);
    }

    public function testAMissingDocumentIsReported(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->make(['nowhere.json']);
    }

    public function testARoutesFileThatCannotBeWrittenIsReported(): void
    {
        file_put_contents($this->project . '/openapi.json', Json::encode(self::document()));
        mkdir($this->project . '/routes/v1.php');

        $this->expectExceptionObject(new RuntimeException('Cannot write routes/v1.php.'));
        $this->make(['--json']);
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

        return (new OpenApi('Shop', '1.0.0'))->document($router->routes());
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
        (new MakeApiCommand($this->project))->run(Arguments::parse($argv), new Output($stream));
        rewind($stream);

        return Json::decode((string) stream_get_contents($stream));
    }
}
