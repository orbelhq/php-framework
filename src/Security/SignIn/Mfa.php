<?php

declare(strict_types=1);

namespace Orbel\Security\SignIn;

/**
 * The second proof that a project asks, and the actions that it exempts.
 *
 * @internal
 */
final readonly class Mfa
{
    /** No class has this name, so no action passes for it. */
    public const string SECOND_PROOF = 'second proof';

    /** @param list<string> $exempted */
    public function __construct(public SecondStep $step, public array $exempted) {}

    /** @param list<string> $actions */
    public function exempting(array $actions): self
    {
        return new self($this->step, [...$this->exempted, ...$actions]);
    }

    public function isAskedAfter(string $action): bool
    {
        return !in_array($action, $this->exempted, true);
    }

    /** @return list<string> what opens the sessions that count: the ones from before the MFA name nothing (J45) */
    public function openers(): array
    {
        return [self::SECOND_PROOF, ...$this->exempted];
    }
}
