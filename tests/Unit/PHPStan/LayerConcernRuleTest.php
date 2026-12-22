<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\Data\Repository;
use Orbel\Data\Storage;
use Orbel\Data\Table;
use Orbel\Database\Database;
use Orbel\Http\Input;
use Orbel\Http\Json;
use Orbel\Http\Resource;
use Orbel\PHPStan\LayerConcernRule;
use Orbel\Routing\Router;
use Orbel\Session\Session;
use Override;
use PDO;
use PDOException;
use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\TestWith;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;

/**
 * Each fixture is in another place of a domain and names the same classes.
 *
 * @extends RuleTestCase<LayerConcernRule>
 */
final class LayerConcernRuleTest extends RuleTestCase
{
    private const string STORAGE = '%s is storage, which only Infrastructure uses, not %s: call it from a class of '
        . 'Infrastructure.';

    private const string HTTP = '%s is HTTP, which %s never uses: answer a client in Interface, call another API in '
        . 'Infrastructure.';

    /** The lines of the fixtures that name the storage. */
    private const array STORED = [30 => Repository::class, 31 => Storage::class, 32 => Table::class]
        + [33 => Database::class, 40 => PDO::class, 41 => PDOException::class];

    /** The lines that name what only a server uses. */
    private const array SERVED = [37 => Resource::class, 43 => ServerRequestInterface::class]
        + [45 => MiddlewareInterface::class];

    /** The line that names the router, which the façade uses too. */
    private const array ROUTED = [38 => Router::class];

    /** The lines that name what a client of another API uses too. */
    private const array SENT = [36 => Json::class, 42 => ResponseInterface::class];

    /** The other lines that name a part of HTTP, which goes down to the repository but not to the model. */
    private const array CARRIED = [35 => Input::class, 39 => Session::class];

    /**
     * @param array<string, array<int, string>> $refused the names refused by their line, for each message
     */
    #[TestWith(['Interface/EveryConcern', 'Interface', [self::STORAGE => self::STORED]])]
    #[TestWith([
        'Application/EveryConcern',
        'Application',
        [self::STORAGE => self::STORED, self::HTTP => self::SERVED + self::SENT + self::ROUTED],
    ])]
    #[TestWith(['Users', 'the façade', [self::STORAGE => self::STORED, self::HTTP => self::SERVED + self::SENT]])]
    #[TestWith(['Infrastructure/EveryConcern', 'Infrastructure', [self::HTTP => self::SERVED + self::ROUTED]])]
    #[TestWith([
        'Domain/EveryConcern',
        'Domain',
        [self::STORAGE => self::STORED, self::HTTP => self::SERVED + self::SENT + self::ROUTED + self::CARRIED],
    ])]
    public function testEachConcernStaysInItsLayer(string $file, string $layer, array $refused): void
    {
        $messages = static fn(string $message): array => self::messages($message, $refused[$message], $layer);
        $expected = array_replace(...array_values(array_map($messages, array_keys($refused))));
        ksort($expected);
        $error = static fn(string $message, int $line): array => [$message, $line];

        $this->analyse([self::fixture('src/Users/' . $file)], array_map($error, $expected, array_keys($expected)));
    }

    public function testATestIsInNoLayerAndIsNoFacade(): void
    {
        $tests = ['tests/Unit/Users/Application/UserServiceTest', 'tests/Unit/Users/UsersTest'];

        $this->analyse(array_map(self::fixture(...), $tests), []);
    }

    #[Override]
    protected function getRule(): Rule
    {
        return new LayerConcernRule();
    }

    /**
     * @param array<int, string> $names by their line
     *
     * @return array<int, string>
     */
    private static function messages(string $message, array $names, string $layer): array
    {
        return array_map(static fn(string $class): string => sprintf($message, $class, $layer), $names);
    }

    private static function fixture(string $file): string
    {
        return sprintf('%s/fixtures/PHPStan/project/%s.php', dirname(__DIR__, 3), $file);
    }
}
