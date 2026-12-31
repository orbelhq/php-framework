<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Closure;
use Orbel\Application\Caller;
use Orbel\Application\Json;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Message\Problem;
use Orbel\Routing\Route;
use Orbel\Security\AccountProtected;
use Orbel\Security\AccountProtection;
use Orbel\Security\Authentication;
use Orbel\Security\Counter;
use Orbel\Security\DefaultLimit;
use Orbel\Security\Limit;
use Orbel\Security\PartitionKey;
use Orbel\Security\Quota;

/**
 * The limits that one request meets, and what its answer says of them.
 *
 * @internal
 */
final class RequestLimits
{
    /** Nothing is counted yet when the core cannot say who calls. */
    private ?Quota $everyRoute = null;

    /** @var list<Quota> */
    private array $thisRoute = [];

    /** @param list<Limit> $signIns the ones of a route where somebody signs in */
    public function __construct(
        private readonly Route $route,
        private readonly array $signIns,
        private readonly DefaultLimit $default,
        private readonly Counter $counter,
        private readonly AccountProtection $accounts,
    ) {}

    public function countForEveryRoute(Authentication $known): void
    {
        $this->everyRoute = $this->default->count($known);
        $this->refuseExcess($this->everyRoute, $known->caller);
    }

    /** @param array<mixed> $fields what the caller sent, by name */
    public function countForThisRoute(Authentication $known, array $fields): void
    {
        foreach ($this->ownFirst() as $limit) {
            $quota = $this->counter->count($limit, $this->key($limit, $known, $fields), $known->caller->now);

            // What remains for a phone number would tell a stranger what somebody else does (H22).
            if ($limit->fieldNames() === []) {
                $this->thisRoute[] = $quota;
            }

            $this->refuseExcess($quota, $known->caller);
        }
    }

    /**
     * @template T
     * @param array<mixed> $fields what the caller sent, by name
     * @param Closure(): T $action
     * @return T
     */
    public function protectAccount(Authentication $known, array $fields, Closure $action): mixed
    {
        $field = $this->route->signInField;

        if ($field === null) {
            return $action();
        }

        try {
            return $this->accounts->around(self::part($field, $known, $fields), $known->caller, $action);
        } catch (AccountProtected $error) {
            RefusalLog::tooMany($known->caller, $this->route->path);

            throw self::tooMany('account_protected', $error->getMessage(), $error->secondsLeft);
        }
    }

    /**
     * A caller who is over its own limit counts nothing against the phone number of somebody else.
     *
     * @return list<Limit>
     */
    private function ownFirst(): array
    {
        $own = array_filter($this->route->limits, static fn(Limit $limit): bool => $limit->isOfOneCaller());

        return [...$this->signIns, ...$own, ...array_diff_key($this->route->limits, $own)];
    }

    public function announceOn(OutgoingResponse $response): OutgoingResponse
    {
        return $this->everyRoute === null ? $response : $response->withHeadersOfTheCore(
            RateLimitHeaders::of($this->everyRoute, $this->thisRoute, [...$this->signIns, ...$this->route->limits]),
        );
    }

    /**
     * Only a hash is stored (H21).
     *
     * @param array<mixed> $fields
     */
    private function key(Limit $limit, Authentication $known, array $fields): string
    {
        $parts = array_map(static fn(string $name): string => self::part($name, $known, $fields), $limit->per);
        $where = in_array($limit, $this->signIns, true) ? 'sign-in' : "{$this->route->method} {$this->route->path}";

        return hash('sha256', serialize([$where, $limit->requests, $limit->seconds, $parts]));
    }

    /** @param array<mixed> $fields */
    private static function part(string $name, Authentication $known, array $fields): string
    {
        return match ($name) {
            Limit::IP => PartitionKey::ip($known->caller->address),
            Limit::CALLER => $known->partition(),
            default => isset($fields[$name])
                ? PartitionKey::field(Json::text($fields[$name]))
                : $known->partition(),
        };
    }

    private function refuseExcess(Quota $quota, Caller $caller): void
    {
        if ($quota->isExceeded()) {
            RefusalLog::tooMany($caller, $this->route->path);

            throw self::tooMany('too_many_requests', 'Too many requests. Wait, then try again.', $quota->secondsLeft);
        }
    }

    private static function tooMany(string $code, string $sentence, int $secondsLeft): Problem
    {
        return new Problem(429, $code, $sentence, headers: ['Retry-After' => (string) $secondsLeft]);
    }
}
