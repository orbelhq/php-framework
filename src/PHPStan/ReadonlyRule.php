<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PhpParser\Node\Stmt\Class_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * A service and a controller are `readonly`: a worker keeps the same object for every request, and what one request
 * wrote in it would leak into the next.
 *
 * @implements Rule<Class_>
 */
final readonly class ReadonlyRule implements Rule
{
    #[Override]
    public function getNodeType(): string
    {
        return Class_::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $class = (string) $node->namespacedName;
        $isShared = Role::of($class) !== null && preg_match('/(Service|Controller)\z/', $class) === 1;

        return !$isShared || $node->isReadonly() ? [] : [
            RuleErrorBuilder::message(sprintf(
                '%s must be a readonly class: a worker shares it between the requests.',
                $class,
            ))->identifier('orbel.readonly')->build(),
        ];
    }
}
