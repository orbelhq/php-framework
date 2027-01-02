<?php

declare(strict_types=1);

namespace Orbel\Composition;

use Orbel\Composition\Container\Binding;
use Orbel\Composition\Container\Bindings;

/**
 * Says which class serves, in `src/<Domain>/Infrastructure/Bindings.php`, when several classes implement an interface.
 *
 * @template T of object
 */
final readonly class Bind
{
    /** @param class-string<T> $contract */
    private function __construct(private string $contract) {}

    /**
     * `Bind::interface(ExchangeRates::class)->to(CachedExchangeRates::class)`: an interface of the same domain.
     *
     * @template I of object
     * @param class-string<I> $contract
     * @return self<I>
     */
    public static function interface(string $contract): self
    {
        Bindings::opened()->begin($contract);

        return new self($contract);
    }

    /**
     * Always this class. Its constructor can ask for another one by its name, to add something to it, such as a cache.
     *
     * @param class-string<T> $class
     */
    public function to(string $class): void
    {
        Bindings::opened()->finish($this->contract, Binding::to($class));
    }

    /**
     * The word of a setting chooses: `->bySetting('PAYMENT_GATEWAY', ['stripe' => StripePaymentGateway::class])`.
     * When a class asks for this interface, the project does not start without one of these words.
     *
     * @param array<string, class-string<T>> $classes by word
     */
    public function bySetting(string $setting, array $classes): void
    {
        Bindings::opened()->finish($this->contract, Binding::bySetting($setting, $classes));
    }
}
