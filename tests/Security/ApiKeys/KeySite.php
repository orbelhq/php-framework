<?php

declare(strict_types=1);

namespace Orbel\Tests\Security\ApiKeys;

use Orbel\Http\Message\OutgoingResponse;
use Orbel\Persistence\Row;
use Orbel\Persistence\Statement\Statement;
use Orbel\Tests\Persistence\TestDatabase;
use Orbel\Tests\WitnessSite;
use RuntimeException;

/** A project that accepts the keys of its users. */
final readonly class KeySite
{
    private const string NAME = '{"name":"Till"}';

    private WitnessSite $site;

    public function __construct(public TestDatabase $database, string $requestsPerMinute = '1000000')
    {
        $this->site = new WitnessSite('api-keys', $database, [
            'API_KEY_PREFIX' => 'acme',
            'REQUESTS_PER_MINUTE' => $requestsPerMinute,
        ]);
    }

    public static function inMemory(): self
    {
        return new self(TestDatabase::empty('sqlite:'));
    }

    /** Keys of `ada`, whose identifiers are `1`, `2` and so on. */
    public static function addKeys(TestDatabase $database, int $number): void
    {
        $dates = "'2026-01-01 00:00:00', '2126-01-01 00:00:00'";
        $lines = array_map(
            static fn(int $id): string => "('{$id}', '{$id}', 'ada', 'Till', {$dates})",
            range(1, $number),
        );
        $columns = '(key_hash, id, user_id, name, created_at, expires_at)';
        $database->prepare("INSERT INTO api_keys {$columns} VALUES " . implode(', ', $lines));
    }

    /** @return string the token of a session */
    public function signIn(string $userId): string
    {
        return $this->field('token', $this->call('POST /v1/sessions', "{\"userId\":\"{$userId}\"}"));
    }

    /** @return string a key of the user who has this session */
    public function createKey(string $token): string
    {
        return $this->field('key', $this->call('POST /v1/api-keys', self::NAME, $token));
    }

    /** @param string $token of a session, or a key */
    public function call(string $request, string $body = '', string $token = ''): OutgoingResponse
    {
        return $this->send($request, $body, $token === '' ? [] : ['authorization' => "Bearer {$token}"]);
    }

    /** @param array<string, string> $headers */
    public function send(string $request, string $body, array $headers): OutgoingResponse
    {
        return $this->site->call($request, $body, $headers);
    }

    /** @return string whom this token or this key shows, or the code of the refusal */
    public function profile(string $token): string
    {
        $answer = $this->call('GET /v1/profiles/current', token: $token);

        return $answer->errorCode === '' ? $this->field('id', $answer) : $answer->errorCode;
    }

    public function field(string $name, OutgoingResponse $answer): string
    {
        $value = $this->fields($answer)[$name] ?? null;

        return is_string($value) ? $value : throw new RuntimeException("{$name}: {$answer->content}");
    }

    /** @return array<mixed> */
    public function fields(OutgoingResponse $answer): array
    {
        return (array) json_decode($answer->content, true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return list<string> the column `value` of each line */
    public function values(string $sql): array
    {
        return array_map(
            static fn(Row $row): string => $row->text('value'),
            $this->database->readSide->rows(Statement::of($sql, [])),
        );
    }
}
