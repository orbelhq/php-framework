<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

/**
 * Names the first services that the program calls. All the others have one name in the metrics: an address that a user
 * gives would otherwise add numbers without end (O19).
 *
 * @internal
 */
final readonly class ServiceNames
{
    public const string OTHER = '_OTHER';

    private const string KEYS = 'orbel:service-name:';

    public function __construct(private int $most = 100) {}

    /** @param string $service such as `api.example.com:443` */
    public function hostOf(string $service): string
    {
        return in_array($service, $this->known(), true) ? ServiceAddress::hostOf($service) : self::OTHER;
    }

    /** @return list<string> */
    public function all(): array
    {
        return array_values(array_filter($this->known(), is_string(...)));
    }

    /** Does nothing when all the places are taken. */
    public function keep(string $service): void
    {
        $known = $this->known();

        if (in_array($service, $known, true)) {
            return;
        }

        foreach (array_diff($this->keys(), array_keys($known)) as $key) {
            // Another thread can take this place first, sometimes for the same service.
            if (apcu_add($key, $service) || apcu_fetch($key) === $service) {
                return;
            }
        }
    }

    /** @return array<mixed> the services by key */
    private function known(): array
    {
        return (array) apcu_fetch($this->keys());
    }

    /** @return list<string> */
    private function keys(): array
    {
        return array_map(static fn(int $number): string => self::KEYS . $number, range(1, $this->most));
    }
}
