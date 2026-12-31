<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications;

use Closure;
use Orbel\Notifications\Push\PushDevices;
use Orbel\Notifications\PushAddress;
use Orbel\Persistence\Source;
use Orbel\Security\Session\OpenSessions;
use Orbel\Tests\Clock\MovingClock;
use Orbel\Tests\Jobs\Children;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\Redis\TestRedis;
use Orbel\Tests\Security\Session\SessionCounter;

/** People who sign in, and their devices. */
final readonly class SignedInDevices
{
    public PushDevices $devices;

    private function __construct(public TestDatabase $base, public SessionCounter $sessions)
    {
        $this->devices = self::devicesOf($base, $base->readSide, $sessions->stored);
    }

    public static function on(TestDatabase $base): self
    {
        return new self($base, SessionCounter::on($base));
    }

    public static function withRedis(TestDatabase $base): self
    {
        return new self($base, SessionCounter::inRedis($base, TestRedis::empty()));
    }

    public static function devicesOf(TestDatabase $base, Source $reads, OpenSessions $sessions): PushDevices
    {
        return new PushDevices($base->transaction, $reads, $sessions, new MovingClock(), 2);
    }

    /** @return string the hash of the token of this new session */
    public function signIn(string $userId): string
    {
        return hash('sha256', $this->sessions->signIn($userId)->token);
    }

    public function register(string $userId, string $sessionHash, PushAddress $address): void
    {
        $this->base->transaction->run(fn() => $this->devices->register($userId, $sessionHash, $address));
    }

    public function add(string $userId, PushAddress $address): void
    {
        $this->register($userId, $this->signIn($userId), $address);
    }

    /** @return list<string> the devices of this person */
    public function of(string $userId): array
    {
        return array_column($this->devices->listByUser($userId), 'deviceId');
    }

    /**
     * The second one comes from another program, while the first one is not over.
     *
     * @param Closure(): void $first
     * @param Closure(): void $second
     */
    public function atOnce(Closure $first, Closure $second): void
    {
        $signal = sys_get_temp_dir() . '/' . bin2hex(random_bytes(8));
        $this->base->readSide->close();
        $other = Children::start(function () use ($second, $signal): void {
            Children::waitUntil(static fn(): bool => file_exists($signal));
            $this->base->transaction->run($second);
        });

        $this->base->transaction->run(static function () use ($first, $signal): void {
            $first();
            touch($signal);
            usleep(300_000);
        });
        Children::waitForEnd($other);
    }
}
