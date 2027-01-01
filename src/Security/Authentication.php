<?php

declare(strict_types=1);

namespace Orbel\Security;

use Orbel\Application\Caller;
use Orbel\Security\Limits\PartitionKey;
use Orbel\Security\Session\SignedInUser;
use Orbel\Security\SignIn\SignInMethod;

/**
 * Who calls, and how the core knows it.
 *
 * @internal
 */
final readonly class Authentication
{
    private const string RECENT = '-10 minutes';

    /**
     * @param ?SignedInUser $user null when nobody is signed in
     * @param ?Program $program null when the user calls without one
     * @param string $refusal why another service does not know this token, or empty
     */
    public function __construct(
        public Caller $caller,
        private ?SignedInUser $user = null,
        public ?Program $program = null,
        public string $refusal = '',
    ) {}

    /** @param list<class-string> $programs the kinds that a route accepts */
    public function isAccepted(array $programs): bool
    {
        return $this->program === null || in_array($this->program->kind, $programs, true);
    }

    /** @return string whose requests are counted together: only a key has its own limit (J11) */
    public function partition(): string
    {
        return $this->program?->id === null ? PartitionKey::caller($this->caller) : "program:{$this->program->id}";
    }

    public function isRecent(): bool
    {
        return $this->user !== null
            && $this->user->since > $this->caller->now->modify(self::RECENT)
            && !$this->isByPinAlone();
    }

    /** Somebody can look at a PIN: it opens a session, and proves too little for a serious change (J30). */
    public function isByPinAlone(): bool
    {
        return $this->user !== null && SignInMethod::isWeak($this->user->method);
    }

    /** Another way to sign in, even with a second proof, does not say that this user knows the password (J43). */
    public function isByPassword(): bool
    {
        $byPassword = [SignInMethod::PASSWORD, SignInMethod::withSecondProof(SignInMethod::PASSWORD)];

        return in_array($this->user?->method, $byPassword, true);
    }
}
