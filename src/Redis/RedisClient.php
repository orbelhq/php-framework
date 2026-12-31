<?php

declare(strict_types=1);

namespace Orbel\Redis;

use Closure;
use Orbel\Observability\Log;
use Redis;
use RedisException;

/**
 * The connection of this thread to Redis, open from the first question.
 *
 * @internal
 */
final class RedisClient
{
    private const int SECONDS_TO_WAIT = 1;

    private const int SECONDS_OF_REST = 5;

    private const string REFUSED = 'redis.refused';

    private const string FAILED = 'redis.failed';

    private ?Redis $server = null;

    public function __construct(private readonly RedisUrl $url) {}

    /**
     * @template T
     * @param Closure(Redis): T $question
     * @return T
     * @throws RedisUnavailable at once after a failure, so that each request does not wait too
     */
    public function ask(Closure $question): mixed
    {
        if (apcu_exists(self::momentOf(self::FAILED))) {
            throw new RedisUnavailable('Redis did not answer a moment ago.');
        }

        try {
            $server = $this->server ??= $this->connect();
            $answer = $question($server);
            $refusal = $server->getLastError();

            return $refusal === null ? $answer : throw new RedisException($refusal);
        } catch (RedisException $error) {
            $this->note($error);

            throw new RedisUnavailable('Redis does not answer, or refuses.', previous: $error);
        }
    }

    private function connect(): Redis
    {
        $server = new Redis();
        $server->connect(
            $this->url->host,
            $this->url->port,
            self::SECONDS_TO_WAIT,
            read_timeout: self::SECONDS_TO_WAIT,
            context: $this->url->password === '' ? null : ['auth' => [$this->url->user, $this->url->password]],
        );
        // A lost connection opens again by itself, and each try waits one second. connect() forgets this option.
        $server->setOption(Redis::OPT_MAX_RETRIES, 1);

        return $server->select($this->url->database)
            ? $server
            : throw new RedisException((string) $server->getLastError());
    }

    private function note(RedisException $error): void
    {
        if ($this->server?->isConnected() === true && $this->server->getLastError() !== null) {
            $this->server->clearLastError();
            self::warnOnce(self::REFUSED, 'Redis refuses', $error);

            return;
        }

        $this->server = null;
        self::warnOnce(self::FAILED, 'Redis does not answer', $error);
    }

    private static function warnOnce(string $event, string $message, RedisException $error): void
    {
        if (apcu_add(self::momentOf($event), true, self::SECONDS_OF_REST)) {
            Log::warn($event, $message, ['exception.message' => $error->getMessage()]);
        }
    }

    /** All the threads of the server share this name. */
    private static function momentOf(string $event): string
    {
        return "orbel:{$event}";
    }
}
