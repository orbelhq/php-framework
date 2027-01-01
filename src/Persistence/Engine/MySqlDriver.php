<?php

declare(strict_types=1);

namespace Orbel\Persistence\Engine;

use Orbel\Persistence\Connection\DatabaseUrl;
use PDO;
use Pdo\Mysql as Driver;

/** @internal */
final class MySqlDriver
{
    /** @param int $secondsToAnswer how long PHP waits for each answer */
    public static function connect(DatabaseUrl $address, int $secondsToAnswer): PdoConnection
    {
        // The driver keeps the limit that it finds here for the whole connection.
        ini_set('mysqlnd.net_read_timeout', (string) $secondsToAnswer);
        $dsn = "mysql:host={$address->host};port={$address->port};dbname={$address->name};charset=utf8mb4";
        $credentials = $address->credentials;
        $options = [
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 2,
            Driver::ATTR_FOUND_ROWS => true,
            Driver::ATTR_MULTI_STATEMENTS => false,
        ] + MySqlEncryption::optionsFor($address);

        return PdoConnection::open(
            static fn(): PDO => new PDO($dsn, $credentials->user, $credentials->password, $options),
        );
    }
}
