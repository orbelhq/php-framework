<?php

declare(strict_types=1);

namespace Orbel\Composition;

use Closure;
use Orbel\Files\FileStore;
use Orbel\Http\Client\Client;
use Orbel\Http\Client\HttpClient;
use Orbel\Persistence\Engine\Engine;
use Orbel\Persistence\Migration\TableModel;
use Orbel\Security\Session\OpenSessions;
use Orbel\Security\Session\SignedInUsers;
use Psr\Clock\ClockInterface;

/**
 * What a test puts in the place of the real thing.
 *
 * @internal
 */
final readonly class Substitutes
{
    /**
     * @param Closure(Engine): Engine $engine
     * @param Closure(HttpClient): Client $calls
     * @param (SignedInUsers&OpenSessions)|null $users the sessions of the project when there are none
     * @param list<TableModel> $tables what the core creates when the project does not hold them
     * @param array<class-string, object> $objects by contract
     * @param ?FileStore $fileStore none for the one of the project
     */
    public function __construct(
        public ClockInterface $clock,
        public Closure $engine,
        public Closure $calls,
        public (SignedInUsers&OpenSessions)|null $users,
        public array $tables,
        public array $objects,
        public ?FileStore $fileStore = null,
    ) {}

    public static function none(ClockInterface $clock): self
    {
        return new self(
            $clock,
            static fn(Engine $engine): Engine => $engine,
            static fn(HttpClient $client): HttpClient => $client,
            null,
            [],
            [],
        );
    }

    /**
     * @param class-string $contract
     * @param ?class-string $own the class of the project that follows this contract, null when it wrote none
     * @param Closure(class-string): object $build
     */
    public function insteadOf(string $contract, ?string $own, Closure $build): ?object
    {
        return $this->objects[$contract] ?? ($own === null ? null : $build($own));
    }
}
