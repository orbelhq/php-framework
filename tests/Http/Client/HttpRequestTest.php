<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Client;

use Closure;
use LogicException;
use Orbel\Decimal\Decimal;
use Orbel\Http\Client\HttpRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class HttpRequestTest extends TestCase
{
    #[TestDox('Sends $method')]
    #[TestWith(['GET'])]
    #[TestWith(['POST'])]
    #[TestWith(['PUT'])]
    #[TestWith(['PATCH'])]
    #[TestWith(['DELETE'])]
    public function testSendsEachMethod(string $method): void
    {
        $request = Service::request();
        $url = Service::url();

        $response = match ($method) {
            'POST' => $request->post($url),
            'PUT' => $request->put($url),
            'PATCH' => $request->patch($url),
            'DELETE' => $request->delete($url),
            default => $request->get($url),
        };

        self::assertSame([$method, '/orders', ''], self::received($response->json()));
        self::assertArrayNotHasKey('content-type', Service::headers($response));
    }

    public function testReadsTheHeadersOfAHeadWithoutABody(): void
    {
        $response = Service::request()->head(Service::url());

        self::assertSame(['application/json', ''], [$response->header('Content-Type'), $response->body]);
    }

    public function testSendsJson(): void
    {
        $response = Service::request()->post(Service::url(), ['price' => new Decimal('12.50'), 'shop' => 'Café']);

        self::assertSame(['POST', '/orders', '{"price":"12.5","shop":"Caf\u00e9"}'], self::received($response->json()));
        self::assertSame('application/json', Service::headers($response)['content-type'] ?? '');
    }

    public function testSendsAForm(): void
    {
        $response = Service::request()->withForm(['to' => '+33 6', 'times' => 2])->post(Service::url());

        self::assertSame(['POST', '/orders', 'to=%2B33+6&times=2'], self::received($response->json()));
        self::assertSame('application/x-www-form-urlencoded', Service::headers($response)['content-type'] ?? '');
    }

    public function testSendsAnyText(): void
    {
        $response = Service::request()->withBody("id\n7\n", 'text/csv')->put(Service::url());

        self::assertSame(['PUT', '/orders', "id\n7\n"], self::received($response->json()));
        self::assertSame('text/csv', Service::headers($response)['content-type'] ?? '');
    }

    public function testSaysTheTypeOfTheLastWordOfTheProject(): void
    {
        $request = Service::request()->withHeaders(['Content-Type' => 'text/plain'])->withBody('7', 'text/csv');

        self::assertSame('text/csv', $request->header('Content-Type'));
    }

    public function testLetsTheProjectChooseTheTypeOfItsBody(): void
    {
        $request = Service::request()->withHeaders(['Content-Type' => 'application/vnd.api+json']);

        $headers = Service::headers($request->post(Service::url(), ['id' => 7]));

        self::assertSame('application/vnd.api+json', $headers['content-type'] ?? '');
    }

    /** @param Closure(HttpRequest): HttpRequest $sign */
    #[DataProvider('signatures')]
    public function testSaysWhoCalls(Closure $sign, string $expected): void
    {
        $headers = Service::headers($sign(Service::request())->get(Service::url()));

        self::assertSame($expected, $headers['authorization'] ?? '');
    }

    /** @return iterable<string, array{Closure(HttpRequest): HttpRequest, string}> */
    public static function signatures(): iterable
    {
        $token = static fn(HttpRequest $request): HttpRequest => $request->withToken('sk_1');

        yield 'with a token' => [$token, 'Bearer sk_1'];
        yield 'with a name and a password' => [
            static fn(HttpRequest $request): HttpRequest => $request->withBasicAuth('ada', 'pass:word'),
            'Basic ' . base64_encode('ada:pass:word'),
        ];
    }

    #[TestWith(['/orders', '/orders?page=2&status=to%20pay&sort=id'], 'an address without a question')]
    #[TestWith(['/orders#top', '/orders?page=2&status=to%20pay&sort=id'], 'an address for a browser')]
    #[TestWith(['/orders?shop=1', '/orders?shop=1&page=2&status=to%20pay&sort=id'], 'an address with one')]
    public function testAddsWhatIsAskedToTheAddress(string $path, string $expected): void
    {
        $request = Service::request()->withQuery(['page' => 2, 'status' => 'to pay'])->withQuery(['sort' => 'id']);

        self::assertSame(['GET', $expected, ''], self::received($request->get(Service::url($path))->json()));
    }

    public function testChangesNothingInTheRequestThatItStartsFrom(): void
    {
        $request = Service::request();
        $request->withToken('sk_1')->withForm(['a' => 'b']);

        self::assertSame(['', ''], [$request->header('Authorization'), $request->body]);
    }

    public function testShowsATestWhatItHolds(): void
    {
        $request = Service::request()->withToken('sk_1')->withForm(['to' => 'ada']);

        self::assertSame(['Bearer sk_1', 'to=ada'], [$request->header('authorization'), $request->body]);
    }

    /** @param Closure(HttpRequest): mixed $call */
    #[DataProvider('impossibleCalls')]
    public function testRefusesABodyThatMakesNoSense(Closure $call, string $sentence): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        $call(Service::request()->withForm(['a' => 'b']));
    }

    /** @return iterable<string, array{Closure(HttpRequest): mixed, string}> */
    public static function impossibleCalls(): iterable
    {
        $url = Service::url();

        yield 'with GET' => [static fn(HttpRequest $form): mixed => $form->get($url), 'A call with GET has no body.'];
        yield 'with HEAD' => [
            static fn(HttpRequest $form): mixed => $form->head($url),
            'A call with HEAD has no body.',
        ];
        yield 'a form and JSON' => [static fn(HttpRequest $form): mixed => $form->post($url, []), 'already has a body'];
        yield 'two forms' => [
            static fn(HttpRequest $form): mixed => $form->withForm(['b' => 'c']),
            'already has a body',
        ];
        yield 'a form and a text' => [
            static fn(HttpRequest $form): mixed => $form->withBody('a', 'text/plain'),
            'already has a body',
        ];
    }

    public function testNeverShowsWhatOpensTheService(): void
    {
        $request = Service::request()->withToken('sk_1')->withForm(['secret' => 'sk_1']);

        self::assertStringNotContainsString('sk_1', var_export($request->__debugInfo(), true));
    }

    /**
     * @param array<mixed> $echo
     * @return list<mixed>
     */
    private static function received(array $echo): array
    {
        return [$echo['method'] ?? null, $echo['url'] ?? null, $echo['body'] ?? null];
    }
}
