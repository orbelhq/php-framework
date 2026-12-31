<?php

declare(strict_types=1);

namespace Orbel\Composition\Package;

use Closure;
use LogicException;
use Orbel\Security\Sessions;

/**
 * What a package can only have once the core knows the classes of the project.
 *
 * @internal
 */
final readonly class ProjectServices
{
    /**
     * @param Closure(class-string): Sessions $sessions
     * @param Closure(class-string, string): ?object $ownObject
     */
    public function __construct(private Closure $sessions, private Closure $ownObject) {}

    /** @param class-string $action the one that receives them: its name says how somebody signs in */
    public function sessionsFor(string $action): Sessions
    {
        return ($this->sessions)($action);
    }

    /**
     * @template T of object
     * @param class-string<T> $contract
     * @param string $rule the one that asks for a single class
     * @return ?T what the project wrote for this contract, null when it wrote nothing
     */
    public function ownObjectOf(string $contract, string $rule): ?object
    {
        $object = ($this->ownObject)($contract, $rule);

        return $object === null || $object instanceof $contract
            ? $object
            : throw new LogicException($object::class . " does not implement {$contract} ({$rule}).");
    }
}
