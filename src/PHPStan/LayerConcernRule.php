<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PhpParser\Node\Stmt\Namespace_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;

/**
 * Keeps each concern in its layer: only `Infrastructure` reads and writes the storage, or calls another API; only
 * `Interface` reads a request of a client and answers it; `Domain` knows neither. A business rule refuses with an
 * error of `Orbel\Domain`, whose `Page` and `Paginated` go from the controller down to the repository, as `Input` does.
 * Every layer may still throw `HttpException`.
 *
 * @implements Rule<Namespace_>
 */
final readonly class LayerConcernRule implements Rule
{
    /** The names of the storage, which a routes file never uses either. */
    public const string STORAGE = 'Orbel\\\\Database\\\\|PDO|mysqli|SQLite3'
        . '|Orbel\\\\Data\\\\(?:Repository|Storage|\w*Table)\z';

    private const string SERVER = 'Psr\\\\Http\\\\(?:Message\\\\ServerRequest|Server\\\\)|Orbel\\\\Http\\\\Resource\z';

    /** What declares the routes of a domain, which its façade gives to `routes/api.php`. */
    private const string ROUTING = 'Orbel\\\\Routing\\\\';

    /** What a client of another API uses too, in `Infrastructure`. An uploaded file goes down to the storage. */
    private const string MESSAGES = 'Psr\\\\Http\\\\Message\\\\(?:Request|Response)|Nyholm\\\\Psr7\\\\Response\z'
        . '|Orbel\\\\Http\\\\Json\z';

    private const string FACADE = 'the façade';

    /** The names that each layer never uses, and why. */
    private const array REFUSED = [
        'Interface' => [self::STORAGE => self::IS_STORAGE],
        'Application' => [self::ROUTING => self::IS_HTTP] + self::USE_CASES,
        self::FACADE => self::USE_CASES,
        'Infrastructure' => [self::SERVER . '|' . self::ROUTING => self::IS_HTTP],
        'Domain' => [
            self::STORAGE => self::IS_STORAGE,
            self::SERVER . '|' . self::MESSAGES
                . '|Orbel\\\\Http\\\\(?!HttpException\z)|Orbel\\\\Session\\\\|' . self::ROUTING
                => self::IS_HTTP,
        ],
    ];

    private const array USE_CASES = [
        self::STORAGE => self::IS_STORAGE,
        self::SERVER . '|' . self::MESSAGES => self::IS_HTTP,
    ];

    private const string IS_STORAGE = '%s is storage, which only Infrastructure uses, not %s: call it from a class of '
        . 'Infrastructure.';

    private const string IS_HTTP = '%s is HTTP, which %s never uses: answer a client in Interface, call another API in '
        . 'Infrastructure.';

    #[Override]
    public function getNodeType(): string
    {
        return Namespace_::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $namespace = $node->name . '\\';
        $layer = Layer::isFacade($namespace, $scope->getFile()) ? self::FACADE : Layer::of($namespace);

        return ClassNames::errors(
            $node->stmts,
            'orbel.layerConcern',
            static fn(string $class): string => self::refusal($layer, $class),
        );
    }

    /**
     * Why a layer may not use a class, empty when it may.
     */
    private static function refusal(string $layer, string $class): string
    {
        $isRefused = static fn(string $message, string $names): bool => preg_match("/^(?:$names)/i", $class) === 1;

        return sprintf(array_find(self::REFUSED[$layer] ?? [], $isRefused) ?? '', $class, $layer);
    }
}
