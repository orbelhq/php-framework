<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Exchange;

use InvalidArgumentException;
use Orbel\Observability\Log;

/** @internal */
final readonly class Proxies
{
    private const int SECONDS_BETWEEN_NOTICES = 60;

    /** @param list<AddressRange> $trusted */
    private function __construct(private array $trusted) {}

    /** @param list<string> $addresses each address, or range, of a proxy of the project */
    public static function at(array $addresses): self
    {
        return new self(array_map(self::range(...), $addresses));
    }

    private static function range(string $address): AddressRange
    {
        $range = AddressRange::read($address);

        if ($range === null) {
            throw new InvalidArgumentException(
                "TRUSTED_PROXIES holds \"{$address}\", that is not an address. "
                . 'Write addresses such as 10.0.0.0/8 with commas between them, or none (O13).',
            );
        }

        return $range;
    }

    /**
     * Each proxy adds at the end the address that called it: the caller is the last one that is not a proxy.
     *
     * @param string $connected the address of the connection
     * @param string $forwarded what the header X-Forwarded-For says
     */
    public function clientIp(string $connected, string $forwarded): string
    {
        if ($forwarded !== '' && !$this->trusts($connected)) {
            $this->notice($connected);
        }

        $clientIp = $connected;

        foreach (array_reverse(array_map(trim(...), explode(',', $forwarded))) as $before) {
            if (!$this->trusts($clientIp) || filter_var($before, FILTER_VALIDATE_IP) === false) {
                break;
            }

            $clientIp = $before;
        }

        return $clientIp;
    }

    private function trusts(string $address): bool
    {
        return array_any($this->trusted, static fn(AddressRange $range): bool => $range->contains($address));
    }

    /** Behind a proxy that nobody declared, every visitor counts as one. One thread says it for the whole server. */
    private function notice(string $connected): void
    {
        if (apcu_add('orbel:proxy-is-not-declared', true, self::SECONDS_BETWEEN_NOTICES)) {
            $fields = ['network.peer.address' => $connected];
            Log::warn('proxy.not_declared', 'A proxy is not in TRUSTED_PROXIES', $fields);
        }
    }
}
