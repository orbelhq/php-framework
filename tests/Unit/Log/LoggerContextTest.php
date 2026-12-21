<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Log;

use Orbel\Log\Logger;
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

    public function testAnErrorIsWrittenWithItsClassInThePlaceholderOrInTheJson(): void
    {
        $logger = new Logger('debug', $this->file);
        $error = new RuntimeException('Disk is full');

        $logger->error('Upload failed: {error}', ['error' => $error]);
        $logger->error('Upload failed', ['error' => $error]);

        self::assertSame(
            [
                ' ERROR Upload failed: RuntimeException: Disk is full',
                ' ERROR Upload failed {"error":"RuntimeException: Disk is full"}',
            ],
            $this->messages(),
        );
    }

    public function testStringableValuesFillTheirPlaceholderAndArraysGoToTheJson(): void
    {
        $logger = new Logger('debug', $this->file);
        $name = new class implements Stringable {
            #[Override]
            public function __toString(): string
            {
                return 'Ada';
            }
        };

        $logger->info(new class implements Stringable {
            #[Override]
            public function __toString(): string
            {
                return 'Hello {name} {tags}';
            }
        }, ['name' => $name, 'tags' => ['a', 'b']]);

        self::assertSame([' INFO Hello Ada {tags} {"tags":["a","b"]}'], $this->messages());
    }

    public function testTheJsonKeepsSlashesAndAccentsAndDropsWhatItCannotWrite(): void
    {
        $logger = new Logger('debug', $this->file);

        $logger->info('Saved', ['path' => '/files/é.txt', 'bad' => "\xB1"]);

        self::assertSame([' INFO Saved {"path":"/files/é.txt","bad":null}'], $this->messages());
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
}
