<?php

declare(strict_types=1);

namespace Relay\Calls\Infrastructure;

use LogicException;
use Orbel\Files\FileContent;
use Orbel\Http\Client\Http;
use Orbel\Http\Client\HttpRequest;
use Orbel\Http\Client\HttpResponse;
use Orbel\Http\Client\ServiceUnavailable;
use Override;
use Relay\Calls\Application\BodyKind;
use Relay\Calls\Application\CallGateway;
use Relay\Calls\Application\HttpMethod;
use Relay\Calls\Application\MakeCallInput;
use Relay\Calls\Application\ServiceAnswerView;

final readonly class HttpCallGateway implements CallGateway
{
    private const string TEXT = 'Café & co';

    #[Override]
    public function call(MakeCallInput $call): ServiceAnswerView
    {
        try {
            $answer = self::send($call);
        } catch (ServiceUnavailable $outage) {
            return $call->hasFallback ? new ServiceAnswerView(0, 'fallback') : throw $outage;
        }

        return new ServiceAnswerView($answer->status, $answer->body);
    }

    private static function send(MakeCallInput $call): HttpResponse
    {
        $request = self::request($call);
        $json = in_array($call->body, [BodyKind::Json, BodyKind::JsonAndForm], true) ? ['text' => self::TEXT] : null;

        return match ($call->method) {
            HttpMethod::Get => self::withoutJson($json, $request)->get($call->url),
            HttpMethod::Head => self::withoutJson($json, $request)->head($call->url),
            HttpMethod::Post => $request->post($call->url, $json),
            HttpMethod::Put => $request->put($call->url, $json),
            HttpMethod::Patch => $request->patch($call->url, $json),
            HttpMethod::Delete => $request->delete($call->url, $json),
        };
    }

    private static function request(MakeCallInput $call): HttpRequest
    {
        $request = Http::withHeaders(array_column($call->headers, 'value', 'name'));

        return match ($call->body) {
            BodyKind::None, BodyKind::Json => $request,
            BodyKind::Form, BodyKind::JsonAndForm => $request->withForm(['text' => self::TEXT]),
            BodyKind::File => $request->withFile(
                'document',
                new FileContent('letter.txt', 'text/plain', self::TEXT),
            ),
            BodyKind::Text => $request->withBody(self::TEXT, 'text/csv'),
        };
    }

    /** @param ?array<mixed> $json */
    private static function withoutJson(?array $json, HttpRequest $request): HttpRequest
    {
        return $json === null ? $request : throw new LogicException('get() and head() take no JSON.');
    }
}
