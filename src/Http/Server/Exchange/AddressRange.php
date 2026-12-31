<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Exchange;

/** @internal */
final readonly class AddressRange
{
    /**
     * @param string $start in the form of `inet_pton()`: 4 bytes, or 16 for IPv6
     * @param string $mask the bits that count
     */
    private function __construct(private string $start, private string $mask) {}

    /** `null` when the text is not an address, such as 192.0.2.1, nor a range, such as 10.0.0.0/8. */
    public static function read(string $text): ?self
    {
        $parts = explode('/', $text, 2);
        $start = self::bytes($parts[0]);
        $most = strlen($start) * 8;
        $limits = ['min_range' => 0, 'max_range' => $most];
        $bits = filter_var($parts[1] ?? $most, FILTER_VALIDATE_INT, ['options' => $limits]);

        return $start === '' || !is_int($bits) ? null : new self($start, self::mask($bits, strlen($start)));
    }

    public function contains(string $address): bool
    {
        $other = self::bytes($address);

        return strlen($other) === strlen($this->start) && ($other & $this->mask) === ($this->start & $this->mask);
    }

    /** Empty when the text is not an address. */
    private static function bytes(string $address): string
    {
        return filter_var($address, FILTER_VALIDATE_IP) === false ? '' : (string) inet_pton($address);
    }

    private static function mask(int $bits, int $bytes): string
    {
        $edge = chr(0xFF00 >> $bits % 8 & 0xFF);

        return substr(str_repeat("\xFF", intdiv($bits, 8)) . $edge . str_repeat("\0", $bytes), 0, $bytes);
    }
}
