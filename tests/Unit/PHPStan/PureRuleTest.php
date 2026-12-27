<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\PureRule;
use Orbel\Tests\Fixtures\RuleClasses;
use Override;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<PureRule>
 */
final class PureRuleTest extends RuleTestCase
{
    private const string PURE = ' is not for App\Sales\Domain, which is pure: it uses its own code and the '
        . 'values of PHP.';

    public function testAPureDomainUsesItselfAndTheValuesOfPhp(): void
    {
        $this->analyse([self::file('Domain/Sale')], [
            ['PDO' . self::PURE, 24],
            ['Orbel\Doctrine\Entities' . self::PURE, 24],
            ['App\Sales\Application\SellBook' . self::PURE, 24],
            ['Psr\Log\LoggerInterface' . self::PURE, 30],
            ['SplFileObject' . self::PURE, 30],
            ['Orbel\Http\HttpException' . self::PURE, 30],
        ]);
    }

    public function testAnotherNamespaceIsLeftAlone(): void
    {
        $this->analyse([self::file('Application/SaleService')], []);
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
        return new PureRule(['App\Sales\Dom', 'App\Sales\Domain'], self::createReflectionProvider());
    }

    private static function file(string $name): string
    {
        return dirname(__DIR__, 2) . '/Fixtures/PHPStan/Roles/src/Sales/' . $name . '.phps';
    }
}
