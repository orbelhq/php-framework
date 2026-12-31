<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use Closure;
use LogicException;

/**
 * How several services share the calls. Without a choice, each one has its turn.
 *
 * @internal
 */
final readonly class LoadBalancing
{
    /**
     * @param string $group what counts its turns together
     * @param non-empty-array<string, int> $weights by service
     * @param string $chosen the word that the project wrote, empty when it chose nothing
     */
    private function __construct(private string $group, private array $weights, private string $chosen = '') {}

    /** @param non-empty-list<string> $services the names of their classes */
    public static function between(array $services): self
    {
        if (count(array_unique($services)) < count($services)) {
            throw new LogicException('The calls are shared between different classes, and one is there twice (B38).');
        }

        return new self(implode(' ', $services), array_fill_keys($services, 1));
    }

    /** These calls have their own turns: with the ones of others between them, the shares would not be exact. */
    public function apartFor(string $calls): self
    {
        return new self("{$this->group} {$calls}", $this->weights, $this->chosen);
    }

    /** @param list<int> $weights */
    public function weights(array $weights): self
    {
        if (count($weights) !== count($this->weights) || min($weights) < 1) {
            throw new LogicException(
                'weights() takes one number for each class, 1 or more, such as ->weights(70, 30) for two (B38).',
            );
        }

        return $this->choose('weights', array_combine(array_keys($this->weights), $weights));
    }

    public function failover(): self
    {
        return $this->choose('failover', $this->weights);
    }

    public function sticky(): self
    {
        return $this->choose('sticky', $this->weights);
    }

    /** @param non-empty-array<string, int> $weights by service */
    private function choose(string $word, array $weights): self
    {
        return $this->chosen === '' ? new self(
            "{$this->group} {$word} " . implode(' ', $weights),
            $weights,
            $word,
        ) : throw new LogicException(
            "Keep one of {$this->chosen}() and {$word}(): each one says how to share the calls (B38).",
        );
    }

    /**
     * @param Closure(string): int $nextTurn counts the calls of a group on all the servers, from 1
     * @param string $person who receives the message
     * @return non-empty-list<string> the services to call, until one accepts
     */
    public function order(Closure $nextTurn, string $person): array
    {
        return new WeightedRoundRobin($this->weights)->order(match (true) {
            $this->chosen === 'failover', count($this->weights) === 1 => 0,
            $this->chosen === 'sticky' => crc32($person),
            default => $nextTurn($this->group) - 1,
        });
    }
}
