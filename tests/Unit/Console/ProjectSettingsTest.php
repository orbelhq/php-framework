<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Console;

use Orbel\Console\ModuleMap;
use Orbel\Console\ProjectCode;
use Orbel\Console\ProjectSettings;
use Orbel\Tests\Fixtures\CannedRunner;
use PHPUnit\Framework\TestCase;

final class ProjectSettingsTest extends TestCase
{
    public function testAMapWhoseUsesAllLeadSomewhereElseIsRight(): void
    {
        $modules = ['App\Billing' => ['App\Users'], 'App\Orders' => ['App\Billing', 'App\Users'], 'App\Users' => []];

        self::assertSame([], self::bypasses($modules));
    }

    public function testAMapOfModulesWithACycleIsRefused(): void
    {
        $modules = [
            'App\Billing' => ['App\Orders'],
            'App\Orders' => ['App\Users', 'App\Billing'],
            'App\Reports' => ['App\Orders'],
            'App\Users' => [],
        ];

        self::assertSame(
            ['PHPStan settings: orbel.modules has a cycle among App\Billing, App\Orders: remove one of these uses or '
                . 'merge modules'],
            self::bypasses($modules),
        );
    }

    public function testAModuleThatUsesItselfIsACycle(): void
    {
        self::assertSame(
            ['PHPStan settings: orbel.modules has a cycle among App\Users: remove one of these uses or merge modules'],
            self::bypasses(['App\Users' => ['App\Users'], 'App\Orders' => ['App\Users']]),
        );
    }

    public function testAPureNamespaceThatHoldsNoCodeWouldGuardNothing(): void
    {
        $message = 'PHPStan settings: orbel.pure lists %s, which holds no code: write the namespace as its files do';

        self::assertSame(
            [sprintf($message, 'App\Boks'), sprintf($message, '\App\Books')],
            self::bypasses(['App\Books' => []], ['App\Books', 'App\Boks', '\App\Books']),
        );
    }

    public function testAMapThatCannotBeReadIsRefused(): void
    {
        $settings = new ProjectSettings(
            new ModuleMap(new CannedRunner('Could not open input file')),
            new ProjectCode(__DIR__),
        );

        self::assertSame(
            ['PHPStan settings: orbel.modules cannot be read. Could not open input file'],
            $settings->bypasses(),
        );
    }

    /**
     * @param array<string, list<string>> $modules
     * @param list<string> $pure
     *
     * @return list<string>
     */
    private static function bypasses(array $modules, array $pure = []): array
    {
        $runner = CannedRunner::phpstan(['orbel' => ['modules' => $modules, 'pure' => $pure]]);
        $code = new ProjectCode(dirname(__DIR__, 2) . '/Fixtures/Shop');

        return new ProjectSettings(new ModuleMap($runner), $code)->bypasses();
    }
}
