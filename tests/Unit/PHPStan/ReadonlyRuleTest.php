<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\ReadonlyRule;
use Override;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<ReadonlyRule>
 */
final class ReadonlyRuleTest extends RuleTestCase
{
    public function testAServiceAndAControllerThatCouldKeepARequestAreRefused(): void
    {
        $refusal = ' must be a readonly class: a worker shares it between the requests.';

        $this->analyse([self::file('Sales/Application/SaleService')], [
            ['App\Sales\Application\SaleService' . $refusal, 16],
        ]);
        $this->analyse([self::file('Sales/UI/Http/SaleController')], [
            ['App\Sales\UI\Http\SaleController' . $refusal, 13],
        ]);
    }

    public function testAReadonlyOneAndAnyOtherRoleAreLeftAlone(): void
    {
        $this->analyse([self::file('Orders/OrderService'), self::file('Sales/Interfaces/Clock')], []);
        $this->analyse([dirname(__DIR__, 2) . '/Fixtures/PHPStan/UserManager.phps'], []);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new ReadonlyRule();
    }

    private static function file(string $name): string
    {
        return dirname(__DIR__, 2) . '/Fixtures/PHPStan/Roles/src/' . $name . '.phps';
    }
}
