<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit;

use Orbel\Tests\PHPStan\FunctionSizeRule;
use Override;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<FunctionSizeRule>
 */
final class PHPStanRulesTest extends RuleTestCase
{
    public function testFunctionsKeepTheirLimits(): void
    {
        $this->analyse([dirname(__DIR__) . '/PHPStan/Data/Limits.php'], [
            ['parameters() has 5 parameters, 4 at most.', 11],
            ['nesting() nests 4 blocks, 3 at most.', 16],
            ['complexity() has a cyclomatic complexity of 11, 10 at most.', 33],
            ['lines() has 31 lines, 30 at most.', 38],
        ]);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new FunctionSizeRule(dirname(__DIR__) . '/PHPStan/Data');
    }
}
