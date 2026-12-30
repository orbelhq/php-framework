<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use DateTimeImmutable;
use LogicException;
use Orbel\Application\Caller;
use Orbel\Http\Message\OutgoingResponse;
use Orbel\Http\Server\IncomingRequest;
use Orbel\Http\Server\Middleware;
use Orbel\Http\Server\Middlewares;
use Orbel\Http\Server\Next;
use Orbel\Tests\Observability\Reader;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use stdClass;

final class MiddlewaresTest extends TestCase
{
    private const array GLOBAL_BEFORE = ['OuterMiddleware before', 'InnerMiddleware before'];

    private const array GLOBAL_AFTER = ['InnerMiddleware after 204', 'OuterMiddleware after 204'];

    #[TestWith(['/v1/checkpoints'], 'the guards first')]
    #[TestWith(['/v1/reordered-checkpoints'], 'mixed on the route')]
    public function testSeeTheRequestThenTheAnswerInTheOppositeOrder(string $address): void
    {
        self::assertSame(
            [
                ...self::GLOBAL_BEFORE,
                'RouteMiddleware before', 'LastMiddleware before',
                'FirstGuard', 'SecondGuard', 'action',
                'LastMiddleware after 204', 'RouteMiddleware after 204',
                ...self::GLOBAL_AFTER,
            ],
            new CheckpointSite()->checkpoints($address),
        );
    }

    #[TestWith(['{"outcome":', 400], 'an answer to a body that nobody can read')]
    #[TestWith(['{"outcome":"nothing"}', 422], 'an answer to a wrong field')]
    #[TestWith(['{"outcome":"refused"}', 409], 'a refusal of the action')]
    #[TestWith(['{"outcome":"failed"}', 500], 'a failure of the action')]
    public function testSeeTheAnswerOfARefusal(string $body, int $status): void
    {
        $site = new CheckpointSite();

        self::assertSame("OuterMiddleware after {$status}", array_last($site->checkpoints('/v1/checkpoints', $body)));
        self::assertSame('seen', $site->post('/v1/checkpoints', $body)->headers['X-OuterMiddleware'] ?? '');
    }

    #[TestWith(['POST /v1/unknown', 404], 'an unknown address')]
    #[TestWith(['GET /v1/checkpoints', 405], 'another method')]
    #[TestWith(['POST /v1/private-checkpoints', 401], 'nobody signed in')]
    public function testDoNotSeeWhatTheCoreRefusesBeforeThem(string $request, int $status): void
    {
        $site = new CheckpointSite();
        $logs = Reader::ofTheLogs();

        $response = $site->call($request, '{"outcome":"done"}');

        self::assertSame([$status, []], [$response->status, array_column($logs->lines(), 'checkpoint')]);
        self::assertArrayNotHasKey('X-OuterMiddleware', $response->headers);
    }

    public function testRunTheActionOnceWhenOneGoesOnTwice(): void
    {
        self::assertSame(
            [...self::GLOBAL_BEFORE, 'RepeatingMiddleware', 'action', ...self::GLOBAL_AFTER],
            new CheckpointSite()->checkpoints('/v1/repeated-checkpoints'),
        );
    }

    public function testGoOnWhenOneNeverDoes(): void
    {
        $middlewares = Middlewares::of([stdClass::class], static fn(): Middleware => new class implements Middleware {
            #[Override]
            public function handle(IncomingRequest $request, Next $next): OutgoingResponse
            {
                return new OutgoingResponse(403, 'no');
            }
        });
        $request = new IncomingRequest('/v1/books', new Caller(new DateTimeImmutable()), static fn(): string => '');

        $answer = new OutgoingResponse(204);

        self::assertEquals($answer, $middlewares->around($request, static fn(): OutgoingResponse => $answer));
    }

    #[TestWith(['/v1/checkpoints-that-fail-before'], 'before the action')]
    #[TestWith(['/v1/checkpoints-that-fail-after'], 'after the action')]
    public function testGoOnWithoutTheOneThatFails(string $address): void
    {
        $site = new CheckpointSite();
        $logs = Reader::ofTheLogs();

        self::assertSame(204, $site->post($address)->status);

        $lines = $logs->lines();
        self::assertSame(
            [...self::GLOBAL_BEFORE, 'action', ...self::GLOBAL_AFTER],
            array_column($lines, 'checkpoint'),
        );
        self::assertSame(['The middleware is broken.'], array_column($lines, 'exception.message'));
    }

    public function testSeeTheRouteAndTheCallerOnAnAddressOfTheCoreToo(): void
    {
        $site = new CheckpointSite();
        $logs = Reader::ofTheLogs();

        $site->post('/v1/sessions', '{"userId":"tom"}');
        $line = $logs->lines()[0] ?? [];

        self::assertSame(
            ['ada', '/v1/sessions'],
            [$line['checkpoint.caller'] ?? '', $line['checkpoint.route'] ?? ''],
        );
    }

    public function testDoNotReadWhatProvesWhoCalls(): void
    {
        $site = new CheckpointSite();
        $logs = Reader::ofTheLogs();
        $secrets = ['cookie' => 'theme=dark', 'proxy-authorization' => 'Basic YWRhOnNlY3JldA=='];

        $site->post('/v1/checkpoints-with-headers', headers: ['x-app-version' => '3.2.0', ...$secrets]);

        self::assertContains(
            'HeaderMiddleware reads X-App-Version=3.2.0 Authorization= Cookie= Proxy-Authorization=',
            array_column($logs->lines(), 'checkpoint'),
        );
    }

    public function testAddAHeaderAndReplaceNone(): void
    {
        $response = new CheckpointSite()->post('/v1/checkpoints-with-headers', '{"outcome":"refused"}');

        self::assertSame(
            [
                'Content-Type' => 'application/problem+json',
                'X-Added' => 'yes',
                'X-InnerMiddleware' => 'seen',
                'X-OuterMiddleware' => 'seen',
            ],
            array_diff_key($response->headers, ['RateLimit-Policy' => '', 'RateLimit' => '']),
        );
    }

    public function testAreMiddlewares(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('stdClass is not a middleware. Write: implements Middleware (E20).');

        Middlewares::of([stdClass::class], static fn(): object => new stdClass());
    }
}
