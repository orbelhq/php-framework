<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\Filesystem\Folders;
use Orbel\PHPStan\DatabaseClasses;
use Orbel\PHPStan\HeldCollector;
use Orbel\PHPStan\PartCollector;
use Orbel\PHPStan\TablesRule;
use Orbel\Tests\Fixtures\RuleClasses;
use Override;
use PHPStan\Analyser\Error;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;

/**
 * Reads the project of `Shop`, whose lines say what the rule refuses there.
 *
 * @extends RuleTestCase<TablesRule>
 */
final class TablesRuleTest extends RuleTestCase
{
    public function testOnlyTheServiceReachesTheTables(): void
    {
        $files = array_map(static fn(string $file): string => self::project() . '/' . $file, self::files());
        $found = array_map(
            static fn(Error $error): string => self::place($error->getFile(), (int) $error->getLine()),
            $this->gatherAnalyserErrors($files),
        );
        $messages = array_combine($found, array_map(
            static fn(Error $error): string => $error->getMessage(),
            $this->gatherAnalyserErrors($files),
        ));
        $wanted = array_merge(...array_map(self::wantedIn(...), $files));
        ksort($messages);
        ksort($wanted);

        self::assertSame(array_keys($wanted), array_keys($messages), print_r($messages, true));
        array_map(self::assertStringContainsString(...), $wanted, $messages);
    }

    /**
     * @return array<string, string> a part of the message, by the place of the line
     */
    private static function wantedIn(string $file): array
    {
        $wanted = [];

        foreach ((array) file($file, FILE_IGNORE_NEW_LINES) as $index => $line) {
            $message = explode('// want: ', (string) $line)[1] ?? '';
            $wanted += $message === '' ? [] : [self::place($file, $index + 1) => $message];
        }

        return $wanted;
    }

    private static function place(string $file, int $line): string
    {
        return sprintf('%s:%03d', substr($file, strlen(self::project()) + 1), $line);
    }

    /**
     * @return list<string>
     */
    private static function files(): array
    {
        return Folders::files(self::project(), ['vendor']);
    }

    /**
     * Settings of its own: PHPStan keeps the classes that it did not find for the tests that share theirs.
     *
     * @return list<string>
     */
    #[Override]
    public static function getAdditionalConfigFiles(): array
    {
        return [dirname(__DIR__, 3) . '/extension.neon'];
    }

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        RuleClasses::load();
        spl_autoload_register(self::load(...));
    }

    /**
     * Shows PHPStan the file of a class of the project, which no autoloader of Composer knows.
     */
    private static function load(string $class): void
    {
        $path = strtr($class, ['App\\' => 'src/', 'Acme\\' => 'vendor/acme/', '\\' => '/']);
        $file = self::project() . '/' . $path . '.phps';

        if (is_file($file)) {
            require $file;
        }
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new TablesRule(self::project());
    }

    #[Override]
    protected function getCollectors(): array
    {
        $databases = new DatabaseClasses(self::createReflectionProvider());

        return [
            new PartCollector(self::project(), $databases),
            new HeldCollector(self::project(), $databases),
        ];
    }

    private static function project(): string
    {
        return dirname(__DIR__, 2) . '/Fixtures/PHPStan/Shop';
    }
}
