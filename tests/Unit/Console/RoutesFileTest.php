<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\RoutesFile;
use Orbel\Filesystem\Folders;
use Orbel\Tests\Fixtures\ProjectFile;
use Override;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RoutesFileTest extends TestCase
{
    private const string LISTED = "<?php\n\nuse Orbel\\Routing\\Router;\n\n/** The domains of the shop. */\n"
        . "\$domainRoutes = [];\n\n/** Version 1. */\n"
        . "return static function (Router \$router) use (\$domainRoutes): void {\n" . self::LOOP;

    private const string LOOP = "    foreach (\$domainRoutes as \$routes) {\n        \$routes(\$router);\n    }\n};\n";

    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-routes-' . bin2hex(random_bytes(4));
        mkdir($this->project . '/routes', recursive: true);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testAFileWithoutTheListGetsItAndKeepsItsRoutes(): void
    {
        $code = $this->with('Note', ProjectFile::routes("\$router->get('/ping', static fn(): array => []);"));

        self::assertStringContainsString("\$domainRoutes = [\n    \$notes,\n];\n\nreturn static function", $code);
        self::assertStringEndsWith(
            "(Router \$router) use (\$domainRoutes): void {\n"
            . "    \$router->get('/ping', static fn(): array => []);\n\n" . self::LOOP,
            $code,
        );
    }

    public function testTheVariablesOfTheFunctionAreKept(): void
    {
        $file = "<?php\n\nuse Orbel\\Routing\\Router;\n\n\$one = 1;\n\n/** Version 1. */\n"
            . "return function (Router \$router) use (\n    \$one,\n): void {\n};\n";

        self::assertStringEndsWith(
            "/** Version 1. */\nreturn static function (Router \$router) use (\$one, \$domainRoutes): void {\n"
            . self::LOOP,
            $this->with('Note', $file),
        );
    }

    public function testEachDomainIsAFunctionBeforeTheListAndALineOfIt(): void
    {
        $code = $this->with('Tag', $this->with('Note', self::LISTED));

        self::assertStringContainsString(
            "};\n\n/** The domains of the shop. */\n\$domainRoutes = [\n    \$notes,\n    \$tags,\n];\n\n"
                . "/** Version 1. */\n",
            $code,
        );
        self::assertStringStartsWith(
            "<?php\n\nuse App\\Notes\\Interface\\NoteController;\nuse App\\Tags\\Interface\\TagController;\n"
            . "use Orbel\\Routing\\Router;\n\n\$notes = static function (Router \$router): void {\n",
            $code,
        );
        self::assertSame(1, substr_count($code, 'foreach'));
    }

    public function testAFileWithoutImportsKeepsItsCode(): void
    {
        $file = "<?php\n\nreturn static function (Router \$router): void {\n};\n";

        self::assertStringStartsWith("<?php\n\n\$notes = static function", $this->with('Note', $file));
    }

    public function testADomainThatTheFileHasIsRefused(): void
    {
        $code = $this->with('Note', self::LISTED);
        $this->expectExceptionObject(new RuntimeException('routes/v1.php already has $notes.'));

        $this->with('Note', $code);
    }

    public function testAFileThatReturnsNoFunctionIsRefused(): void
    {
        $this->expectExceptionObject(new RuntimeException(
            'routes/v1.php must end with "return static function (Router $router): void {...};".',
        ));

        $this->with('Note', "<?php\n\nreturn [];\n");
    }

    /**
     * The code of `routes/v1.php` with the routes of the model more.
     */
    private function with(string $name, string $code): string
    {
        file_put_contents($this->project . '/routes/v1.php', $code);

        return RoutesFile::in($this->project, 1)->with($name, [
            '{{name}}' => $name,
            '{{plural}}' => $name . 's',
            '{{variable}}' => RoutesFile::variable($name),
            '{{path}}' => '/' . lcfirst($name) . 's',
            '{{routes}}' => '',
        ]);
    }
}
