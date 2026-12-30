<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

use LogicException;
use Uri\WhatWg\Url;

/**
 * Where a call goes. The name is looked up once, checked, then used: it cannot give another machine in between.
 *
 * @internal
 */
final readonly class ServiceAddress
{
    /**
     * @param string $url as a browser writes it: `0x7f.1` is `127.0.0.1`
     * @param string $hostAndPort such as `api.example.com:443`
     * @param list<string> $ipAddresses
     */
    public function __construct(public string $url, public string $hostAndPort, public array $ipAddresses) {}

    /** @param list<string> $privateHosts each `machine:port` of the network of the project */
    public static function of(string $given, array $privateHosts): self
    {
        $url = Url::parse($given);
        $host = $url?->getAsciiHost() ?? '';

        if ($url === null || $host === '' || $url->getUsername() !== null) {
            throw new LogicException(
                'The address of a service is written like https://api.example.com/orders. '
                . 'A password goes in withBasicAuth() (P16).',
            );
        }

        $hostAndPort = $host . ':' . ($url->getPort() ?? ($url->getScheme() === 'http' ? 80 : 443));
        $isAllowed = in_array($hostAndPort, array_map(strtolower(...), $privateHosts), true);

        if ($url->getScheme() !== 'https' && !($isAllowed && $url->getScheme() === 'http')) {
            throw new LogicException("The call to {$hostAndPort} must use https (P16).");
        }

        $ipAddresses = self::lookUp(trim($host, '[]'));
        self::check($hostAndPort, $ipAddresses, $isAllowed);

        return new self($url->toAsciiString(), $hostAndPort, $ipAddresses);
    }

    /** @return list<string> as curl reads them: none when the address itself is written in the call */
    public function resolution(): array
    {
        $isName = !str_starts_with($this->hostAndPort, '[')
            && filter_var(strstr($this->hostAndPort, ':', before_needle: true), FILTER_VALIDATE_IP) === false;

        return $isName ? ["{$this->hostAndPort}:" . implode(',', $this->ipAddresses)] : [];
    }

    /** @param list<string> $ipAddresses */
    private static function check(string $hostAndPort, array $ipAddresses, bool $isAllowed): void
    {
        if ($ipAddresses === []) {
            throw new ServiceUnavailable("No machine has the name of {$hostAndPort}.");
        }

        if (!$isAllowed && !PublicAddress::are($ipAddresses)) {
            throw new LogicException(
                "{$hostAndPort} is a private address. If it is a service of your network, "
                . 'write it in ALLOWED_PRIVATE_HOSTS (P16).',
            );
        }
    }

    /** @return list<string> */
    private static function lookUp(string $host): array
    {
        $found = socket_addrinfo_lookup($host, hints: ['ai_socktype' => SOCK_STREAM]);
        $addresses = array_map(socket_addrinfo_explain(...), $found === false ? [] : $found);
        $texts = array_map(static fn(array $one): mixed => array_last((array) ($one['ai_addr'] ?? [])), $addresses);

        return array_values(array_unique(array_filter($texts, is_string(...))));
    }
}
