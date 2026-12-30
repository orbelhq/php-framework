<?php

declare(strict_types=1);

namespace Orbel\Tests;

use Orbel\Orbel;
use Orbel\Tests\Persistence\TestDatabase;
use Override;
use PHPUnit\Framework\TestCase;

final class OrbelTest extends TestCase
{
    /** @var list<string> */
    private array $before = [];

    #[Override]
    protected function setUp(): void
    {
        $this->before = array_values(array_filter((array) ($_SERVER['argv'] ?? []), is_string(...)));
        putenv('DATABASE_URL=' . TestDatabase::empty('sqlite:')->address);
        putenv('TRUSTED_PROXIES=none');
    }

    #[Override]
    protected function tearDown(): void
    {
        $_SERVER['argv'] = $this->before;
        putenv('DATABASE_URL');
        putenv('TRUSTED_PROXIES');
    }

    public function testStartsTheWordOfTheTerminalWithTheSettingsOfTheEnvironment(): void
    {
        $_SERVER['argv'] = ['console.php', 'migrate'];
        $this->expectOutputRegex('/The tables are up to date\.\n\z/');

        self::assertSame(0, Orbel::command(__DIR__ . '/Witness'));
    }
}
