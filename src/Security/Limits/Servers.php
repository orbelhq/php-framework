<?php

declare(strict_types=1);

namespace Orbel\Security\Limits;

use Orbel\Observability\Log;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;
use Throwable;

/**
 * The servers that run count each other, and each one takes its share of the usual limit (H18).
 *
 * @internal
 */
final readonly class Servers
{
    /** APCu can add a second, and the server asks itself each second: a count comes every 10 seconds at most. */
    private const int SECONDS_BETWEEN_COUNTS = 8;

    /** A server that misses three counts does not run any more. */
    private const int SECONDS_TO_LIVE = 30;

    /** The other names of the table are written with 0 to 9 and a to f, so they all come before this one. */
    private const string NAMES = 'server';

    public function __construct(private Transaction $transaction) {}

    public function shareOf(int $requests): int
    {
        return max(1, intdiv($requests, self::known()));
    }

    /** No request waits for it. One thread does it for the whole server. */
    public function refresh(): void
    {
        if (!apcu_add('orbel:servers-are-counted', true, self::SECONDS_BETWEEN_COUNTS)) {
            return;
        }

        try {
            apcu_store('orbel:servers', $this->transaction->run($this->running(...)));
        } catch (Throwable $error) {
            Log::exception($error);
        }
    }

    private function running(): int
    {
        $now = $this->transaction->currentTime();
        $end = $now->modify('+' . self::SECONDS_TO_LIVE . ' seconds');
        $name = apcu_entry('orbel:server', static fn(): string => self::NAMES . '-' . bin2hex(random_bytes(16)));

        $prolong = 'UPDATE rate_limits SET ends_at = ? WHERE name = ? AND ends_at > ?';
        $wasRunning = $this->transaction->execute($prolong, $end, $name, $now) > 0;

        if (!$wasRunning) {
            $this->transaction->execute('DELETE FROM rate_limits WHERE name = ?', $name);
            $this->transaction->execute('INSERT INTO rate_limits (name, total, ends_at) VALUES (?, 1, ?)', $name, $end);
        }

        $names = 'SELECT name FROM rate_limits WHERE name >= ? AND ends_at > ?';
        $running = count($this->transaction->rows(Statement::of($names, [self::NAMES, $now])));

        // After a database that did not answer for a while, the others are not counted yet either.
        return $wasRunning ? $running : max($running, self::known());
    }

    private static function known(): int
    {
        $servers = apcu_fetch('orbel:servers');

        return is_int($servers) ? $servers : 1;
    }
}
