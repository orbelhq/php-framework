<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\LayerDependencyRule;
use Override;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Each fixture names a class of every layer of its module, one per line from line 19 on.
 *
 * @extends RuleTestCase<LayerDependencyRule>
 */
final class LayerDependencyRuleTest extends RuleTestCase
{
    /** The class of each layer that the fixtures name, with its line. */
    private const array NAMED = [
        'Application' => ['Shop\Users\Application\UserService', 19],
        'Infrastructure' => ['Shop\Users\Infrastructure\UserRepository', 20],
        'Interface' => ['Shop\Users\Interface\UserResource', 21],
    ];

    /**
     * @param list<string> $refused
     */
    #[TestWith(['Interface', ['Infrastructure']])]
    #[TestWith(['Application', ['Interface']])]
    #[TestWith(['Domain', ['Application', 'Infrastructure', 'Interface']])]
    #[TestWith(['Infrastructure', ['Application', 'Interface']])]
    public function testALayerUsesOnlyTheLayersUnderIt(string $layer, array $refused): void
    {
        $error = static fn(string $to): array => [
            sprintf('%s is in %s, which %s never uses: see the layers of a module.', self::NAMED[$to][0], $to, $layer),
            self::NAMED[$to][1],
        ];

        $this->analyse([self::fixture($layer)], array_map($error, $refused));
    }

    public function testTheFacadeUsesEveryLayer(): void
    {
        $this->analyse([self::fixture('Facade')], []);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new LayerDependencyRule(['Shop\Catalog' => [], 'Shop\Users' => ['Shop\Catalog']]);
    }

    private static function fixture(string $name): string
    {
        return sprintf('%s/fixtures/PHPStan/Layers/%s.php', dirname(__DIR__, 3), $name);
    }
}
