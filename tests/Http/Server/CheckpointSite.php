<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Tests\Observability\Reader;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\WitnessSite;
use RuntimeException;

/** The witness that shows the order of a request, called by the user `ada`. */
final readonly class CheckpointSite
{
    private WitnessSite $site;

    private string $token;

    public function __construct()
    {
        $this->site = new WitnessSite('request-order', TestDatabase::empty('sqlite:'));
        $content = $this->site->call('POST /v1/sessions', '{"userId":"ada"}')->response->content;
        $token = ((array) json_decode($content, true, 512, JSON_THROW_ON_ERROR))['token'] ?? null;
        $this->token = is_string($token) ? $token : throw new RuntimeException($content);
    }

    /** @param array<string, string> $headers */
    public function post(string $address, string $body = '{"outcome":"done"}', array $headers = []): OutgoingResponse
    {
        return $this->call("POST {$address}", $body, ['authorization' => "Bearer {$this->token}", ...$headers]);
    }

    /** @param array<string, string> $headers */
    public function call(string $request, string $body, array $headers = []): OutgoingResponse
    {
        return $this->site->call($request, $body, $headers)->response;
    }

    /** @return list<mixed> the checkpoints of this request, in order */
    public function checkpoints(string $address, string $body = '{"outcome":"done"}'): array
    {
        $logs = Reader::ofTheLogs();
        $this->post($address, $body);

        return array_column($logs->lines(), 'checkpoint');
    }
}
