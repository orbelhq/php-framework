<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Endpoint;

use Closure;
use LogicException;
use Orbel\Http\Message\Problem;
use Orbel\Http\Server\IncomingRequest;
use Orbel\Http\Server\RefusalLog;
use Orbel\Security\Guard;

/** @internal */
final readonly class Guards
{
    /** @param list<Guard> $guards */
    private function __construct(private array $guards) {}

    /**
     * @param list<class-string> $names
     * @param Closure(class-string): object $build
     */
    public static function of(array $names, Closure $build): self
    {
        return new self(array_values(self::named($names, $build)));
    }

    /**
     * @param list<class-string> $names
     * @param Closure(class-string): object $build
     * @return array<class-string, Guard>
     */
    public static function named(array $names, Closure $build): array
    {
        return array_combine($names, array_map(static function (string $name) use ($build): Guard {
            $guard = $build($name);

            return $guard instanceof Guard
                ? $guard
                : throw new LogicException("{$name} is not a guard. Write: implements Guard (J53).");
        }, $names));
    }

    public function check(IncomingRequest $request): void
    {
        $caller = $request->caller;

        // The ones that follow the first refusal are not asked (Y4).
        if (array_all($this->guards, static fn(Guard $guard): bool => $guard->allows($caller))) {
            return;
        }

        RefusalLog::forbidden($caller, $request->route);

        throw new Problem(403, 'forbidden', 'You are not allowed to do this.');
    }
}
