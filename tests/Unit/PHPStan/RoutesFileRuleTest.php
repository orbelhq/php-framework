<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\RoutesFileRule;
use Override;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<RoutesFileRule>
 */
final class RoutesFileRuleTest extends RuleTestCase
{
    public function testARouteCallsTheControllerOfADomain(): void
    {
        $message = 'A routes file never uses %s: it is for a controller of Interface to call the use case.';

        $this->analyse([self::project() . '/routes/v1/users.phps'], [
            [sprintf($message, 'Orbel\Database\Database'), 15],
            [sprintf($message, 'Shop\Users\Application\UserService'), 16],
            [sprintf($message, 'Shop\Users\Infrastructure\UserRepository'), 17],
        ]);
    }

    public function testAnotherFileMayUseEveryLayer(): void
    {
        $this->analyse([self::project() . '/bootstrap.phps'], []);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new RoutesFileRule(self::project());
    }

    private static function project(): string
    {
        return dirname(__DIR__, 2) . '/Fixtures/PHPStan/project';
    }
}
