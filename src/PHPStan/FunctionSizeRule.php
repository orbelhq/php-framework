<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PhpParser\Node\FunctionLike;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * The limits of a function, a method or a closure (AGENTS.md). A closure is checked on its own and also counts in
 * the function that holds it.
 *
 * @implements Rule<FunctionLike>
 */
final readonly class FunctionSizeRule implements Rule
{
    /** The limits of every function. */
    private const array STRICT = [
        'lines' => 20, 'statements' => 8, 'complexity' => 3, 'nesting' => 1, 'parameters' => 4, 'constructor' => 2,
    ];

    /**
     * The ceilings of a legacy function ({@see Legacy}): the largest values found in that code when these rules came
     * in. They are never raised.
     */
    private const array LEGACY = [
        'lines' => 30, 'statements' => 18, 'complexity' => 10, 'nesting' => 3, 'parameters' => 4, 'constructor' => 8,
    ];

    private const array MESSAGES = [
        'lines' => '%s has %d lines, %d at most.',
        'statements' => '%s has %d statements, %d at most.',
        'complexity' => '%s has a cyclomatic complexity of %d, %d at most.',
        'nesting' => '%s nests %d blocks, %d at most.',
        'parameters' => '%s has %d parameters, %d at most.',
        'constructor' => '%s has %d parameters, %d at most.',
    ];

    public function __construct(private Legacy $legacy) {}

    #[Override]
    public function getNodeType(): string
    {
        return FunctionLike::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $limits = $this->legacy->holds($scope, $node) ? self::LEGACY : self::STRICT;
        $exceeds = static fn(int $value, string $measure): bool => $value > $limits[$measure];
        $over = array_filter(self::measures($node), $exceeds, ARRAY_FILTER_USE_BOTH);
        $error = static fn(string $measure): IdentifierRuleError => self::error($node, $measure, $over, $limits);

        return array_map($error, array_keys($over));
    }

    /**
     * Whether the function, a closure apart, meets the strict limits.
     */
    public static function meetsStrictLimits(FunctionLike $function): bool
    {
        $exceeds = static fn(int $value, string $measure): bool => $value > self::STRICT[$measure];

        return array_filter(self::measures($function), $exceeds, ARRAY_FILTER_USE_BOTH) === [];
    }

    /**
     * @return array<string, int>
     */
    private static function measures(FunctionLike $function): array
    {
        $constructor = $function instanceof Node\Stmt\ClassMethod && $function->name->toLowerString() === '__construct';
        $parameters = $constructor ? 'constructor' : 'parameters';

        return FunctionMetrics::of($function) + [$parameters => count($function->getParams())];
    }

    /**
     * @param array<string, int> $found
     * @param array<string, int> $max
     */
    private static function error(FunctionLike $node, string $measure, array $found, array $max): IdentifierRuleError
    {
        $message = sprintf(self::MESSAGES[$measure], self::name($node), $found[$measure], $max[$measure]);

        return RuleErrorBuilder::message($message)->identifier('orbel.' . $measure)->build();
    }

    private static function name(FunctionLike $function): string
    {
        return match (true) {
            $function instanceof Node\Stmt\ClassMethod,
            $function instanceof Node\Stmt\Function_ => $function->name . '()',
            default => 'A closure',
        };
    }
}
