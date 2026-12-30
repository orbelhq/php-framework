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

        return new self($url->toAsciiString(), $hostAndPort, $isAllowed);
    }

    public function lookUp(): CheckedAddress
    {
        $found = socket_addrinfo_lookup($this->host(), hints: ['ai_socktype' => SOCK_STREAM]);
        $addresses = array_map(socket_addrinfo_explain(...), $found === false ? [] : $found);
        $texts = array_map(static fn(array $one): mixed => array_last((array) ($one['ai_addr'] ?? [])), $addresses);

        return CheckedAddress::of($this, array_values(array_unique(array_filter($texts, is_string(...)))));
    }

    /** @return string without the brackets of an IPv6 address */
    public function host(): string
    {
        return trim(substr($this->hostAndPort, 0, (int) strrpos($this->hostAndPort, ':')), '[]');
    }
}
