<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Log;

use Orbel\Filesystem\Files;
use Orbel\Log\LogFormat;
use Orbel\Log\Logger;
use Orbel\Log\RequestLogger;
use Orbel\Log\ThrowableContext;
use Orbel\Tests\Fixtures\Api;
use Override;
use PHPUnit\Framework\TestCase;
use Psr\Log\InvalidArgumentException;
use RuntimeException;

final class JsonLineTest extends TestCase
{
    private string $file;

    #[Override]
    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'orbel-json-');
    }

    #[Override]
    protected function tearDown(): void
    {
        unlink($this->file);
    }

    public function testALineIsOneObjectWithItsTimeInUtc(): void
    {
        $before = time();
        $this->logger()->info('User {id} created', ['id' => 3, 'tags' => ['a']]);
        $line = $this->lines()[0] ?? [];

        self::assertSame(['time', 'level', 'message', 'context'], array_keys($line));
        self::assertSame(['info', 'User 3 created'], [$line['level'], $line['message']]);
        self::assertSame(['id' => 3, 'tags' => ['a']], $line['context']);
        self::assertIsString($line['time']);
        self::assertMatchesRegularExpression('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\.\d{3}Z$/', $line['time']);
        self::assertEqualsWithDelta($before, strtotime($line['time']), 2);
    }

    public function testTheIdsOfTheRequestAreBesideTheContext(): void
    {
        $logger = $this->logger();
        RequestLogger::around($logger)->during(
            ['request_id' => 'r1', 'trace_id' => 't1'],
            static fn() => RequestLogger::around($logger)->info('Out'),
        );
        $requests = RequestLogger::around($logger);
        $requests->during(['request_id' => 'r1', 'trace_id' => 't1'], static fn() => $requests->info('In'));
        $lines = $this->lines();

        self::assertSame(['time', 'level', 'message', 'context'], array_keys($lines[0] ?? []));
        self::assertSame(['r1', 't1', []], [
            $lines[1]['request_id'] ?? null,
            $lines[1]['trace_id'] ?? null,
            $lines[1]['context'] ?? null,
        ]);
        self::assertStringEndsWith(',"context":{}}', trim(Files::contents($this->file)));
    }

    public function testNoValueWritesALineOrAFieldOfItsOwn(): void
    {
        $this->logger()->error("a\n{name}\u{2028}\u{202e}", ['name' => "\xff\"}\n{\"level\":\"info"]);

        self::assertSame(1, substr_count(Files::contents($this->file), "\n"));
        self::assertSame(1, preg_match('/^[\x20-\x7e]+$/', trim(Files::contents($this->file))));
        self::assertSame(['error'], array_column($this->lines(), 'level'));
    }

    public function testAnErrorHasItsClassItsPlaceAndItsCalls(): void
    {
        $error = new RuntimeException('Disk is full');
        $this->logger()->error('Failed: {error}', ['error' => $error]);

        self::assertSame('Failed: RuntimeException: Disk is full', $this->lines()[0]['message'] ?? null);
        self::assertSame(['error' => ThrowableContext::of($error)], $this->lines()[0]['context'] ?? null);
    }

    public function testAnUnknownFormatStopsTheStart(): void
    {
        self::assertSame(LogFormat::Json, LogFormat::named('JSON'));
        $this->expectExceptionObject(new InvalidArgumentException('Unknown log format "xml": use text, json.'));

        Api::with(['LOG_FORMAT' => 'xml']);
    }

    private function logger(): Logger
    {
        return new Logger('debug', $this->file, LogFormat::Json);
    }

    /**
     * @return list<array<mixed>>
     */
    private function lines(): array
    {
        $decode = static fn(string $line): array => (array) json_decode($line, true, 512, JSON_THROW_ON_ERROR);

        return array_map($decode, explode("\n", trim(Files::contents($this->file))));
    }
}
