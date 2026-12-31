<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Body;

use Closure;
use Orbel\Application\Caller;
use Orbel\Http\Message\Problem;
use Orbel\Security\Limits\ConcurrencyLimit;

/**
 * How many files this server receives at once: a caller that sends slowly keeps its thread (B44).
 *
 * @internal
 */
final readonly class UploadPlaces
{
    private const int PLACES = 8;

    private const int PLACES_OF_AN_ACCOUNT = 2;

    /** PHP stops a request that is too long a little after its limit. */
    private const int SECONDS_TO_STOP = 5;

    /** @param int $timeoutSeconds the most that a request takes: then its place is free again, even if it was killed */
    public function __construct(private int $timeoutSeconds) {}

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    public function during(Caller $caller, Closure $work): mixed
    {
        $onThisServer = static fn(): mixed
            => new ConcurrencyLimit('file-upload', self::PLACES, seconds: 0)->run($work);

        return $caller->id === '' ? $onThisServer() : $this->ofAnAccount($caller->id, $onThisServer);
    }

    /**
     * @template T
     * @param Closure(): T $work
     * @return T
     */
    private function ofAnAccount(string $account, Closure $work): mixed
    {
        $mostSeconds = $this->timeoutSeconds + self::SECONDS_TO_STOP;
        $names = array_map(
            static fn(int $number): string => "orbel:upload:{$number}:" . hash('xxh128', $account),
            range(1, self::PLACES_OF_AN_ACCOUNT),
        );
        $place = array_find($names, static fn(string $name): bool => apcu_add($name, true, $mostSeconds))
            ?? throw new Problem(
                429,
                'too_many_requests',
                'This account already sends two files. Wait until one of them ends.',
                headers: ['Retry-After' => '1'],
            );

        try {
            return $work();
        } finally {
            apcu_delete($place);
        }
    }
}
