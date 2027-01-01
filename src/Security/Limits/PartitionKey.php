<?php

declare(strict_types=1);

namespace Orbel\Security\Limits;

use IntlChar;
use Normalizer;
use Orbel\Application\Caller;

/**
 * Whose requests are counted together.
 *
 * @internal
 */
final class PartitionKey
{
    private const int DIGITS_OF_A_PHONE = 7;

    private const string IPV4_IN_IPV6 = "\0\0\0\0\0\0\0\0\0\0\xff\xff";

    public static function caller(Caller $caller): string
    {
        return $caller->id === '' ? self::ip($caller->address) : "user:{$caller->id}";
    }

    /** One home has a whole IPv6 network, so its addresses count as one (H23). */
    public static function ip(string $address): string
    {
        $bytes = (string) inet_pton($address);

        return 'ip:' . match (true) {
            strlen($bytes) !== 16 => $address,
            str_starts_with($bytes, self::IPV4_IN_IPV6) => inet_ntop(substr($bytes, 12)),
            default => inet_ntop(str_pad(substr($bytes, 0, 8), 16, "\0")),
        };
    }

    /** Two ways to write the same email, or the same phone number, count as one (H21). */
    public static function field(string $text): string
    {
        $phone = self::withUsualSigns($text);
        $digits = preg_match_all('/[0-9]/', $phone);
        $isPhone = $digits >= self::DIGITS_OF_A_PHONE && preg_match('/\p{L}/u', $text) !== 1;

        return 'field:' . ($isPhone ? self::phone($phone) : mb_strtolower(mb_trim($text)));
    }

    /** A phone can be written with the digits of each alphabet, and with the wide signs of Asia. */
    private static function withUsualSigns(string $text): string
    {
        return (string) preg_replace_callback(
            '/(?![0-9])\p{Nd}/u',
            static fn(array $digit): string => (string) IntlChar::charDigitValue($digit[0]),
            (string) normalizer_normalize($text, Normalizer::FORM_KC),
        );
    }

    /** `00` can replace `+`, and a `(0)` after the country is not dialled. */
    private static function phone(string $written): string
    {
        $digits = (string) preg_replace('/[^0-9+()]/', '', $written);
        $withPlus = (string) preg_replace('/\A\(?00/', '+', $digits);
        $dialled = str_contains($withPlus, '+') ? str_replace('(0)', '', $withPlus) : $withPlus;

        return (string) preg_replace('/[()]/', '', $dialled);
    }
}
