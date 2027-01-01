<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use Orbel\Persistence\Connection\DatabaseUrl;
use Pdo\Mysql as Driver;

/** @internal */
final class MySqlEncryption
{
    /** @return array<int, bool|string> */
    public static function optionsFor(DatabaseUrl $address): array
    {
        return $address->isPrivate ? [] : [
            Driver::ATTR_SSL_CA => self::authorities(),
            Driver::ATTR_SSL_VERIFY_SERVER_CERT => true,
        ];
    }

    /** @return string the file of the authorities that this machine trusts */
    public static function authorities(): string
    {
        return openssl_get_cert_locations()['default_cert_file'] ?? '';
    }
}
