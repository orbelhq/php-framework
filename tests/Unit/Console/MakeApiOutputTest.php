<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use InvalidArgumentException;
use Orbel\Console\Arguments;
use Orbel\Console\Commands\MakeApiCommand;
use Orbel\Console\Output;
use Orbel\Filesystem\Folders;
use Orbel\Http\Json;
use Override;
use PHPUnit\Framework\TestCase;

final class MakeApiOutputTest extends TestCase
{
    private const string PING_ROUTES = "<?php\n\ndeclare(strict_types=1);\n\nuse Orbel\\Routing\\Router;\n\n"
        . "return static function (Router \$router): void {\n"
        . "    \$router->get('/ping', static fn(): array => []);\n};\n";

    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-api-' . bin2hex(random_bytes(4));
        mkdir($this->project . '/routes', 0o777, true);
        mkdir($this->project . '/src/Users', 0o777, true);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testItWritesEachVersionedResourceAndSaysWhatItSkipped(): void
    {
        $this->writeTwoVersions();

        self::assertSame(
            [0, "Created: Product, OrderLine (already there: User)\n"
                . "Not written: \"POST /v1/users\", \"GET /v2/ping\", \"POST /health\"\n"
                . 'make:api writes GET and POST of /v{n}/{plural} and GET, PATCH and DELETE of /v{n}/{plural}/{id}, '
                . "where the POST takes a JSON object with properties.\n"
                . MakeApiCommandTest::NEXT . "\n"],
            $this->make(['api.json']),
        );
        self::assertDirectoryDoesNotExist($this->project . '/src/Healths');
    }

    public function testEachDomainHasARoutesFileOfItsVersionAndTheFileOfTheVersionStaysAsItIs(): void
    {
        $this->writeTwoVersions();
        $this->make(['api.json']);
        $routes = $this->project . '/routes/';

        self::assertStringEqualsFile($routes . 'v1.php', self::PING_ROUTES);
        self::assertFileEquals(__DIR__ . '/../../Fixtures/Make/api-v1.php.snap', $routes . 'v1/products.php');
        self::assertFileExists($this->project . '/src/OrderLines/Interface/OrderLineController.php');
        self::assertStringContainsString(
            "use App\\OrderLines\\Interface\\OrderLineController;\n",
            (string) file_get_contents($routes . 'v2/order-lines.php'),
        );
        self::assertFileDoesNotExist($routes . 'v2.php');
    }

    public function testAPathWhoseNameIsVagueIsRefusedBeforeAnyFile(): void
    {
        file_put_contents($this->project . '/openapi.json', Json::encode(['paths' => [
            '/v1/order_items' => self::post(['qty' => ['type' => 'integer']]),
        ]]));

        try {
            $this->make([]);
            self::fail('A vague name should be refused.');
        } catch (InvalidArgumentException $error) {
            self::assertSame(
                'The name OrderItem is vague (item): name what it holds or does: '
                . 'rename /v1/order_items in the document',
                $error->getMessage(),
            );
        }

        self::assertDirectoryDoesNotExist($this->project . '/src/OrderItems');
    }

    public function testAVagueFieldIsRefusedBeforeAnyFile(): void
    {
        file_put_contents($this->project . '/openapi.json', Json::encode(['paths' => [
            '/v1/products' => self::post(['name' => ['type' => 'string']]),
            '/v1/orders' => self::post(['item_count' => ['type' => 'integer']]),
        ]]));

        try {
            $this->make([]);
            self::fail('A vague field should be refused.');
        } catch (InvalidArgumentException $error) {
            self::assertSame(
                'The field "item_count" of POST /v1/orders is vague (item): name what it holds: nothing was written.',
                $error->getMessage(),
            );
        }

        self::assertDirectoryDoesNotExist($this->project . '/src/Products');
    }

    public function testADomainHasOnlyTheOperationsOfTheDocument(): void
    {
        $body = self::post(['title' => ['type' => 'string', 'maxLength' => 80]], ['title']);
        file_put_contents($this->project . '/openapi.json', Json::encode(['paths' => [
            '/v1/books' => ['get' => [], ...$body],
            '/v1/books/{bookId}' => ['get' => []],
        ]]));

        $this->make([]);

        $snapshots = __DIR__ . '/../../Fixtures/MakeApi/';
        $domain = $this->project . '/src/Books/';
        self::assertFileEquals($snapshots . 'routes.snap', $this->project . '/routes/v1/books.php');
        self::assertFileEquals($snapshots . 'BookController.php.snap', $domain . 'Interface/BookController.php');
        self::assertFileEquals($snapshots . 'BookService.php.snap', $domain . 'Application/BookService.php');
    }

    public function testTheTestOfADomainCallsItsListAndItsCreation(): void
    {
        file_put_contents($this->project . '/openapi.json', Json::encode(['paths' => [
            '/v1/books' => ['get' => [], ...self::post(['title' => ['type' => 'string']], ['title'])],
            '/v1/tags' => self::post(['name' => ['type' => 'string']]),
        ]]));

        $this->make([]);

        $tests = $this->project . '/tests/Feature/';
        self::assertFileEquals(__DIR__ . '/../../Fixtures/MakeApi/BooksTest.php.snap', $tests . 'BooksTest.php');
        self::assertStringContainsString(
            "testAnEmptyTagIsCreated(): void\n    {\n        \$this->post('/v1/tags', [])\n"
                . '            ->assertCreated();',
            (string) file_get_contents($tests . 'TagsTest.php'),
        );
    }

    public function testAnOperationOfADomainAlreadyThereIsListed(): void
    {
        file_put_contents($this->project . '/openapi.json', Json::encode(['paths' => [
            '/v1/books' => ['get' => [], ...self::post(['title' => ['type' => 'string']])],
            '/v2/books' => self::post(['title' => ['type' => 'string']]),
            '/v2/books/{id}' => ['delete' => []],
            "/v1/ping\u{9b}31m\u{202e}\x7f" => ['get' => []],
        ]]));

        [, $text] = $this->make([]);

        self::assertStringStartsWith('Created: Book (already there: Book)', $text);
        self::assertStringContainsString(
            'Not written: "POST /v2/books", "DELETE /v2/books/{id}", "GET /v1/ping\\u009b31m\\u202e\\u007f"',
            $text,
        );
    }

    public function testTheJsonOfTheCommandEscapesTheControlCharactersOfTheDocument(): void
    {
        $path = "/v1/ping\u{9b}31m\u{202e}\x7f";
        file_put_contents($this->project . '/openapi.json', Json::encode(['paths' => [$path => ['get' => []]]]));

        [, $json] = $this->make(['--json']);

        self::assertSame(['GET ' . $path], Json::decode($json)['ignored'] ?? null);
        self::assertSame(1, preg_match('/^[\x20-\x7e\n]+$/D', $json));
    }

    public function testAPathInKebabCaseGivesItsDomainRouteAndTable(): void
    {
        file_put_contents($this->project . '/openapi.json', Json::encode(['paths' => [
            '/v1/loan-requests' => self::post(['amount' => ['type' => 'integer']]),
        ]]));

        $this->make([]);

        $routes = (string) file_get_contents($this->project . '/routes/v1/loan-requests.php');
        self::assertStringContainsString("    \$path = '/loan-requests';\n", $routes);
        self::assertStringContainsString(
            'Stores the table loan_requests:',
            (string) file_get_contents($this->project . '/src/LoanRequests/Infrastructure/LoanRequestRepository.php'),
        );
    }

    public function testTheRoutesKeepThePathOfTheDocument(): void
    {
        file_put_contents($this->project . '/openapi.json', Json::encode(['paths' => [
            '/v1/order_lines' => ['get' => [], ...self::post(['qty' => ['type' => 'integer']])],
            '/v1/order_lines/{orderLineId}' => ['get' => []],
        ]]));

        $this->make([]);
        $routes = (string) file_get_contents($this->project . '/routes/v1/order-lines.php');

        self::assertStringContainsString(
            "    \$path = '/order_lines';\n"
            . "    \$router->get(\$path, [\$controller, 'index'])\n"
            . "        ->summary('List the order lines')\n"
            . "        ->rules(OrderLineController::INDEX);\n\n"
            . "    \$router->get(\$path . '/{id}', [\$controller, 'show'])\n"
            . "        ->summary('Show an order line');",
            $routes,
        );
    }

    public function testAPluralInIesNamesItsModelInY(): void
    {
        file_put_contents($this->project . '/openapi.json', Json::encode(['paths' => [
            '/v1/categories' => self::post(['name' => ['type' => 'string']]),
        ]]));

        $this->make([]);

        self::assertFileExists($this->project . '/src/Categories/Interface/CategoryController.php');
        self::assertStringContainsString(
            "\$path = '/categories';",
            (string) file_get_contents($this->project . '/routes/v1/categories.php'),
        );
    }

    public function testADocumentWithoutNewResourceCreatesNothing(): void
    {
        file_put_contents($this->project . '/openapi.json', Json::encode(['paths' => []]));

        self::assertSame([0, "Created: nothing\n"], $this->make([]));
    }

    public function testNoCaseOfIdCanBeAField(): void
    {
        file_put_contents($this->project . '/openapi.json', Json::encode(['paths' => [
            '/v1/notes' => self::post(['ID' => ['type' => 'integer']]),
        ]]));

        $this->expectExceptionObject(new InvalidArgumentException(
            'The field "ID" of POST /v1/notes is not a valid field name ([a-z_][a-z0-9_]*, not id): '
            . 'nothing was written.',
        ));

        $this->make([]);
    }

    public function testTheErrorQuotesTheFieldWithItsSlashesAndEscapesWhatIsNotAscii(): void
    {
        file_put_contents($this->project . '/openapi.json', Json::encode(['paths' => [
            '/v1/notes' => self::post(["é/x\u{9b}" => ['type' => 'string']]),
        ]]));

        $this->expectExceptionMessage('The field "\\u00e9/x\\u009b" of POST /v1/notes is not a valid field name');

        $this->make([]);
    }

    /**
     * Users, which the project has, and products in version 1; order lines in version 2; a path that is no resource.
     */
    private function writeTwoVersions(): void
    {
        file_put_contents($this->project . '/api.json', Json::encode(['paths' => [
            '/v1/users' => self::post(['name' => ['type' => 'string']]),
            '/v1/products' => self::post(['name' => ['type' => 'string']], ['name']),
            '/v2/order_lines' => self::post(['qty' => ['type' => 'integer', 'minimum' => 1]]),
            '/v2/ping' => ['get' => []],
            '/health' => self::post(['ok' => ['type' => 'boolean']]),
        ]]));
        file_put_contents($this->project . '/routes/v1.php', self::PING_ROUTES);
    }

    /**
     * @param array<string, mixed> $properties
     * @param list<string> $required
     *
     * @return array<string, mixed>
     */
    private static function post(array $properties, array $required = []): array
    {
        $schema = ['type' => 'object', 'properties' => $properties];
        $schema += $required === [] ? [] : ['required' => $required];

        return ['post' => ['requestBody' => ['content' => ['application/json' => ['schema' => $schema]]]]];
    }

    /**
     * @param list<string> $argv
     *
     * @return array{int, string}
     */
    private function make(array $argv): array
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        $exitCode = new MakeApiCommand($this->project)->run(Arguments::parse($argv), new Output($stream));

        return [$exitCode, (string) stream_get_contents($stream, offset: 0)];
    }
}
