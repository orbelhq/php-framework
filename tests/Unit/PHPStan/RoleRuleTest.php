<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\RoleRule;
use Orbel\Tests\Fixtures\RuleClasses;
use Override;
use PHPStan\Analyser\Error;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<RoleRule>
 */
final class RoleRuleTest extends RuleTestCase
{
    private const string STORAGE = ' is storage, which only the service or the Infrastructure of a domain uses.';

    private const string HTTP = ' is HTTP, which only the controller or the Http of a domain uses.';

    private const string BESIDE = ' is not for this role: routes use the controller, which uses the service, which '
        . 'uses the model. In layers, Http uses Application, which uses Domain; Infrastructure implements their ports.';

    public function testTheRoutesOfTheApiListDomainsAndNothingElse(): void
    {
        $refusal = ': bootstrap/routes.php lists the routes or the module of each domain, and '
            . 'uses nothing else of it.';

        $this->refuses('bootstrap/routes.phps', [
            ['App\Orders\OrderController' . $refusal, 10],
            ['Orbel\Database\Database' . $refusal, 10],
        ]);
    }

    public function testWhatStartsTheApiBindsAndOpensNothing(): void
    {
        $refusal = ': bootstrap/ and public/ start the API. They use the core and the errors of a domain, and bind a '
            . 'port; the database is only given, as Orbel\Data\Tables or Orbel\Database\Database.';

        $this->refuses('bootstrap/app.phps', [
            ['App\Orders\OrderRoutes' . $refusal, 21],
            ['App\Orders\OrderController' . $refusal, 23],
            ['App\Orders\OrderJobs' . $refusal, 24],
            ['App\Orders\OrderService' . $refusal, 25],
            ['App\Sales\Application\SellBook' . $refusal, 26],
            ['App\Sales\Infrastructure\SqlSales' . $refusal, 27],
            ['PDO' . $refusal, 28],
            ['Orbel\Data\Table' . $refusal, 29],
            ['pg_connect()' . $refusal, 31],
        ]);
    }

    public function testAJobCallsTheServiceWithoutARequest(): void
    {
        $elsewhere = ' belongs to App\Sales: another domain, or a seed, calls its service.';

        $this->refuses('src/Orders/OrderJobs.phps', [
            ['Orbel\Data\Tables' . self::STORAGE, 13],
            ['App\Orders\OrderResponse' . self::BESIDE, 15],
            ['Orbel\Http\Created' . self::HTTP, 15],
            ['App\Sales\Infrastructure\SqlSales' . $elsewhere, 17],
        ]);
    }

    public function testAModuleOnlyGivesTheDatabase(): void
    {
        $refusal = ' opens the storage: a module gives Orbel\Data\Tables, or Orbel\Database\Database, to an adapter.';

        $this->refuses('src/Orders/OrderModule.phps', [
            ['PDO' . $refusal, 18],
            ['Doctrine\DBAL\Connection' . $refusal, 18],
            ['mysqli_connect()' . $refusal, 20],
        ]);
    }

    public function testAnyCodeOfALayerHasItsRole(): void
    {
        $this->refuses('src/Sales/Application/Kinds.phps', [
            ['Orbel\Data\Tables' . self::STORAGE, 15],
            ['App\Sales\Infrastructure\SqlSales' . self::BESIDE, 20],
            ['Illuminate\Database\Eloquent\Model' . self::STORAGE, 25],
            ['Orbel\Data\Tables' . self::STORAGE, 28],
            ['Orbel\Data\Tables' . self::STORAGE, 31],
        ]);
    }

    public function testEachClassOfAFileHasItsOwnRole(): void
    {
        $this->refuses('src/Orders/Three.phps', [['Orbel\Data\Tables' . self::STORAGE, 16]]);
    }

    public function testATraitIsNeverAService(): void
    {
        $this->refuses('src/Orders/ReadsOrdersService.phps', [['App\Orders\OrderResponse' . self::BESIDE, 13]]);
    }

    public function testAClassBesideTheDomainsHasNoRole(): void
    {
        $this->refuses('src/Kernel.phps', []);
    }

    public function testAMiddlewareOfTheApiIsTechnical(): void
    {
        $refusal = ': a middleware of bootstrap/ is technical, it uses no storage, and nothing of a domain but its '
            . 'routes or its module. One of a domain goes in its folder.';

        $this->refuses('bootstrap/Middleware/Audit.phps', [
            ['App\Orders\OrderService' . $refusal, 14],
            ['Orbel\Database\Database' . $refusal, 14],
        ]);
    }

    public function testASeedCallsTheServiceOfADomain(): void
    {
        $this->refuses('database/seeds/orders.phps', [
            ['App\Orders\OrderResponse belongs to App\Orders: another domain, or a seed, calls its service.', 10],
        ]);
    }

    public function testAControllerKnowsNoStorageNorTheControllerOfAnotherDomain(): void
    {
        $elsewhere = ' belongs to App\Users: another domain, or a seed, calls its service.';

        $this->refuses('src/Orders/OrderController.phps', [
            ['App\Users\UserController' . $elsewhere, 18],
            ['Orbel\Data\Tables' . self::STORAGE, 16],
            ['App\Orders\OrderRoutes' . self::BESIDE, 20],
        ]);
    }

    public function testAServiceKnowsNoHttpBeyondAFile(): void
    {
        $this->refuses('src/Orders/OrderService.phps', [
            ['Orbel\Http\HttpException' . self::HTTP, 19],
            ['Psr\Http\Message\ServerRequestInterface' . self::HTTP, 17],
            ['App\Orders\OrderResponse' . self::BESIDE, 22],
        ]);
    }

    public function testAModelKnowsNothingElse(): void
    {
        $this->refuses('src/Orders/Order.phps', [
            ['PDO' . self::STORAGE, 17],
            ['App\Orders\OrderService' . self::BESIDE, 17],
        ]);
    }

    public function testAClassWithoutARoleKeepsTheAnswersOut(): void
    {
        $this->refuses('src/Orders/OrderStatus.phps', [
            ['App\Orders\OrderResponse' . self::BESIDE, 14],
        ]);
    }

    public function testADomainKnowsNoOtherLayer(): void
    {
        $this->refuses('src/Sales/Domain/Sale.phps', [
            ['App\Sales\Application\SellBook' . self::BESIDE, 24],
            ['Orbel\Data\Tables' . self::STORAGE, 24],
            ['PDO' . self::STORAGE, 24],
            ['Orbel\Http\HttpException' . self::HTTP, 30],
        ]);
    }

    public function testAnApplicationKnowsNeitherHttpNorTheStorage(): void
    {
        $elsewhere = ' belongs to App\Orders: another domain, or a seed, calls its service.';

        $this->refuses('src/Sales/Application/SaleService.phps', [
            ['App\Sales\Infrastructure\SqlSales' . self::BESIDE, 18],
            ['Orbel\Database\Database' . self::STORAGE, 18],
            ['App\Sales\Http\SaleParams' . self::BESIDE, 20],
            ['App\Orders\Infrastructure\SqlOrders' . $elsewhere, 20],
            ['Orbel\Http\Created' . self::HTTP, 20],
        ]);
    }

    public function testAnInfrastructureKnowsTheStorageButNotWhatFacesTheClient(): void
    {
        $this->refuses('src/Sales/Infrastructure/SqlSales.phps', [
            ['App\Sales\Http\SaleResponse' . self::BESIDE, 18],
            ['App\Sales\SaleModule' . self::BESIDE, 18],
        ]);
    }

    public function testAControllerOfAnyFolderKnowsNoStorage(): void
    {
        $this->refuses('src/Sales/UI/Http/SaleController.phps', [
            ['App\Sales\Infrastructure\SqlSales' . self::BESIDE, 15],
            ['Orbel\Database\Database' . self::STORAGE, 15],
        ]);
        $this->refuses('src/Sales/Http/Clock.phps', [
            ['App\Sales\Infrastructure\SqlSales' . self::BESIDE, 14],
            ['Orbel\Data\Tables' . self::STORAGE, 14],
        ]);
    }

    public function testTheModuleOfADomainBindsItsLayers(): void
    {
        $this->refuses('src/Sales/SaleModule.phps', []);
    }

    public function testTheCodeOutOfADomainIsLeftAlone(): void
    {
        $this->analyse([dirname(__DIR__, 2) . '/Fixtures/PHPStan/Small.phps'], []);
    }

    /**
     * @param list<array{string, int}> $errors
     */
    private function refuses(string $file, array $errors): void
    {
        $file = self::project() . '/' . $file;
        $found = array_map(
            static fn(Error $error): array => [$error->getMessage(), $error->getLine()],
            $this->gatherAnalyserErrors([$file]),
        );

        self::assertEqualsCanonicalizing($errors, $found);
    }

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        RuleClasses::load();
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new RoleRule(self::project());
    }

    private static function project(): string
    {
        return dirname(__DIR__, 2) . '/Fixtures/PHPStan/Roles';
    }
}
