<?php

declare(strict_types=1);

namespace Orbel\Config;

use InvalidArgumentException;

/**
 * Who writes the e-mails of the project.
 *
 * @internal
 */
final readonly class EmailSender
{
    private function __construct(public string $name, public string $address) {}

    /** @param string $written `shop@example.com` or `Ma Boutique <shop@example.com>` */
    public static function of(string $written): self
    {
        $hasName = preg_match('/\A([^<>"\p{Cc}]+) <([^<>]+)>\z/u', $written, $parts) === 1;
        [, $name, $address] = $hasName ? $parts : ['', '', $written];

        if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException(
                'EMAIL_FROM is shop@example.com, or My Shop <shop@example.com> without quotes around the name (B12).',
            );
        }

        return new self($name, $address);
    }
}
