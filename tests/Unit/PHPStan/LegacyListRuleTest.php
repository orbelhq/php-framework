<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\Legacy;
use Orbel\PHPStan\LegacyCollector;
use Orbel\PHPStan\LegacyListRule;
use Override;
use PHPStan\Testing\RuleTestCase;

/**
 * @extends RuleTestCase<LegacyListRule>
 */
final class LegacyListRuleTest extends RuleTestCase
{
    /** @var list<string> */
    private array $legacy = [];

    public function testAnEntryLeavesTheListOnceItsFunctionAndClosuresMeetTheLimits(): void
    {
        $this->legacy = [
            'Orbel\Fixtures\PHPStan\Measured::atTheLimits',
            'Orbel\Fixtures\PHPStan\Measured::complexity',
            'Orbel\Fixtures\PHPStan\Measured::closureNesting',
            'Orbel\Fixtures\PHPStan\Small::doubled',
            'Orbel\Fixtures\PHPStan\UserManager::getData',
        ];

        $this->analyse(self::fixtureFiles(), [
            ['Orbel\Fixtures\PHPStan\Measured::atTheLimits meets the strict limits: remove it from '
                . 'parameters.orbel.legacy.', 11],
            ['Orbel\Fixtures\PHPStan\Small::doubled meets the strict limits: remove it from parameters.orbel.'
                . 'legacy.', 14],
        ]);
    }

    public function testAnEntryLeavesTheListOnceItsFunctionIsGone(): void
    {
        $this->legacy = [
            'Orbel\Fixtures\PHPStan\Measured::complexity',
            'Orbel\Fixtures\PHPStan\Measured::removed',
            'Orbel\Fixtures\PHPStan\Removed::method',
            'Orbel\Fixtures\PHPStan\removed',
        ];

        $this->analyse(self::fixtureFiles(), [
            ['Orbel\Fixtures\PHPStan\Measured::removed does not exist: remove it from parameters.orbel.legacy.', 1],
            ['Orbel\Fixtures\PHPStan\Removed::method does not exist: remove it from parameters.orbel.legacy.', 1],
            ['Orbel\Fixtures\PHPStan\removed does not exist: remove it from parameters.orbel.legacy.', 1],
        ]);
    }

    #[Override]
    protected function getRule(): LegacyListRule
    {
        return new LegacyListRule(new Legacy($this->legacy), self::createReflectionProvider());
    }

    #[Override]
    protected function getCollectors(): array
    {
        return [new LegacyCollector(new Legacy($this->legacy))];
    }

    /**
     * @return list<string>
     */
    private static function fixtureFiles(): array
    {
        $files = ['/Measured.php', '/Small.php', '/UserManager.php'];

        return array_map(static fn(string $file): string => self::fixtures() . $file, $files);
    }

    private static function fixtures(): string
    {
        return dirname(__DIR__, 3) . '/fixtures/PHPStan';
    }
}
