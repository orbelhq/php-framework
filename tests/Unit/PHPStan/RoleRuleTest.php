<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\RoleRule;
use Override;
use PHPStan\Analyser\Error;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<RoleRule>
 */
final class RoleRuleTest extends RuleTestCase
{
    private const string STORAGE = ' is storage, which only the service of a domain uses.';

    private const string HTTP = ' is HTTP, which only the controller of a domain uses.';

    private const string BESIDE = ' is not for this role: routes use the controller, which uses the service, which '
        . 'uses the model.';

    public function testTheRoutesOfTheApiListDomainsAndNothingElse(): void
    {
        $refusal = ': routes/api.php lists the routes of each domain, and uses nothing else of it.';

        $this->refuses('routes/api.phps', [
            ['App\Orders\OrderController' . $refusal, 10],
            ['Orbel\Database\Database' . $refusal, 10],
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
    protected function getRule(): Rule
    {
        return new RoleRule(self::project());
    }

    private static function project(): string
    {
        return dirname(__DIR__, 2) . '/Fixtures/PHPStan/Roles';
    }
}
