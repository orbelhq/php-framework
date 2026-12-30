<?php

declare(strict_types=1);

namespace Orbel\Tests\Cache;

use Orbel\Cache\CacheDriver;
use Override;

/** What another request does at the same time, one answer after the other. */
final class ScriptedDriver implements CacheDriver
{
    /** @var list<string> */
    public array $written = [];

    public bool $isTurnEnded = false;

    /**
     * @param list<?string> $reads then nothing
     * @param list<?bool> $turns then the ones of the other request
     */
    public function __construct(private array $reads, private array $turns) {}

    #[Override]
    public function read(string $name): ?string
    {
        return array_shift($this->reads);
    }

    #[Override]
    public function write(string $name, string $text, int $seconds): void
    {
        $this->written[] = $text;
    }

    #[Override]
    public function remove(string $name): void
    {
        $this->written = [];
    }

    #[Override]
    public function takeTurn(string $name, int $seconds): ?bool
    {
        return $this->turns === [] ? false : array_shift($this->turns);
    }

    #[Override]
    public function endTurn(string $name): void
    {
        $this->isTurnEnded = true;
    }
}
