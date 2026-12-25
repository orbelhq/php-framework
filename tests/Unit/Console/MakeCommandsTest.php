<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use InvalidArgumentException;
use Orbel\Console\Commands\DbSeedCommand;
use Orbel\Console\Commands\MakeMigrationCommand;
use Orbel\Console\Commands\MakeResourceCommand;
use Orbel\Console\Commands\MakeSeedCommand;
use Orbel\Console\Commands\MigrateCommand;
use Orbel\Console\TableSql;
use Orbel\Database\Database;
use Orbel\Database\Dialect;
use Orbel\Filesystem\Files;
use Orbel\Idempotency\Keys;
use Orbel\Tests\Fixtures\CommandRun;
use Orbel\Tests\Fixtures\Processes;
use Orbel\Tests\Fixtures\ProjectTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;

final class MakeCommandsTest extends ProjectTestCase
{
    private const string TABLE = 'database/migrations/0002_create_product_lines.sql';

    public function testAMigrationTakesTheNextNumber(): void
    {
        $printed = CommandRun::passed(new MakeMigrationCommand($this->project), ['create_orders']);

        self::assertSame(
            "Written: database/migrations/0002_create_orders.sql\nWrite its SQL, then run orbel migrate.\n",
            $printed,
        );
        self::assertSame(
            "-- create_orders: applied once by orbel migrate, in a transaction.\n",
            $this->contents('database/migrations/0002_create_orders.sql'),
        );
    }

    public function testMigrationsMadeAtOnceNeverShareAFile(): void
    {
        $code = <<<'PHP'
            require $argv[1] . '/vendor/autoload.php';
            $command = new Orbel\Console\Commands\MakeMigrationCommand($argv[2]);
            time_sleep_until((float) $argv[3]);
            try {
                Orbel\Tests\Fixtures\CommandRun::passed($command, ['create_orders']);
            } catch (RuntimeException $error) {
                exit(str_contains($error->getMessage(), 'exists') ? 9 : 1);
            }
            PHP;
        $start = sprintf('%.3F', microtime(true) + 0.5);
        $exits = Processes::exits([PHP_BINARY, '-r', $code, dirname(__DIR__, 3), $this->project, $start], 8);
        $made = Files::matching($this->project . '/database/migrations/*_create_orders.sql');

        self::assertNotEmpty($made);
        self::assertSame([...array_fill(0, count($made), 0), ...array_fill(0, 8 - count($made), 9)], $exits);
    }

    public function testTheTableOfTheIdempotencyKeysIsWrittenWhole(): void
    {
        $file = 'database/migrations/0002_create_idempotency_keys.sql';
        $printed = CommandRun::passed(new MakeMigrationCommand($this->project), ['idempotency']);
        self::assertSame("Written: {$file}\nRun orbel migrate.\n", $printed);

        $database = Database::open('sqlite::memory:', '');
        $database->runScript($this->contents($file));
        new Keys($database, 60)->check();
        self::assertSame([1], array_column($database->select(
            "SELECT COUNT(*) AS found FROM sqlite_master WHERE name = 'idempotency_keys_expires_at'",
        ), 'found'));
    }

    #[TestWith([Dialect::Mysql, 'MEDIUMTEXT'])]
    #[TestWith([Dialect::Postgres, 'TEXT'])]
    public function testAKeptAnswerFitsItsColumn(Dialect $dialect, string $type): void
    {
        self::assertStringContainsString(" response {$type} NOT NULL", new TableSql($dialect)->idempotencyKeys());
    }

    #[TestWith([''])]
    #[TestWith(['Create'])]
    #[TestWith(['../orders'])]
    public function testAMigrationNeedsAPlainName(string $name): void
    {
        $this->expectExceptionObject(
            new InvalidArgumentException('Give a name in snake_case: orbel make migration create_orders'),
        );

        CommandRun::of(new MakeMigrationCommand($this->project), [$name]);
    }

    public function testASeedTakesTheNextNumberAndRuns(): void
    {
        $file = 'database/seeds/0002_orders.php';
        $printed = CommandRun::passed(new MakeSeedCommand($this->project), ['orders']);
        self::assertSame("Written: {$file}\nWrite its rows, then run orbel db seed.\n", $printed);

        $this->write($file, str_replace("'orders', 0", "'orders', 2", $this->contents($file)));
        CommandRun::passed(new MigrateCommand($this->project), []);
        $seeded = CommandRun::passed(new DbSeedCommand($this->project), []);
        self::assertSame("Rows added: books: 3, orders: 2\n", $seeded);
    }

    public function testASeedNeedsAPlainName(): void
    {
        $this->expectExceptionObject(
            new InvalidArgumentException('Give a name in snake_case: orbel make seed orders'),
        );

        CommandRun::of(new MakeSeedCommand($this->project), ['../orders']);
    }

    public function testAResourceIsWrittenWithItsTableItsTestAndItsRoutes(): void
    {
        $domain = array_map(static fn(string $name): string => "src/ProductLines/{$name}.php", [
            'ProductLineRoutes', 'ProductLineController', 'CreateProductLineParams',
            'UpdateProductLineParams', 'ListProductLinesParams', 'ProductLineResponse',
            'ProductLineService', 'ProductLine',
        ]);

        self::assertSame([
            'tests/Feature/ProductLinesTest.php',
            ...$domain,
            self::TABLE,
            'bootstrap/routes.php',
        ], $this->makeProductLine()['files'] ?? null);
    }

    public function testAResourceIsListedInTheLastVersion(): void
    {
        $this->makeProductLine();

        self::assertStringContainsString(
            "use App\ProductLines\ProductLineRoutes;\nuse Orbel\Foundation\Application;\n",
            $this->contents('bootstrap/routes.php'),
        );
        self::assertStringContainsString(
            '->version(2, BookRoutes::all(), ProductLineRoutes::all())',
            $this->contents('bootstrap/routes.php'),
        );
    }

    public function testTheParamsOfAChangeAreAClassOfTheirOwn(): void
    {
        $this->makeProductLine();
        $change = $this->contents('src/ProductLines/UpdateProductLineParams.php');
        $rules = ['Date', 'Max', 'Min', 'Params'];

        self::assertStringContainsString("#[Partial]\nfinal class UpdateProductLineParams extends Params\n", $change);
        self::assertStringContainsString("use DateTimeImmutable;\nuse Orbel\\Validation\\Date;\n", $change);
        self::assertStringContainsString("#[Min(1), Max(255)]\n    public string \$name;\n", $change);
        self::assertSame([...$rules, 'Partial'], self::validationImports($change));
        self::assertSame(
            $rules,
            self::validationImports($this->contents('src/ProductLines/CreateProductLineParams.php')),
        );
    }

    /**
     * @return list<string>
     */
    private static function validationImports(string $code): array
    {
        preg_match_all('/^use Orbel\\\\Validation\\\\(\w+);$/m', $code, $imports);

        return $imports[1];
    }

    public function testAFieldHasItsRulesAndItsColumn(): void
    {
        $this->makeProductLine();

        self::assertStringContainsString(
            "    #[Min(1), Max(255)]\n    public string \$name;\n\n    public float \$price;\n\n    #[Date]\n"
            . "    public string \$sold_on;\n\n    public DateTimeImmutable \$seen_at;\n",
            $this->contents('src/ProductLines/CreateProductLineParams.php'),
        );
        self::assertSame(<<<'SQL'
            CREATE TABLE "product_lines" (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                "name" VARCHAR(255) NOT NULL,
                "price" DOUBLE PRECISION NOT NULL,
                "sold_on" DATE NOT NULL,
                "seen_at" TEXT NOT NULL
            );

            SQL, $this->contents(self::TABLE));
    }

    /**
     * @return array<array-key, mixed>
     */
    private function makeProductLine(): array
    {
        return self::json(new MakeResourceCommand($this->project), [
            'ProductLine', 'name:string', 'price:number', 'sold_on:date', 'seen_at:datetime',
        ]);
    }

    public function testAVersionWithADomainPerLineKeepsItsForm(): void
    {
        $line = "\n        BookRoutes::all(),";
        $this->write('bootstrap/routes.php', str_replace(
            '->version(2, BookRoutes::all())',
            "->version(\n        2,{$line}\n    )",
            $this->contents('bootstrap/routes.php'),
        ));
        CommandRun::passed(new MakeResourceCommand($this->project), ['Lamp', 'name:string']);

        self::assertStringContainsString(
            "->version(\n        2,{$line}\n        LampRoutes::all(),\n    )",
            $this->contents('bootstrap/routes.php'),
        );
    }

    public function testATestThatIsThereStopsTheResource(): void
    {
        $this->write('tests/Feature/LampsTest.php', 'mine');
        $this->expectExceptionObject(
            new RuntimeException('tests/Feature/LampsTest.php exists already: nothing was written.'),
        );

        CommandRun::of(new MakeResourceCommand($this->project), ['Lamp', 'name:string']);
    }

    /**
     * @param list<string> $argv
     */
    #[TestWith([['lamp', 'name:string'], 'The name "lamp" is not in PascalCase, or has over 24 characters: '])]
    #[TestWith([['Class', 'name:string'], 'The name "Class" is a word of PHP or of the framework: '])]
    #[TestWith([['Manager', 'name:string'], 'The name "Manager" is vague: name what it holds: '])]
    #[TestWith([['Lamp'], 'Give it one field or more, such as name:string.'])]
    #[TestWith([['Lamp', 'name:string', 'name:url'], 'Two fields have the same name.'])]
    #[TestWith([['Lamp', 'name'], 'Write the field "name" as name:type, with string, email, url, '])]
    #[TestWith([['Lamp', 'id:integer'], '"id" is no name of a field: write it as price or in_stock'])]
    #[TestWith([['Lamp', 'inStock:boolean'], '"inStock" is no name of a field'])]
    public function testAWrongArgumentIsRefused(array $argv, string $message): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage($message);

        CommandRun::of(new MakeResourceCommand($this->project), $argv);
    }
}
