<?php

declare(strict_types=1);

namespace Orbel\Notifications\Push;

use Orbel\Notifications\PushAddress;
use Orbel\Notifications\PushAddresses;
use Orbel\Persistence\OldRows;
use Orbel\Persistence\Row;
use Orbel\Persistence\Source;
use Orbel\Persistence\Statement\Statement;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Security\Session\OpenSessions;
use Override;
use Psr\Clock\ClockInterface;

/**
 * The devices that the users registered. Each one lasts as long as its session, wherever the sessions are (B33).
 *
 * @internal
 */
final readonly class PushDevices implements PushAddresses
{
    private const string ADD = 'INSERT INTO push_devices '
        . '(session_hash, user_id, device_id, provider, expires_at) VALUES (?, ?, ?, ?, ?)';

    private const string OF_USER = 'SELECT device_id, provider FROM push_devices WHERE user_id = ? '
        . 'AND session_hash IN (?) ORDER BY session_hash';

    /** @param int $days the longest life of a session */
    public function __construct(
        private Transaction $transaction,
        private Source $reads,
        private OpenSessions $sessions,
        private ClockInterface $clock,
        private int $days,
    ) {}

    public static function oldRows(): OldRows
    {
        return new OldRows('push_devices', 'session_hash', 'expires_at');
    }

    /** A session has one device, and a device belongs to the last person who registered it. */
    public function register(string $userId, string $sessionHash, PushAddress $address): void
    {
        $this->transaction->lock("push session {$sessionHash}");
        $this->transaction->lock("push device {$address->deviceId}");
        $this->transaction->execute('DELETE FROM push_devices WHERE session_hash = ?', $sessionHash);
        $this->transaction->execute('DELETE FROM push_devices WHERE device_id = ?', $address->deviceId);
        $end = $this->clock->now()->modify("+{$this->days} days");
        $this->transaction->execute(self::ADD, $sessionHash, $userId, $address->deviceId, $address->provider, $end);
    }

    #[Override]
    public function listByUser(string $userId): array
    {
        $open = $this->sessions->openOf($userId, $this->clock->now());

        return $open === [] ? [] : array_map(
            static fn(Row $row): PushAddress => new PushAddress($row->text('device_id'), $row->text('provider')),
            $this->reads->rows(Statement::of(self::OF_USER, [$userId, $open])),
        );
    }

    #[Override]
    public function forget(PushAddress $address): void
    {
        $this->transaction->execute('DELETE FROM push_devices WHERE device_id = ?', $address->deviceId);
    }
}
