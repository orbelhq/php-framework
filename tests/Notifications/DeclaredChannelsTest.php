<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications;

use Closure;
use LogicException;
use Orbel\Notifications\Channel;
use Orbel\Notifications\DeclaredChannels;
use Orbel\Tests\Notifications\Bakery\AlphaSms;
use Orbel\Tests\Notifications\Bakery\BetaSms;
use Orbel\Tests\Notifications\Bakery\LetterPost;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeclaredChannelsTest extends TestCase
{
    public function testKeepsTheLinesOfEachChannelInTheirOrder(): void
    {
        $channels = DeclaredChannels::in(static function (): void {
            Channel::sms(BetaSms::class)->forPrefix('+225');
            Channel::add('toLetter', LetterPost::class);
            Channel::sms(AlphaSms::class);
        });

        self::assertSame(['toSms', 'toLetter'], array_keys($channels->byMethod));
        self::assertSame(
            [[BetaSms::class], [AlphaSms::class]],
            array_map(static fn(Channel $line): array => $line->companies, $channels->byMethod['toSms'] ?? []),
        );
    }

    /** @param Closure(): void $file */
    #[DataProvider('unclearFiles')]
    public function testRefusesUnclearLines(Closure $file, string $sentence): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage($sentence);

        DeclaredChannels::in($file);
    }

    /** @return iterable<string, array{Closure(): void, string}> */
    public static function unclearFiles(): iterable
    {
        yield 'two lines for everybody' => [static function (): void {
            Channel::sms(AlphaSms::class);
            Channel::sms(BetaSms::class);
        }, 'Channels.php: two lines carry toSms.'];
        yield 'two lines of another channel' => [static function (): void {
            Channel::add('toLetter', LetterPost::class);
            Channel::add('toLetter', AlphaSms::class);
        }, 'Put their classes on one line (B31).'];
        yield 'nobody for the other numbers' => [static function (): void {
            Channel::sms(AlphaSms::class)->forPrefix('+225');
        }, 'the last line of toSms has no forPrefix()'];
    }

    public function testRefusesALineOutsideOfTheFile(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('A channel is declared in src/Notifications/Infrastructure/Channels.php.');

        Channel::sms(AlphaSms::class);
    }
}
