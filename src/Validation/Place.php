<?php

declare(strict_types=1);

namespace Orbel\Validation;

/**
 * Where a value is in the input, such as `lines.0.quantity`: a refusal is noted there, and the reading goes on, so that
 * the client reads every wrong field at once.
 *
 * @internal Orbel runs it for you: it is not part of the public API and may change in a minor release.
 */
final readonly class Place
{
    /**
     * @param bool $isText whether the values come as text, from a query or a form: `3` is then an integer
     */
    public function __construct(private Refusals $refusals, public bool $isText, private string $path = '') {}

    public function at(string $name): self
    {
        return new self($this->refusals, $this->isText, $this->path === '' ? $name : $this->path . '.' . $name);
    }

    /**
     * Whether a value of the input, here or elsewhere, is refused.
     */
    public function isRefused(): bool
    {
        return $this->refusals->messages !== [];
    }

    /**
     * Notes the refusal of a rule, if there is one.
     */
    public function check(?string $refusal): void
    {
        if ($refusal !== null) {
            $this->refuse($refusal);
        }
    }

    /**
     * Notes what the value must be, such as `must be an integer`.
     */
    public function refuse(string $reason): null
    {
        $this->refusals->add($this->path, sprintf('The %s field %s.', $this->path, $reason));

        return null;
    }
}
