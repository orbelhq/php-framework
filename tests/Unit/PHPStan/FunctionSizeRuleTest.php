<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\Console\Commands\MakeResourceCommand;
use Orbel\Filesystem\Folders;
use Orbel\PHPStan\FunctionSizeRule;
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

    public function testTheGeneratedControllerAndRoutesOfADomainKeepTheLimitsWhateverTheirFields(): void
    {
        $project = sys_get_temp_dir() . '/orbel-size-' . bin2hex(random_bytes(4));
        $fields = array_map(static fn(int $field): string => 'field_' . $field, range(1, 30));
        $files = new MakeResourceCommand($project)->write(
            'InternationalShippingContainerLabel',
            array_fill_keys($fields, 'required|string|max:80'),
            '/international-shipping-container-labels',
            1,
        );

        try {
            $this->analyse([$project . '/' . $files[4], $project . '/' . $files[5]], []);
        } finally {
            Folders::remove($project);
        }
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

    #[Override]
    protected function getRule(): Rule
    {
        return new FunctionSizeRule();
    }

    private static function fixtures(): string
    {
        return dirname(__DIR__, 3) . '/fixtures/PHPStan';
    }
}
