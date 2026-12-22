<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\ApiRoutes;
use Orbel\Filesystem\Folders;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ApiRoutesTest extends TestCase
{
    private const string HEAD = "<?php\n\ndeclare(strict_types=1);\n\n";

    private const string USERS = "use App\\Users\\Users;\nuse Orbel\\Routing\\Router;\n\n";

    private const string SERVED = "\n\nreturn static function (Router \$router) use (\$v1): void {\n"
        . "    \$router->version(1, ...\$v1);\n};\n";

    private string $project;

    #[Override]
    protected function setUp(): void
    {
        $this->project = sys_get_temp_dir() . '/orbel-api-routes-' . bin2hex(random_bytes(4));
        mkdir($this->project . '/routes', 0o777, true);
    }

    #[Override]
    protected function tearDown(): void
    {
        Folders::remove($this->project);
    }

    public function testADomainJoinsTheOthersOfItsVersionWithItsImport(): void
    {
        $lists = "\$v2 = [\n    Users::routes(...),\n];\n\n"
            . "// The first version.\n\$v1 = [\n    Users::routes(...),\n";
        $this->write(self::HEAD . self::USERS . $lists . '];' . self::SERVED);

        self::assertSame(
            self::HEAD . "use App\\Orders\\Orders;\n" . self::USERS . $lists
                . "    Orders::routes(...),\n];" . self::SERVED,
            new ApiRoutes($this->project)->with('Orders', 1),
        );
    }

    #[TestWith(['$v1 = [Users::routes(...)];'])]
    #[TestWith(["\$v1 = [\n    Users::routes(...)\n];"])]
    public function testADomainJoinsAListWrittenAnotherWay(string $list): void
    {
        $this->write(self::HEAD . self::USERS . $list . self::SERVED);

        self::assertStringEndsWith(
            "\$v1 = [\n    Users::routes(...),\n    Orders::routes(...),\n];" . self::SERVED,
            new ApiRoutes($this->project)->with('Orders', 1),
        );
    }

    #[TestWith(['$v1 = [];'])]
    #[TestWith(["\$v1 = [\n];"])]
    public function testADomainJoinsAnEmptyList(string $list): void
    {
        $this->write(self::HEAD . self::USERS . $list . self::SERVED);

        self::assertStringEndsWith(
            "\$v1 = [\n    Orders::routes(...),\n];" . self::SERVED,
            new ApiRoutes($this->project)->with('Orders', 1),
        );
    }

    public function testAVersionStartsWithTheDomainsOfTheOneItCopies(): void
    {
        $routes = new ApiRoutes($this->project);
        $routes->write($routes->with('Users', 1));
        $routes->write($routes->with('Orders', 1));

        $routes->copy(1, 2);

        self::assertStringEndsWith(
            "\$v2 = [\n    Users::routes(...),\n    Orders::routes(...),\n];\n\n"
            . "return static function (Router \$router) use (\$v1, \$v2): void {\n"
            . "    \$router->version(1, ...\$v1);\n    \$router->version(2, ...\$v2);\n};\n",
            (string) file_get_contents($this->project . '/' . ApiRoutes::FILE),
        );
        self::assertSame([[1, 2], 2], [$routes->versions(), $routes->lastVersion()]);
    }

    private function write(string $contents): void
    {
        file_put_contents($this->project . '/' . ApiRoutes::FILE, $contents);
    }
}
