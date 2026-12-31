<?php

declare(strict_types=1);

namespace Orbel\Tests\Notifications;

use Closure;
use LogicException;
use Orbel\Notifications\Channel;
use Orbel\Notifications\DeclaredChannels;
use Orbel\Tests\NewProject;
use Orbel\Tests\Notifications\Bakery\AlphaPush;
use Orbel\Tests\Notifications\Bakery\AlphaSms;
use Orbel\Tests\Notifications\Bakery\BetaPush;
use Orbel\Tests\Notifications\Bakery\BetaSms;
use Orbel\Tests\Notifications\Bakery\LetterPost;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ChannelTest extends TestCase
{
    public function testNamesTheCompaniesOfAChannel(): void
    {
        $sms = self::declared(static fn(): Channel => Channel::sms(AlphaSms::class, BetaSms::class));
        $letter = self::declared(static fn(): Channel => Channel::add('toLetter', LetterPost::class));

        self::assertSame(['toSms', [AlphaSms::class, BetaSms::class]], [$sms->method, $sms->companies]);
        self::assertSame(['toLetter', [LetterPost::class]], [$letter->method, $letter->companies]);
    }

    /** @param list<class-string> $expected the first company of three messages to the same person */
    #[DataProvider('ways')]
    public function testSharesTheMessages(Closure $choose, array $expected): void
    {
        $channel = self::declared(static fn(): mixed => $choose(Channel::sms(AlphaSms::class, BetaSms::class)));

        $first = array_map(
            static fn(int $turn): string => $channel->balancing->order(static fn(): int => $turn, 'Grace')[0],
            [1, 2, 3],
        );

        self::assertSame($expected, $first);
    }

    /** @return iterable<string, array{Closure(Channel): Channel, list<class-string>}> */
    public static function ways(): iterable
    {
        [$alpha, $beta] = [AlphaSms::class, BetaSms::class];

        yield 'each company in turn' => [static fn(Channel $sms): Channel => $sms, [$alpha, $beta, $alpha]];
        yield 'failover' => [static fn(Channel $sms): Channel => $sms->failover(), [$alpha, $alpha, $alpha]];
        yield 'weights' => [static fn(Channel $sms): Channel => $sms->weights(1, 2), [$beta, $alpha, $beta]];
        yield 'sticky' => [static fn(Channel $sms): Channel => $sms->sticky(), [$beta, $beta, $beta]];
    }

    public function testRefusesTheSameCompanyTwice(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('one is there twice (B38).');

        self::declared(static fn(): Channel => Channel::sms(AlphaSms::class, AlphaSms::class));
    }

    /** With the messages of the other line between them, the shares would not be exact. */
    public function testCountsTheTurnsOfEachPrefixApart(): void
    {
        $groups = [];
        $count = static function (string $group) use (&$groups): int {
            $groups[] = $group;

            return 1;
        };

        self::prefixed('+225')->balancing->order($count, '');
        self::prefixed('+226')->balancing->order($count, '');

        self::assertCount(2, array_unique($groups));
    }

    public function testTakesTheNumbersOfItsPrefixesOnly(): void
    {
        $channel = self::prefixed('+225', '+226');

        self::assertSame(
            [true, true, false, false],
            array_map($channel->hasPrefixOf(...), ['+22501', '+22601', '+22701', '0+225']),
        );
        self::assertFalse($channel->isForEverybody());
    }

    public function testIsForEverybodyWithoutAPrefix(): void
    {
        $channel = self::declared(static fn(): Channel => Channel::sms(AlphaSms::class));

        self::assertTrue($channel->isForEverybody());
    }

    public function testLetsEachDeviceChooseItsPushCompany(): void
    {
        $push = self::declared(static fn(): Channel => Channel::push(AlphaPush::class, BetaPush::class));

        self::assertSame(['toPush', [AlphaPush::class, BetaPush::class]], [$push->method, $push->companies]);
    }

    /** @param Closure(Channel): Channel $choose */
    #[DataProvider('waysToShare')]
    public function testRefusesToShareThePushes(Closure $choose): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('each device says which one is its own (B32).');

        self::declared(static fn(): Channel => $choose(Channel::push(AlphaPush::class, BetaPush::class)));
    }

    /** @return iterable<string, array{Closure(Channel): Channel}> */
    public static function waysToShare(): iterable
    {
        yield 'failover' => [static fn(Channel $push): Channel => $push->failover()];
        yield 'weights' => [static fn(Channel $push): Channel => $push->weights(1, 1)];
        yield 'sticky' => [static fn(Channel $push): Channel => $push->sticky()];
    }

    /** @param list<string> $prefixes */
    #[TestWith([['225']], 'without the plus')]
    #[TestWith([['+0225']], 'a zero first')]
    #[TestWith([['+225', '']], 'an empty one')]
    #[TestWith([['+1234567890123456']], 'longer than a number')]
    public function testRefusesAWrongPrefix(array $prefixes): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("takes the beginning of phone numbers, such as '+225' (B38).");

        self::prefixed(...$prefixes);
    }

    public function testKeepsThePrefixesForTheSms(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('forPrefix() is for the SMS');

        self::declared(static fn(): Channel => Channel::add('toLetter', LetterPost::class)->forPrefix('+225'));
    }

    public function testRefusesACompanyThatDoesNotCarrySms(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('LetterPost does not implement Orbel\Notifications\SmsProvider (B31).');

        $file = '<?php return Orbel\Notifications\Channel::sms(' . LetterPost::class . '::class);';
        $root = NewProject::with('src/Notifications/Infrastructure/Channels.php', $file);

        self::declared(static fn(): mixed => require "{$root}/src/Notifications/Infrastructure/Channels.php");
    }

    #[TestWith(['toSms'], 'one of the core')]
    #[TestWith(['whatsapp'], 'without to')]
    #[TestWith(['tolerate'], 'another word')]
    public function testRefusesTheNameOfAnAddedChannel(string $method): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage("{$method}: Channel::add() names a new method of the notifications");

        self::declared(static fn(): Channel => Channel::add($method, LetterPost::class));
    }

    private static function prefixed(string ...$prefixes): Channel
    {
        return self::declared(static function () use ($prefixes): Channel {
            $channel = Channel::sms(AlphaSms::class, BetaSms::class)->forPrefix(...$prefixes);
            Channel::sms(BetaSms::class);

            return $channel;
        });
    }

    /** @param Closure(): mixed $file */
    private static function declared(Closure $file): Channel
    {
        $channel = null;
        DeclaredChannels::in(static function () use ($file, &$channel): void {
            $channel = $file();
        });
        self::assertInstanceOf(Channel::class, $channel);

        return $channel;
    }
}
