<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

use Orbel\Decimal\Decimal;
use Orbel\Http\Webhooks\WebhookRequest;
use Orbel\Http\Webhooks\WebhookTarget;
use Orbel\Persistence\Reads;
use Orbel\Security\Password;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class ClassEntryTest extends TestCase
{
    #[TestWith([WebhookTarget::class, '- Fields: `string $id`, `string $url`, `int $secretNumber`.'], 'the fields')]
    #[TestWith([Password::class, '- `::hash(string $text): string` Throws `WeakPassword`.'], 'an error')]
    #[TestWith([
        Reads::class,
        '- `->list(class-string<T> $view, literal-string $sql, mixed ...$values): list<T>`',
    ], 'a type that PHP cannot write')]
    #[TestWith([
        Decimal::class,
        '- `->compareTo(self $other): int` Gives below 0, 0 or above 0, as `usort` expects.',
    ], 'what a method gives')]
    public function testShows(string $class, string $line): void
    {
        self::assertContains($line, explode("\n", new ClassEntry($class)->text()));
    }

    public function testHidesWhatOnlyTheCoreCalls(): void
    {
        $text = new ClassEntry(WebhookRequest::class)->text();

        self::assertStringNotContainsString('exactJson', $text);
        self::assertStringNotContainsString('new WebhookRequest', $text);
    }
}
