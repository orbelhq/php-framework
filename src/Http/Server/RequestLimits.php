<?php

declare(strict_types=1);

namespace Orbel\Http\Server;

use Orbel\Application\Caller;
use Orbel\Http\Message\Json;
use Orbel\Http\Message\Problem;
use Orbel\Http\Message\Response;
use Orbel\Observability\Log;
use Orbel\Routing\Route;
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

    public function __construct(
        private readonly Route $route,
        private readonly DefaultLimit $default,
        private readonly Counter $counter,
    ) {}

    public function countForEveryRoute(Caller $caller): void
    {
        $this->everyRoute = $this->default->count($caller);
        $this->refuseExcess($this->everyRoute, $caller);
    }

    /** @param array<mixed> $fields what the caller sent, by name */
    public function countForThisRoute(Caller $caller, array $fields): void
    {
        foreach ($this->ownFirst() as $limit) {
            $quota = $this->counter->count($limit, $this->key($limit, $caller, $fields), $caller->now);

            // What remains for a phone number would tell a stranger what somebody else does (H22).
            if ($limit->fieldNames() === []) {
                $this->thisRoute[] = $quota;
            }

            $this->refuseExcess($quota, $caller);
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

        return [...$own, ...array_diff_key($this->route->limits, $own)];
    }

    public function announceOn(Response $response): Response
    {
        return $this->everyRoute === null ? $response : $response->withHeadersOfTheCore(
            RateLimitHeaders::of($this->everyRoute, $this->thisRoute, $this->route->limits),
        );
    }

    /**
     * Only a hash is stored (H21).
     *
     * @param array<mixed> $fields
     */
    private function key(Limit $limit, Caller $caller, array $fields): string
    {
        $parts = array_map(static fn(string $name): string => match ($name) {
            Limit::IP => PartitionKey::ip($caller->address),
            Limit::CALLER => PartitionKey::caller($caller),
            default => isset($fields[$name])
                ? PartitionKey::field(Json::text($fields[$name]))
                : PartitionKey::caller($caller),
        }, $limit->per);

        return hash('sha256', serialize([$this->route->method, $this->route->path, $limit->name, $parts]));
    }

    private function refuseExcess(Quota $quota, Caller $caller): void
    {
        if (!$quota->isExceeded()) {
            return;
        }

        Log::warn('excess_rate_limit_exceeded', 'A caller asked too often', array_filter([
            'user.id' => $caller->id,
            'client.address' => $caller->address,
            'http.route' => $this->route->path,
        ], static fn(string $value): bool => $value !== ''));

        throw new Problem(429, 'too_many_requests', 'Too many requests. Wait, then try again.', headers: [
            'Retry-After' => (string) $quota->secondsLeft,
        ]);
    }
}
