<?php

declare(strict_types=1);

namespace Orbel\Routing;

use LogicException;

/** @internal */
final readonly class Feature
{
    private const int MAX_LENGTH = 100;

    /** @param ?class-string $otherwise the action that answers while the feature is closed */
    public function __construct(public string $name, private ?string $otherwise)
    {
        if (strlen($name) > self::MAX_LENGTH || preg_match('/\A[a-z][a-z0-9]*(?:-[a-z0-9]+)*\z/', $name) !== 1) {
            throw new LogicException(
                "->feature('{$name}'): write a name of 100 characters at most, such as 'instant-refund' (E13).",
            );
        }
    }

    public function isAnsweredWhenClosed(): bool
    {
        return $this->otherwise !== null;
    }

    public function otherwise(): ?ActionMethod
    {
        return $this->otherwise === null ? null : ActionMethod::of($this->otherwise, 'run');
    }
}
