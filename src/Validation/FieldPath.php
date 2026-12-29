<?php

declare(strict_types=1);

namespace Orbel\Validation;

/** @internal */
final class FieldPath
{
    private bool $isRefused = false;

    public function __construct(
        private readonly Faults $faults,
        private readonly string $name = '',
        private readonly ?self $parent = null,
    ) {}

    public function in(int|string $name): self
    {
        return new self($this->faults, $this->name === '' ? (string) $name : "{$this->name}.{$name}", $this);
    }

    /** @param array<string, int|list<int|string>> $limits */
    public function refuse(string $code, string $message, array $limits = []): void
    {
        $this->faults->add(new Fault($this->name, $code, $message, $limits));
        $this->mark();
    }

    public function isRefused(): bool
    {
        return $this->isRefused;
    }

    private function mark(): void
    {
        $this->isRefused = true;
        $this->parent?->mark();
    }
}
