<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\PHPStan;

use Orbel\Data\Repository;
use Orbel\Data\Storage;
use Orbel\Data\Table;
use Orbel\Database\Database;
use Orbel\Http\Date;
use Orbel\Http\HttpException;
use Orbel\Http\Input;
use Orbel\Http\Json;
use Orbel\Http\Resource;
use Orbel\PHPStan\LayerConcernRule;
use Orbel\Routing\Router;
use Orbel\Session\Session;
use Orbel\Validation\ValidationException;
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
 * Each fixture is in another place of a domain and names the same classes, the last one an error of `Orbel\Domain`,
 * which every place may throw.
 *
 * @extends RuleTestCase<LayerConcernRule>
 */
final class LayerConcernRuleTest extends RuleTestCase
{
    private const string STORAGE = '%s is storage, which only Infrastructure uses, not %s: call it from a class of '
        . 'Infrastructure.';

    private const string HTTP = '%s is HTTP, which %s never uses: answer a client in Interface, call another API in '
        . 'Infrastructure, take an array or typed values, refuse with an error of Orbel\Domain.';

    /** The lines of the fixtures that name the storage. */
    private const array STORED = [33 => Repository::class, 34 => Storage::class, 35 => Table::class]
        + [36 => Database::class, 43 => PDO::class, 44 => PDOException::class];

    /** The lines that name what only a server uses. */
    private const array SERVED = [38 => Input::class, 40 => Resource::class, 46 => ServerRequestInterface::class]
        + [48 => MiddlewareInterface::class];

    /** The line that names the router, which the façade uses too. */
    private const array ROUTED = [41 => Router::class];

    /** The lines that name the rest of HTTP, which a client of another API may use. */
    private const array SENT = [37 => HttpException::class, 39 => Json::class, 45 => ResponseInterface::class]
        + [49 => Date::class, 50 => ValidationException::class];

    /** The line that names the session, which a use case may open but the model does not know. */
    private const array OPENED = [42 => Session::class];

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
        [self::STORAGE => self::STORED, self::HTTP => self::SERVED + self::SENT + self::ROUTED + self::OPENED],
    ])]
    public function testEachConcernStaysInItsLayer(string $file, string $layer, array $refused): void
    {
        $messages = static fn(string $message): array => self::messages($message, $refused[$message], $layer);
        $expected = array_replace(...array_map($messages, array_keys($refused)));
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
