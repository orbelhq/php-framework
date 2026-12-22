<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\FunctionSizeRule;
use Orbel\Tests\Fixtures\GeneratedProject;
use Override;
use PHPStan\Analyser\Error;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<FunctionSizeRule>
 */
final class FunctionSizeRuleTest extends RuleTestCase
{
    public function testEveryFunctionKeepsTheStrictLimits(): void
    {
        $this->analyse([self::fixtures() . '/Measured.phps'], [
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
        $this->analyse([self::fixtures() . '/routes.phps'], [
            ['A closure has a cyclomatic complexity of 4, 3 at most.', 5],
        ]);
    }

    public function testTheGeneratedCodeKeepsTheLimitsWhateverTheNameAndTheFields(): void
    {
        GeneratedProject::check(fn(array $files) => $this->analyse($files, []));
    }

    public function testEachLimitHasItsIdentifier(): void
    {
        $errors = $this->gatherAnalyserErrors([self::fixtures() . '/Measured.phps']);
        $identifiers = array_map(static fn(Error $error): ?string => $error->getIdentifier(), $errors);

        self::assertSame([
            'orbel.constructor', 'orbel.parameters', 'orbel.complexity', 'orbel.complexity', 'orbel.nesting',
            'orbel.nesting', 'orbel.statements', 'orbel.lines', 'orbel.complexity',
        ], $identifiers);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new FunctionSizeRule();
    }

    private static function fixtures(): string
    {
        return dirname(__DIR__, 2) . '/Fixtures/PHPStan';
    }
}
