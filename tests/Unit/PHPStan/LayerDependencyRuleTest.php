<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\PHPStan\LayerDependencyRule;
use Override;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * Each fixture names its façade and its model on line 18, then a class of every other layer of its domain, one per
 * line, and a class of another domain, which is not for this rule.
 *
 * @extends RuleTestCase<LayerDependencyRule>
 */
final class LayerDependencyRuleTest extends RuleTestCase
{
    private const string USES = '%s is in %s, which %s never uses: it uses only %s of its domain.';

    private const string FACADE = 'the façade, made for the other modules';

    /** The class of each layer that the fixtures name, with its line. */
    private const array NAMED = [
        'Domain' => ['Shop\Users\Domain\User', 18],
        self::FACADE => ['Shop\Users\Users', 18],
        'Application' => ['Shop\Users\Application\UserService', 19],
        'Infrastructure' => ['Shop\Users\Infrastructure\UserRepository', 20],
        'Interface' => ['Shop\Users\Interface\UserResource', 21],
    ];

    /**
     * @param list<string> $refused
     */
    #[TestWith(['Interface', 'Interface, Application, Domain', [self::FACADE, 'Infrastructure']])]
    #[TestWith(['Application', 'Application, Infrastructure, Domain', [self::FACADE, 'Interface']])]
    #[TestWith(['Domain', 'Domain', [self::FACADE, 'Application', 'Infrastructure', 'Interface']])]
    #[TestWith(['Infrastructure', 'Infrastructure, Domain', [self::FACADE, 'Application', 'Interface']])]
    public function testALayerUsesOnlyTheLayersUnderIt(string $layer, string $uses, array $refused): void
    {
        $this->analyseLayer($layer, $refused, static fn(string $class, string $to): string => sprintf(
            self::USES,
            $class,
            $to,
            $layer,
            $uses,
        ));
    }

    public function testTheFacadeGivesTheRoutesAndTheUseCases(): void
    {
        $message = '%s is in %s, which the façade never uses: call a use case of Application.';
        $refused = ['Infrastructure'];

        $this->analyseLayer('Facade', $refused, static fn(string ...$names): string => sprintf($message, ...$names));
    }

    public function testAFolderThatIsNoLayerUsesNone(): void
    {
        $message = '%s is in the layer %s, but Support is no layer: move this code into Interface, Application, '
            . 'Domain or Infrastructure.';
        $refused = ['Domain', 'Application', 'Infrastructure', 'Interface'];

        $this->analyseLayer('Support', $refused, static fn(string ...$names): string => sprintf($message, ...$names));
    }

    public function testALayerUsesNoFolderThatIsNoLayer(): void
    {
        $message = sprintf(self::USES, 'Shop\Users\Support\Slug', 'Support', 'Domain', 'Domain');

        $this->analyse([self::fixture('Elsewhere')], [[$message, 13]]);
    }

    public function testTheFacadeUsesNoFolderThatIsNoLayer(): void
    {
        $message = 'Shop\Users\Queries\ActiveUsers is in Queries, which the façade never uses: call a use case of '
            . 'Application.';

        $this->analyse([self::fixture('../project/src/Users/Reports')], [[$message, 13]]);
    }

    public function testALayerIsUsedWhereverItsNameIsWritten(): void
    {
        $uses = 'Application, Infrastructure, Domain';
        $message = sprintf(self::USES, 'Shop\Users\Interface\UserResource', 'Interface', 'Application', $uses);

        $errors = array_map(static fn(int $line): array => [$message, $line], range(18, 22));

        $this->analyse([self::fixture('Uses')], $errors);
    }

    public function testLayersRightUnderTheRootBelongToNoDomain(): void
    {
        $this->analyse([self::fixture('Global')], []);
    }

    public function testATestIsInNoLayer(): void
    {
        $this->analyse([self::fixture('../project/tests/Unit/Users/Application/UserServiceTest')], []);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new LayerDependencyRule();
    }

    /**
     * @param list<string> $refused
     * @param callable(string, string): string $message the error for a class and its layer
     */
    private function analyseLayer(string $layer, array $refused, callable $message): void
    {
        $error = static fn(string $to): array => [$message(self::NAMED[$to][0], $to), self::NAMED[$to][1]];

        $this->analyse([self::fixture($layer)], array_map($error, $refused));
    }

    private static function fixture(string $name): string
    {
        return sprintf('%s/Fixtures/PHPStan/Layers/%s.phps', dirname(__DIR__, 2), $name);
    }
}
