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
            ['__construct() has 4 parameters, 3 at most.', 9],
            ['parameters() has 4 parameters, 3 at most.', 35],
            ['complexity() has a cyclomatic complexity of 6, 5 at most.', 40],
            ['switchCases() has a cyclomatic complexity of 6, 5 at most.', 52],
            ['nesting() nests 3 blocks, 2 at most.', 73],
            ['closureNesting() nests 3 blocks, 2 at most.', 91],
            ['statements() has 13 statements, 12 at most.', 104],
            ['lines() has 21 lines, 20 at most.', 122],
            ['branching() has a cyclomatic complexity of 6, 5 at most.', 150],
        ]);
    }

    public function testOnlyAValueAListOfRoutesAndTheHandlerOfPhpAreNotCounted(): void
    {
        $this->analyse([self::fixtures() . '/Declared.phps'], [
            ['__construct() has 4 parameters, 3 at most.', 17],
            ['__invoke() has 4 parameters, 3 at most.', 19],
            ['__construct() has 4 parameters, 3 at most.', 24],
            ['__construct() has 4 parameters, 3 at most.', 32],
            ['A closure has 4 parameters, 3 at most.', 41],
            ['A closure has 4 parameters, 3 at most.', 43],
            ['written() has 23 lines, 20 at most.', 82],
            ['counted() has 24 lines, 20 at most.', 112],
            ['mixed() has 23 lines, 20 at most.', 143],
            ['A closure has 5 parameters, 3 at most.', 175],
        ]);
    }

    public function testAClosureOutsideAFunctionIsChecked(): void
    {
        $this->analyse([self::fixtures() . '/Closure.phps'], [
            ['A closure has 4 parameters, 3 at most.', 5],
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
            'orbel.parameters', 'orbel.parameters', 'orbel.complexity', 'orbel.complexity', 'orbel.nesting',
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
