<?php

declare(strict_types=1);

namespace Orbel\Tests\Architecture;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class SkillPageTest extends TestCase
{
    private const array GIVEN_BY_THE_PACKAGE_AUTH = [
        '::emailOtp(', '::smsOtp(', '::pin(', '::passkey(', '::google(', '::apple(', '::mfa(',
        '->exceptAfter(', '->createsAccount(', '->removeAll(',
    ];

    #[DataProvider('pages')]
    public function testShowsTheFilesOfTheShopAsTheyAre(SkillPage $page): void
    {
        self::assertStringEqualsFile(
            $page->file,
            $page->text(),
            'Run `php tests/Architecture/write-ai-texts.php`.',
        );
    }

    #[DataProvider('pages')]
    public function testShowsNoCodeThatTheShopDoesNotRun(SkillPage $page): void
    {
        $shop = SkillPage::shop();
        $notFound = array_filter($page->parts(), static fn(string $part): bool => !str_contains($shop, $part));

        self::assertSame([], array_values($notFound));
    }

    #[DataProvider('pages')]
    public function testNamesOnlyMethodsAndAttributesThatExist(SkillPage $page): void
    {
        $known = SkillPage::shop() . str_replace('Orbel\\Validation\\', '#[', KernelPage::text());
        $isUnknown = static fn(string $name): bool => !str_contains($known, $name);

        self::assertSame([], array_values(
            array_diff(array_filter($page->names(), $isUnknown), self::GIVEN_BY_THE_PACKAGE_AUTH),
        ));
    }

    /** @return array<string, array{SkillPage}> */
    public static function pages(): array
    {
        $pages = [];

        foreach (SkillPage::all() as $page) {
            $pages[$page->name()] = [$page];
        }

        return $pages;
    }
}
