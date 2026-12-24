<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Throttle;

use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use Orbel\Cache\BoundedCounter;
use Orbel\Cache\DatabaseCounter;
use Orbel\Database\Database;
use Orbel\Throttle\Throttle;
use Override;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * A flood of 60,000 addresses against a limit counted in the database, on one machine or several.
 */
final class ThrottleFloodTest extends TestCase implements RequestHandlerInterface
{
    private const int LIMIT = 5;

    public function testTheRowsAreBoundedAndNoRequestPassesUncounted(): void
    {
        $database = Database::open('sqlite::memory:', '');
        $database->runScript(
            'CREATE TABLE counters (id VARCHAR(64) PRIMARY KEY, hits BIGINT NOT NULL, expires_at BIGINT NOT NULL)',
        );
        $throttle = new Throttle(new DatabaseCounter($database))->allowing(self::LIMIT, 10_000_000_000);
        $statuses = [];

        for ($client = 0; $client < 60_000; ++$client) {
            $statuses[] = $this->statusOf($throttle, sprintf('11.%d.0.%d', $client % 250, intdiv($client, 250)));
        }

        // The first clients have their own count, and those of each of the 250 networks share one after them.
        $passed = BoundedCounter::KEYS + 250 * self::LIMIT;
        self::assertSame([200 => $passed, 429 => 60_000 - $passed], array_count_values($statuses));
        // A row for each client, for each network, and for the keys of each of the two families.
        self::assertCount(BoundedCounter::KEYS + 250 + 2, $database->select('SELECT id FROM counters'));
        self::assertSame(200, $this->statusOf($throttle, '11.0.0.0'));
    }

    #[Override]
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return new Response(200);
    }

    private function statusOf(Throttle $throttle, string $address): int
    {
        $request = new ServerRequest('GET', '/', serverParams: ['REMOTE_ADDR' => $address]);

        return $throttle->process($request, $this)->getStatusCode();
    }
}
