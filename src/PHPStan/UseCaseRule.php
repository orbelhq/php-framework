<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Keeps the system out of a use case, a class of the layer `Application`: it asks a port for the files, the network,
 * the processes and the settings, so that a test runs it without them.
 *
 * @implements Rule<FuncCall>
 */
final readonly class UseCaseRule implements Rule
{
    private const string REFUSED = '%s() is not for a use case: it asks a port for the files, the network, the '
        . 'processes and the settings, and Infrastructure implements it.';

    public function __construct(private ReflectionProvider $functions) {}

    #[Override]
    public function getNodeType(): string
    {
        return FuncCall::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $isUseCase = Role::of($scope->getClassReflection()?->getName() ?? '')?->name === 'Application';
        $name = $node->name instanceof Name ? $this->functions->resolveFunctionName($node->name, $scope) : null;

        return $isUseCase && SystemFunctions::has((string) $name)
            ? [RuleErrorBuilder::message(sprintf(self::REFUSED, $name))->identifier('orbel.role')->build()]
            : [];
    }
}
