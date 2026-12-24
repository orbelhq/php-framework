<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Throttle;

use Closure;
use Exception;
use LogicException;
use Nyholm\Psr7\ServerRequest;
use Orbel\Cache\Counter;
use Orbel\Http\HttpException;
use Orbel\Throttle\Throttle;
use Override;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;
use Throwable;

/**
 * A counter that does not count: the request never runs, and can be sent again.
 */
final class ThrottleFailureTest extends TestCase
{
    /**
     * @return iterable<string, array{Throwable}>
     */
    public static function failures(): iterable
    {
        yield 'as the contract says' => [new RuntimeException('The server of the counts is down.')];

        yield 'as the client of a server may' => [new Exception('Connection refused.')];
    }

    #[DataProvider('failures')]
    public function testACounterThatFailsRefusesTheRequest(Throwable $failure): void
    {
        $refusal = self::refusal(static fn(): int => throw $failure);

        self::assertSame($failure, $refusal->getPrevious());
    }

    /**
     * Orbel tells a busy database from one that refuses the connection, and a missing table from both.
     */
    public function testAnErrorOfTheDatabaseIsLeftToOrbel(): void
    {
        $failure = new PDOException('The server is gone.');
        $this->expectExceptionObject($failure);

        self::refusal(static fn(): int => throw $failure);
    }

    #[TestWith([0])]
    #[TestWith([-5])]
    public function testACountBelowOneLiftsNoLimit(int $count): void
    {
        $refusal = self::refusal(static fn(): int => $count);

        self::assertSame(
            sprintf('The counter gave %d, and not a number from 1.', $count),
            $refusal->getPrevious()?->getMessage(),
        );
    }

    /**
     * @param Closure(): int $count
     */
    private static function refusal(Closure $count): HttpException
    {
        try {
            new Throttle(self::counter($count))->process(new ServerRequest('GET', '/ping'), self::unreachable());
        } catch (HttpException $error) {
            self::assertSame([503, ['Retry-After' => '1']], [$error->status, $error->headers]);
            self::assertSame('The API is busy. Try again in a moment.', $error->getMessage());

            return $error;
        }

        self::fail('The request should be refused.');
    }

    /**
     * @param Closure(): int $count
     */
    private static function counter(Closure $count): Counter
    {
        return new readonly class ($count) implements Counter {
            /**
             * @param Closure(): int $count
             */
            public function __construct(private Closure $count) {}

            #[Override]
            public function increment(string $key, int $seconds): int
            {
                return ($this->count)();
            }
        };
    }

    private static function unreachable(): RequestHandlerInterface
    {
        return new class implements RequestHandlerInterface {
            #[Override]
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw new LogicException('An uncounted request ran.');
            }
        };
    }
}
