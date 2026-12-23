<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\VariadicRule;
use Override;
use PHPStan\Analyser\Error;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<VariadicRule>
 */
final class VariadicRuleTest extends RuleTestCase
{
    private const string FIXTURE = __DIR__ . '/../../Fixtures/PHPStan/Variadic.phps';

    public function testAVariadicParameterIsNotReadByPosition(): void
    {
        $this->analyse([self::FIXTURE], [
            ['$place is read by position: name each parameter.', 9],
            ['$place is read by position: name each parameter.', 16],
            ['$place is read by position: name each parameter.', 44],
            ['$place is read by position: name each parameter.', 49],
        ]);
    }

    public function testTheRuleHasItsIdentifier(): void
    {
        $errors = $this->gatherAnalyserErrors([self::FIXTURE]);
        $identifiers = array_map(static fn(Error $error): ?string => $error->getIdentifier(), $errors);

        self::assertSame(array_fill(0, 4, 'orbel.variadic'), $identifiers);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new VariadicRule();
    }
}
