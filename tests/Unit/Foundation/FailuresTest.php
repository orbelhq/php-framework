<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Foundation;

use LogicException;
use Nyholm\Psr7\ServerRequest;
use Orbel\Foundation\Failures;
use Orbel\Foundation\Problems;
use Orbel\Http\HttpException;
use Orbel\Tests\Fixtures\CollectingLogger;
use Orbel\Validation\ValidationException;
use Override;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Throwable;

/**
 * How an error is answered and logged, without an API.
 */
final class FailuresTest extends TestCase
{
    private CollectingLogger $logger;

    private Problems $problems;

    #[Override]
    protected function setUp(): void
    {
        $this->logger = new CollectingLogger();
        $this->problems = new Problems();
    }

    public function testAnUnknownErrorIsLoggedAndHiddenFromTheClient(): void
    {
        $error = new RuntimeException('The password is s3cret.');
        $response = $this->answer($error);

        self::assertSame(500, $response->getStatusCode());
        self::assertStringNotContainsString('s3cret', (string) $response->getBody());
        self::assertSame(['error Request failed: {error}'], $this->logger->lines);
        self::assertSame([
            'error' => 'RuntimeException: The password is s3cret.',
            'exception' => $error,
            'method' => 'PUT',
            'path' => '/orders/3',
        ], $this->logger->contexts[0]);
    }

    public function testAnUnknownErrorSaysWhyInDebug(): void
    {
        $response = $this->answer(new RuntimeException('No stock.'), true);

        self::assertStringContainsString('"detail":"No stock."', (string) $response->getBody());
    }

    public function testARefusalIsAnsweredAndNotLogged(): void
    {
        $this->problems->add([RuntimeException::class => 409]);
        $response = $this->answer(new RuntimeException('The order is closed.'));

        self::assertSame(409, $response->getStatusCode());
        self::assertStringContainsString('"detail":"The order is closed."', (string) $response->getBody());
        self::assertSame([], $this->logger->lines);
    }

    public function testAWrongInputNamesItsFields(): void
    {
        $response = $this->answer(new ValidationException(['name' => ['Is required.']]));

        self::assertSame(422, $response->getStatusCode());
        self::assertStringContainsString('"errors":{"name":["Is required."]}', (string) $response->getBody());
    }

    public function testA405WithoutItsMethodsIsAFaultOfTheCode(): void
    {
        self::assertSame(500, $this->answer(new HttpException(405))->getStatusCode());
        self::assertInstanceOf(LogicException::class, $this->logger->contexts[0]['exception'] ?? null);
    }

    private function answer(Throwable $error, bool $isDebug = false): ResponseInterface
    {
        $failures = new Failures($this->logger, $this->problems, $isDebug);

        return $failures->answer($error, new ServerRequest('PUT', '/orders/3'));
    }
}
