<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use Closure;
use LogicException;

/**
 * Shares the calls between several services that do the same thing.
 *
 * @template T of object
 */
final class RoundRobin
{
    /** A static call, because nothing here is kept from a request. */
    private static ?ServiceChoices $choices = null;

    /**
     * @param non-empty-list<T> $services
     * @param string $person who receives the message, empty when no person is concerned
     */
    private function __construct(
        private readonly array $services,
        private readonly LoadBalancing $balancing,
        private readonly string $person = '',
    ) {}

    /** @internal */
    public static function start(ServiceChoices $choices): void
    {
        self::$choices = $choices;
    }

    /**
     * `RoundRobin::of($this->first, $this->second)->call(fn(Carrier $carrier) => $carrier->quote($parcel))`: each one
     * has its turn, on all the servers together.
     *
     * @template S of object
     * @param S $first
     * @param S ...$others
     * @return self<S>
     */
    public static function of(object $first, object ...$others): self
    {
        $services = [$first, ...array_values($others)];

        return self::balanced($services, LoadBalancing::between(self::names($services)), '');
    }

    /**
     * @internal
     * @template S of object
     * @param non-empty-list<S> $services the ones that share the calls, and the ones that an earlier try perhaps used
     * @return self<S>
     */
    public static function balanced(array $services, LoadBalancing $balancing, string $person): self
    {
        return new self($services, $balancing, $person);
    }

    /**
     * Not the same quantity for each: `->weights(70, 30)`.
     *
     * @return self<T>
     */
    public function weights(int ...$weights): self
    {
        return new self($this->services, $this->balancing->weights(array_values($weights)));
    }

    /**
     * Always the first one. The next ones are there for when it does not work.
     *
     * @return self<T>
     */
    public function failover(): self
    {
        return new self($this->services, $this->balancing->failover());
    }

    /**
     * Another service is called when the last call of `$use`, the one that does the work, did nothing for sure.
     * Otherwise the error is thrown, and a job calls the same service again at its next try.
     *
     * @template R
     * @param Closure(T): R $use
     * @return R
     */
    public function call(Closure $use): mixed
    {
        $choices = self::choices();
        $call = $choices->begin();
        $earlier = $choices->serviceOf($call);

        return $earlier === ''
            ? $this->callOneOf($this->order($choices), $call, $use)
            : $choices->using($call, $earlier, fn(): mixed => $use($this->named($earlier)));
    }

    /**
     * @template R
     * @param non-empty-list<T> $services
     * @param Closure(T): R $use
     * @return R
     */
    private function callOneOf(array $services, int $call, Closure $use): mixed
    {
        $choices = self::choices();
        $service = array_shift($services);
        $choices->note($call, $service::class);

        try {
            return $choices->using($call, $service::class, static fn(): mixed => $use($service));
        } catch (ServiceUnavailable $refusal) {
            if ($services === []) {
                $choices->forget($call);

                throw $refusal;
            }
        }

        return $this->callOneOf($services, $call, $use);
    }

    private static function choices(): ServiceChoices
    {
        return self::$choices ?? throw new LogicException('RoundRobin is called while the application runs.');
    }

    /** @return T */
    private function named(string $class): object
    {
        $isIt = static fn(object $service): bool => $service::class === $class;

        return array_find($this->services, $isIt) ?? throw new LogicException(
            "{$class} perhaps did this already, and this RoundRobin does not have it any more. "
            . 'Put it back, or discard the job (B37).',
        );
    }

    /** @return non-empty-list<T> */
    private function order(ServiceChoices $choices): array
    {
        $order = $this->balancing->order($choices->nextTurn(...), $this->person);

        return array_map($this->named(...), $order);
    }

    /**
     * @param non-empty-list<object> $services
     * @return non-empty-list<class-string>
     */
    private static function names(array $services): array
    {
        return array_map(static fn(object $service): string => $service::class, $services);
    }
}
