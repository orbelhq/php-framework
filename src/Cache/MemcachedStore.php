<?php

declare(strict_types=1);

namespace Orbel\Cache;

use Closure;
use Memcached;
use Orbel\Observability\Log;
use Override;

/** @internal */
final class MemcachedStore implements CacheDriver
{
    private const int MILLISECONDS_TO_WAIT = 1_000;

    private const int SECONDS_OF_REST = 5;

    /** Beyond it, Memcached reads a number of seconds as a date. */
    private const int LONGEST_DURATION = 30 * 86_400;

    /** All the threads of the server share this name. */
    private const string RESTS = 'orbel:memcached.rests';

    private const array ANSWERS = [Memcached::RES_SUCCESS, Memcached::RES_NOTFOUND, Memcached::RES_NOTSTORED];

    /** It answers, and only this value is not kept. */
    private const array REFUSALS = [
        Memcached::RES_E2BIG,
        Memcached::RES_SERVER_ERROR,
        Memcached::RES_SERVER_MEMORY_ALLOCATION_FAILURE,
    ];

    private ?Memcached $server = null;

    public function __construct(private readonly MemcachedUrl $url) {}

    #[Override]
    public function read(string $name): ?string
    {
        $text = $this->ask(static fn(Memcached $server): mixed => $server->get($name));

        return is_string($text) ? $text : null;
    }

    #[Override]
    public function write(string $name, string $text, int $seconds): void
    {
        $this->ask(static fn(Memcached $server): bool => $server->set($name, $text, self::end($seconds)));
    }

    #[Override]
    public function remove(string $name): void
    {
        $this->ask(static fn(Memcached $server): bool => $server->delete($name));
    }

    #[Override]
    public function takeTurn(string $name, int $seconds): ?bool
    {
        return $this->ask(static fn(Memcached $server): bool => $server->add("turn:{$name}", '', $seconds));
    }

    #[Override]
    public function endTurn(string $name): void
    {
        $this->remove("turn:{$name}");
    }

    /**
     * @template T
     * @param Closure(Memcached): T $question
     * @return ?T null when Memcached refuses, or does not answer
     */
    private function ask(Closure $question): mixed
    {
        if (apcu_exists(self::RESTS)) {
            return null;
        }

        $server = $this->server ??= $this->connect();
        $answer = $question($server);

        if (in_array($server->getResultCode(), self::ANSWERS, true)) {
            return $answer;
        }

        Log::warn('cache.failed', 'Memcached did not do it', ['exception.message' => $server->getResultMessage()]);

        if (!in_array($server->getResultCode(), self::REFUSALS, true)) {
            $this->server = null;
            apcu_store(self::RESTS, true, self::SECONDS_OF_REST);
        }

        return null;
    }

    private function connect(): Memcached
    {
        $server = new Memcached();
        $server->setOptions([
            Memcached::OPT_COMPRESSION => false,
            Memcached::OPT_CONNECT_TIMEOUT => self::MILLISECONDS_TO_WAIT,
            Memcached::OPT_POLL_TIMEOUT => self::MILLISECONDS_TO_WAIT,
            Memcached::OPT_SEND_TIMEOUT => self::MILLISECONDS_TO_WAIT * 1_000,
            Memcached::OPT_RECV_TIMEOUT => self::MILLISECONDS_TO_WAIT * 1_000,
            Memcached::OPT_TCP_NODELAY => true,
        ]);
        $server->addServer($this->url->host, $this->url->port);

        return $server;
    }

    private static function end(int $seconds): int
    {
        return $seconds > self::LONGEST_DURATION ? time() + $seconds : $seconds;
    }
}
