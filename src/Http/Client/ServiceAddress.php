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
     * @param bool $isAllowed even when it is private
     */
    private function __construct(public string $url, public string $hostAndPort, public bool $isAllowed) {}

    /** @param list<string> $privateHosts each `machine:port` of the network of the project */
    public static function of(string $given, array $privateHosts): self
    {
        $address = self::read($given);
        $isAllowed = self::isIn($privateHosts, $address->hostAndPort);
        $scheme = strstr($address->url, ':', before_needle: true);

        if ($scheme !== 'https' && !($isAllowed && $scheme === 'http')) {
            throw new LogicException(
                "The call to {$address->hostAndPort} must use https. If it is a service of your network, "
                . 'write it in ALLOWED_PRIVATE_HOSTS (P16).',
            );
        }

        return clone($address, ['isAllowed' => $isAllowed]);
    }

    /** @param list<string> $privateHosts each `machine:port` of the network of the project */
    public static function ofMails(string $url, string $hostAndPort, array $privateHosts): self
    {
        return new self($url, $hostAndPort, self::isIn($privateHosts, $hostAndPort));
    }

    /** @param list<string> $privateHosts */
    private static function isIn(array $privateHosts, string $hostAndPort): bool
    {
        return in_array($hostAndPort, array_map(strtolower(...), $privateHosts), true);
    }

    public static function read(string $given): self
    {
        $url = Url::parse($given);
        $host = $url?->getAsciiHost() ?? '';

        // curl reads a name that starts with a dash as the order to forget the address that was checked.
        if ($url === null || $host === '' || $host[0] === '-' || $url->getUsername() !== null) {
            throw new LogicException(
                'The address of a service is written like https://api.example.com/orders. '
                . 'A password goes in withBasicAuth() (P16).',
            );
        }

        $hostAndPort = $host . ':' . ($url->getPort() ?? ($url->getScheme() === 'http' ? 80 : 443));

        return new self($url->toAsciiString(), $hostAndPort, isAllowed: false);
    }

    public function lookUp(): CheckedAddress
    {
        $found = socket_addrinfo_lookup($this->host(), hints: ['ai_socktype' => SOCK_STREAM]);
        $addresses = array_map(socket_addrinfo_explain(...), $found === false ? [] : $found);
        $texts = array_map(static fn(array $one): mixed => array_last((array) ($one['ai_addr'] ?? [])), $addresses);

        return CheckedAddress::of($this, array_values(array_unique(array_filter($texts, is_string(...)))));
    }

    public function host(): string
    {
        return self::hostOf($this->hostAndPort);
    }

    /** @return string without the brackets of an IPv6 address */
    public static function hostOf(string $hostAndPort): string
    {
        return trim(substr($hostAndPort, 0, (int) strrpos($hostAndPort, ':')), '[]');
    }

    public static function portOf(string $hostAndPort): string
    {
        return substr((string) strrchr($hostAndPort, ':'), 1);
    }
}
