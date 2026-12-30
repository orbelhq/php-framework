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
    private const string OTHER = '_OTHER';

    private const string KEYS = 'orbel:service-name:';

    public function __construct(private int $most = 100) {}

    /** @param string $service such as `api.example.com:443` */
    public function hostOf(string $service): string
    {
        return $this->isNamed($service) ? ServiceAddress::hostOf($service) : self::OTHER;
    }

    public function portOf(string $service): string
    {
        return $this->isNamed($service) ? ServiceAddress::portOf($service) : '';
    }

    private function isNamed(string $service): bool
    {
        $keys = array_map(static fn(int $number): string => self::KEYS . $number, range(1, $this->most));
        $known = (array) apcu_fetch($keys);

        if (in_array($service, $known, true)) {
            return true;
        }

        foreach (array_diff($keys, array_keys($known)) as $key) {
            // Another thread can take this place first, sometimes for the same service.
            if (apcu_add($key, $service) || apcu_fetch($key) === $service) {
                return true;
            }
        }

        return false;
    }
}
