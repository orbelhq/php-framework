<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\ResourceRoutes;
use Orbel\Console\RoutesFile;
use Orbel\Console\Stub;
use Orbel\Data\Plural;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class RoutesFileTest extends TestCase
{
    private const string USE = 'use App\Orders\Interface\OrderController;';

    public function testANewVersionHasOneFunctionPerDomainAndOneCallEach(): void
    {
        $first = RoutesFile::of(null, 2)->with(self::values('Order'));
        $second = RoutesFile::of($first, 2)->with(self::values('Product'));

        self::assertSame(
            "<?php\n\ndeclare(strict_types=1);\n\n" . self::USE . "\n"
            . "use App\\Products\\Interface\\ProductController;\nuse Orbel\\Routing\\Router;\n\n"
            . self::routes('Order') . "\n" . self::routes('Product') . "\n"
            . "return static function (Router \$router) use (\$orders, \$products): void {\n"
            . "    \$orders(\$router);\n    \$products(\$router);\n};\n",
            $second,
        );
    }

    public function testTheDocblockOfTheReturnedFunctionStaysOnIt(): void
    {
        $code = "<?php\n\nuse Orbel\\Routing\\Router;\n\n/**\n * Version 1.\n */\n"
            . "return function (Router \$router): void {\n    \$router->get('/', static fn(): array => []);\n};\n";

        self::assertSame(
            "<?php\n\n" . self::USE . "\nuse Orbel\\Routing\\Router;\n\n" . self::routes('Order') . "\n"
            . "/**\n * Version 1.\n */\nreturn static function (Router \$router) use (\$orders): void {\n"
            . "    \$router->get('/', static fn(): array => []);\n\n    \$orders(\$router);\n};\n",
            RoutesFile::of($code, 1)->with(self::values('Order')),
        );
    }

    public function testManyDomainsStayWithin120CharactersALine(): void
    {
        $code = array_reduce(
            range('A', 'L'),
            static fn(?string $code, string $letter): string => RoutesFile::of($code, 1)
                ->with(self::values('Product' . $letter)),
        );

        self::assertIsString($code);
        self::assertDoesNotMatchRegularExpression('/^.{121,}$/m', $code);
        self::assertStringContainsString("use (\n    \$productAs,\n    \$productBs,\n", $code);
        self::assertStringContainsString("    \$productLs,\n): void {\n    \$productAs(\$router);\n", $code);
    }

    public function testADomainThatTheFileHasAlreadyIsRefused(): void
    {
        $routes = RoutesFile::of(null, 1)->with(self::values('Order'));

        $this->expectExceptionObject(new RuntimeException('routes/v1.php already has $orders.'));
        RoutesFile::of($routes, 1)->with(self::values('Order'));
    }

    private static function routes(string $name): string
    {
        return Stub::render('routes', self::values($name));
    }

    /**
     * @return array<string, string>
     */
    private static function values(string $name): array
    {
        return [
            '{{name}}' => $name,
            '{{plural}}' => Plural::of($name),
            '{{variablePlural}}' => lcfirst(Plural::of($name)),
            ...ResourceRoutes::values($name, [], '/' . Plural::route($name)),
        ];
    }
}
