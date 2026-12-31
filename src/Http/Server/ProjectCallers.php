<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use LogicException;
use Orbel\Application\Caller;
use Orbel\Security\Authentication;
use Orbel\Security\Program;

/**
 * Asks the classes of the project who calls.
 *
 * @internal
 */
final readonly class ProjectCallers
{
    /** @param array<string, Callers> $callers by the name that a route writes */
    public function __construct(private array $callers) {}

    /**
     * @param list<class-string> $names
     * @param Closure(class-string): object $build
     */
    public static function of(array $names, Closure $build): self
    {
        return new self(array_combine($names, array_map(static function (string $name) use ($build): Callers {
            $callers = is_subclass_of($name, Callers::class) ? $build($name) : null;

            return $callers instanceof Callers ? $callers : throw new LogicException(
                "The core does not know the callers of {$name}. Write ApiKeys::class, SignedRequests::class, "
                . 'or a class of the project that implements Callers (K11).',
            );
        }, $names)));
    }

    /** @return ?Authentication null when none of them knows who calls */
    public function authenticate(RequestScope $scope, Caller $visitor): ?Authentication
    {
        $route = $scope->match->route;
        $request = new IncomingRequest($route->path, $visitor, $scope->request->header(...));
        $accepted = array_intersect_key($this->callers, array_flip($route->programs));

        // The other ones only say that this route refuses a caller that the project knows.
        foreach ([...$accepted, ...$this->callers] as $name => $callers) {
            $userId = $callers->findUserId($request) ?? '';

            if ($userId !== '') {
                return new Authentication(
                    new Caller($visitor->now, $userId, $visitor->address),
                    program: new Program($name),
                );
            }
        }

        return null;
    }
}
