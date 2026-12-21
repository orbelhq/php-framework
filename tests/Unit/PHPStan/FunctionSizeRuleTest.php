<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\FunctionSizeRule;
use Orbel\PHPStan\Legacy;
use Override;
use PHPStan\Analyser\Error;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<FunctionSizeRule>
 */
final class FunctionSizeRuleTest extends RuleTestCase
{
    private const string MEASURED = 'Orbel\\Fixtures\\PHPStan\\Measured::';

    /** @var list<string> */
    private array $legacy = [];

    public function testEveryFunctionKeepsTheStrictLimits(): void
    {
        $this->analyse([self::fixtures() . '/Measured.php'], [
            ['__construct() has 3 parameters, 2 at most.', 9],
            ['parameters() has 5 parameters, 4 at most.', 35],
            ['complexity() has a cyclomatic complexity of 4, 3 at most.', 40],
            ['switchCases() has a cyclomatic complexity of 4, 3 at most.', 50],
            ['nesting() nests 2 blocks, 1 at most.', 67],
            ['closureNesting() nests 2 blocks, 1 at most.', 83],
            ['statements() has 9 statements, 8 at most.', 94],
            ['lines() has 21 lines, 20 at most.', 108],
            ['branching() has a cyclomatic complexity of 4, 3 at most.', 136],
        ]);
    }

    public function testAClosureOutsideAFunctionIsChecked(): void
    {
        $this->analyse([self::fixtures() . '/routes.php'], [
            ['A closure has a cyclomatic complexity of 4, 3 at most.', 5],
        ]);
    }

    public function testEachLimitHasItsIdentifier(): void
    {
        $errors = $this->gatherAnalyserErrors([self::fixtures() . '/Measured.php']);
        $identifiers = array_map(static fn(Error $error): ?string => $error->getIdentifier(), $errors);

        self::assertSame([
            'orbel.constructor', 'orbel.parameters', 'orbel.complexity', 'orbel.complexity', 'orbel.nesting',
            'orbel.nesting', 'orbel.statements', 'orbel.lines', 'orbel.complexity',
        ], $identifiers);
    }

    public function testALegacyFunctionAndItsClosuresKeepTheLegacyCeilings(): void
    {
        $methods = ['__construct', 'parameters', 'complexity', 'switchCases', 'nesting', 'closureNesting'];
        $this->legacy = array_map(static fn(string $method): string => self::MEASURED . $method, $methods);

        $this->analyse([self::fixtures() . '/Measured.php'], [
            ['parameters() has 5 parameters, 4 at most.', 35],
            ['statements() has 9 statements, 8 at most.', 94],
            ['lines() has 21 lines, 20 at most.', 108],
            ['branching() has a cyclomatic complexity of 4, 3 at most.', 136],
        ]);
    }

    public function testALegacyFunctionNeverGoesOverTheCeilings(): void
    {
        $this->legacy = ['Orbel\\Fixtures\\PHPStan\\LongTest::testALongScenario'];

        $this->analyse([self::fixtures() . '/LongTest.php'], [
            ['testALongScenario() has 41 lines, 30 at most.', 9],
        ]);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new FunctionSizeRule(new Legacy($this->legacy));
    }

    private static function fixtures(): string
    {
        return dirname(__DIR__, 3) . '/fixtures/PHPStan';
    }
}
