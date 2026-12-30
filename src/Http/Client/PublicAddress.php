<?php

declare(strict_types=1);

namespace Orbel\Http\Client;

/** @internal */
final class PublicAddress
{
    /** RFC 6052: a network without IPv4 writes an IPv4 address after these bytes. */
    private const string IPV4_IN_IPV6 = "\x00\x64\xff\x9b\0\0\0\0\0\0\0\0";

    /** It looks public, and gives the settings of a machine of Azure. */
    private const string PLATFORM_OF_AZURE = '168.63.129.16';

    /** From this first byte, an IPv4 address is for a group of machines, or reserved. */
    private const int FIRST_GROUP = 224;

    /** @param list<string> $addresses */
    public static function are(array $addresses): bool
    {
        return array_all($addresses, self::isPublic(...));
    }

    private static function isPublic(string $address): bool
    {
        if (filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_GLOBAL_RANGE) === false) {
            return false;
        }

        $bytes = (string) inet_pton($address);

        if (str_starts_with($bytes, self::IPV4_IN_IPV6)) {
            return self::isPublic((string) inet_ntop(substr($bytes, strlen(self::IPV4_IN_IPV6))));
        }

        return strlen($bytes) === 4
            ? ord($bytes[0]) < self::FIRST_GROUP && $address !== self::PLATFORM_OF_AZURE
            : self::isGivenOut(ord($bytes[0]));
    }

    /** RFC 4291: only `2000::/3` is given to the machines of the Internet. */
    private static function isGivenOut(int $firstByte): bool
    {
        return ($firstByte & 0b1110_0000) === 0b0010_0000;
    }
}
