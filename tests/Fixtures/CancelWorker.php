<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Config\Env;
use Orbel\Data\JsonTable;
use Orbel\Data\SqlTable;
use Orbel\Data\Table;
use Orbel\Database\Database;
use PDO;

/**
 * A worker of its own process that cancels the order 1, the code of a race: of many at once, one cancels it, and each
 * other one finds it cancelled already.
 */
final readonly class CancelWorker
{
    /** The exit code of a worker that found the order cancelled already. */
    public const int CANCELLED_ALREADY = 9;

    /** The time between the read of the order and its write, which a worker without the lock would share. */
    private const int PAUSE_MICROSECONDS = 100_000;

    /**
     * The command of a worker on the orders of a JSON file, of a SQLite file, or of the database of the environment
     * when the path is empty.
     *
     * @return list<string>
     */
    public static function command(string $orders): array
    {
        $code = 'require $argv[1] . "/vendor/autoload.php"; exit(Orbel\Tests\Fixtures\CancelWorker::run($argv[2]));';

        return [PHP_BINARY, '-r', $code, dirname(__DIR__, 2), $orders];
    }

    /**
     * Cancels the order, and gives the exit code of the worker.
     */
    public static function run(string $orders): int
    {
        $cancelled = false;
        $cancel = static function (array $order) use (&$cancelled): array {
            $cancelled = $order['state'] === 'cancelled';
            usleep(self::PAUSE_MICROSECONDS);

            return ['state' => 'cancelled'];
        };
        self::orders($orders)->change(1, $cancel);

        return $cancelled ? self::CANCELLED_ALREADY : 0;
    }

    private static function orders(string $orders): Table
    {
        return match (true) {
            $orders === '' => new SqlTable(Database::fromEnv(new Env(getenv())), 'orders'),
            str_ends_with($orders, '.json') => new JsonTable($orders),
            default => new SqlTable(new Database(new PDO('sqlite:' . $orders)), 'orders'),
        };
    }
}
