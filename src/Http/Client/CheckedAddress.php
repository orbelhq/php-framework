<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use LogicException;

/**
 * The only thing that a call accepts: its machines are known, and the project may call them (P16).
 *
 * @internal
 */
final readonly class CheckedAddress
{
    /** @param list<string> $resolution as curl reads it, so that it looks no name up itself */
    private function __construct(public string $url, public string $hostAndPort, public array $resolution) {}

    /** @param list<string> $ipAddresses */
    public static function of(ServiceAddress $address, array $ipAddresses): self
    {
        $service = $address->hostAndPort;

        if ($ipAddresses === []) {
            throw new ServiceUnavailable("No machine has the name of {$service}.");
        }

        if (!$address->isAllowed && !PublicAddress::are($ipAddresses)) {
            throw new LogicException(
                "{$service} is a private address. If it is a service of your network, "
                . 'write it in ALLOWED_PRIVATE_HOSTS (P16).',
            );
        }

        // Nobody looks up an address that is already a number.
        $isName = filter_var($address->host(), FILTER_VALIDATE_IP) === false;

        return new self($address->url, $service, $isName ? ["{$service}:" . implode(',', $ipAddresses)] : []);
    }
}
