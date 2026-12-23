<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Log;

use Orbel\Log\RequestLogger;
use Orbel\Tests\Fixtures\CollectingLogger;
use Override;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The ids of a request in the lines of a logger that knows nothing of Orbel.
 */
final class RequestLoggerTest extends TestCase
{
    private CollectingLogger $written;

    private RequestLogger $logger;

    #[Override]
    protected function setUp(): void
    {
        $this->written = new CollectingLogger();
        $this->logger = RequestLogger::around($this->written);
    }

    public function testTheLinesOfARequestCarryItsIdsUntilItEnds(): void
    {
        $work = function (): string {
            $this->logger->info('Saved', ['id' => 3]);

            return 'answer';
        };

        self::assertSame('answer', $this->logger->during(['request_id' => 'r1', 'trace_id' => 't1'], $work));
        $this->logger->warning('Pruned');

        self::assertSame(['info Saved', 'warning Pruned'], $this->written->lines);
        self::assertSame([['id' => 3, 'request_id' => 'r1', 'trace_id' => 't1'], []], $this->written->contexts);
    }

    public function testAWorkInsideAnotherGivesItsIdsBack(): void
    {
        $inner = fn(): mixed => $this->logger->during(['request_id' => 'r2'], static fn(): null => null);
        $this->logger->during(['request_id' => 'r1'], function () use ($inner): void {
            $inner();
            $this->logger->info('Saved');
        });

        self::assertSame([['request_id' => 'r1']], $this->written->contexts);
    }

    public function testARequestThatFailsLeavesNoId(): void
    {
        try {
            $this->logger->during(['request_id' => 'r1'], static fn(): never => throw new RuntimeException('Down.'));
        } catch (RuntimeException) {
            $this->logger->info('Pruned');
        }

        self::assertSame([[]], $this->written->contexts);
    }

    public function testNeitherAPlaceholderNorTheContextTakesTheIdOfTheRequest(): void
    {
        $forge = function (): void {
            $this->logger->info('Gone {request_id} {name}', ['request_id' => 'forged', 'name' => 'Ada']);
        };
        $this->logger->during(['request_id' => 'r1'], $forge);

        self::assertSame(['info Gone { request_id } {name}'], $this->written->lines);
        self::assertSame([['name' => 'Ada', 'request_id' => 'r1']], $this->written->contexts);
    }

    public function testALoggerIsWrappedOnce(): void
    {
        self::assertSame($this->logger, RequestLogger::around($this->logger));
    }
}
