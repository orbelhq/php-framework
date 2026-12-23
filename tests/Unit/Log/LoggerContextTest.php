<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Log;

use Orbel\Log\Logger;
use Orbel\Log\ThrowableContext;
use Orbel\Tests\Fixtures\DeprecatedCalls;
use Override;
use PHPUnit\Framework\TestCase;
use Psr\Log\InvalidArgumentException;
use RuntimeException;
use Stringable;

final class LoggerContextTest extends TestCase
{
    private string $file;

    #[Override]
    protected function setUp(): void
    {
        $this->file = sys_get_temp_dir() . '/orbel-logger-' . bin2hex(random_bytes(4));
    }

    #[Override]
    protected function tearDown(): void
    {
        if (is_file($this->file)) {
            unlink($this->file);
        }
    }

    public function testTheLevelItselfIsKeptAndTheLevelsBelowAreLeftOut(): void
    {
        $logger = new Logger('WARNING', $this->file);

        $logger->notice('Hidden');
        $logger->warning('Shown');
        $logger->log('ERROR', 'Also shown');

        self::assertSame([' WARNING Shown', ' ERROR Also shown'], $this->messages());
    }

    public function testAnUnknownLevelNamesTheLevelsToUse(): void
    {
        $this->expectExceptionObject(new InvalidArgumentException(
            'Unknown log level "verbose": use debug, info, notice, warning, error, critical, alert, emergency.',
        ));

        new Logger('verbose');
    }

    public function testAnErrorIsWrittenInItsPlaceholderAndWithItsDetailsInTheJson(): void
    {
        $logger = new Logger('debug', $this->file);
        $error = new RuntimeException('Disk is full');

        $logger->error('Upload failed: {error}', ['error' => $error]);
        $logger->error('Upload failed', ['error' => $error]);

        $details = json_encode(['error' => ThrowableContext::of($error)], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        self::assertSame(
            [' ERROR Upload failed: RuntimeException: Disk is full ' . $details, ' ERROR Upload failed ' . $details],
            $this->messages(),
        );
    }

    public function testTheLinesOfARequestCarryItsIdUntilItEnds(): void
    {
        $logger = new Logger('debug', $this->file);

        $messages = DeprecatedCalls::of(static function () use ($logger): void {
            $logger->request(['request_id' => 'r1', 'trace_id' => 't1']);
            $logger->info('Saved', ['id' => 3]);
            $logger->request([]);
            $logger->info('Pruned');
        });

        $message = 'Method Orbel\Log\Logger::request() is deprecated since 3.3, removed in 4.0: Orbel gives its ids to '
            . 'the lines of any PSR-3 logger';
        self::assertSame([$message, $message], $messages);
        self::assertSame([' INFO Saved {"id":3,"request_id":"r1","trace_id":"t1"}', ' INFO Pruned'], $this->messages());
    }

    public function testNeitherAPlaceholderNorTheContextTakesTheIdOfTheRequest(): void
    {
        $logger = new Logger('debug', $this->file);

        self::assertCount(1, DeprecatedCalls::of(static fn() => $logger->request(['request_id' => 'r1'])));
        $logger->info('Gone {request_id} {"request_id":"forged"}', ['request_id' => 'forged']);

        self::assertStringEndsWith('{"request_id":"r1"}', $this->messages()[0] ?? '');
        self::assertStringNotContainsString('r1 ', $this->messages()[0] ?? '');
    }

    public function testStringableValuesFillTheirPlaceholderAndArraysGoToTheJson(): void
    {
        $logger = new Logger('debug', $this->file);

        $logger->info(self::text('Hello {name} {tags}'), ['name' => self::text('Ada'), 'tags' => ['a', 'b']]);

        self::assertSame([' INFO Hello Ada {tags} {"tags":["a","b"]}'], $this->messages());
    }

    public function testEachPlaceholderIsReplacedOnceAndAValueIsWrittenAsItIs(): void
    {
        $logger = new Logger('debug', $this->file);

        $logger->info('{first} {second}', ['first' => '{second}', 'second' => 'Ada']);

        self::assertSame([' INFO {second} Ada'], $this->messages());
    }

    public function testTheJsonKeepsSlashesAndAccentsAndDropsWhatItCannotWrite(): void
    {
        $logger = new Logger('debug', $this->file);

        $logger->info('Saved', ['path' => '/files/é.txt', 'bad' => NAN]);

        self::assertSame([' INFO Saved {"path":"/files/é.txt","bad":0}'], $this->messages());
    }

    /**
     * Each line without its date and time.
     *
     * @return list<string>
     */
    private function messages(): array
    {
        $lines = file($this->file, FILE_IGNORE_NEW_LINES);
        self::assertIsArray($lines);

        return array_map(static fn(string $line): string => substr($line, 19), $lines);
    }

    private static function text(string $text): Stringable
    {
        return new readonly class ($text) implements Stringable {
            public function __construct(
                private string $text,
            ) {}

            #[Override]
            public function __toString(): string
            {
                return $this->text;
            }
        };
    }
}
