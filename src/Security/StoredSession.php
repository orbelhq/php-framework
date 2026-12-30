<?php

declare(strict_types=1);

namespace Orbel\Security;

use DateTimeImmutable;
use Orbel\Persistence\Row;

/**
 * A session as Redis keeps it.
 *
 * @internal
 */
final readonly class StoredSession
{
    private const int JSON = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    private const string TIME = 'Y-m-d H:i:s.v';

    private function __construct(
        public string $userId,
        public SessionId $id,
        private string $method,
        private string $deviceName,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $expiresAt,
    ) {}

    public static function opened(Session $session, DateTimeImmutable $now): self
    {
        return new self(
            $session->userId,
            SessionId::new(),
            $session->method,
            $session->deviceName,
            $now,
            $session->expiresAt,
        );
    }

    public static function read(string $json): self
    {
        $kept = new Row((array) json_decode($json, true, flags: JSON_THROW_ON_ERROR));

        return new self(
            $kept->text('userId'),
            new SessionId($kept->text('id')),
            $kept->text('method'),
            $kept->text('deviceName'),
            $kept->time('createdAt'),
            $kept->time('expiresAt'),
        );
    }

    public function json(): string
    {
        return json_encode([
            'userId' => $this->userId,
            'id' => $this->id->value,
            'method' => $this->method,
            'deviceName' => $this->deviceName,
            'createdAt' => $this->createdAt->format(self::TIME),
            'expiresAt' => $this->expiresAt->format(self::TIME),
        ], self::JSON);
    }

    public function view(bool $isCurrent): SessionView
    {
        $deviceName = $this->deviceName === '' ? null : $this->deviceName;

        return new SessionView(
            $this->id,
            $deviceName,
            $this->method,
            $this->createdAt,
            $this->expiresAt,
            $isCurrent,
        );
    }

    /** Its place in a list, as a text to compare: two sessions can open in the same millisecond. */
    public function position(): string
    {
        return "{$this->createdAt->format('Uv')}_{$this->id->value}";
    }
}
