<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PhpParser\Node\Stmt\Namespace_;
use PHPStan\Analyser\Scope;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\Rule;

/**
 * Keeps a domain pure: the code of a namespace that `orbel.pure` lists uses its own namespace and the values of PHP,
 * nothing of Orbel, of a library, of a database or of the network.
 *
 * @implements Rule<Namespace_>
 */
final readonly class PureRule implements Rule
{
    /** The extensions of PHP that compute: the others reach a database, a file or a server. */
    private const array COMPUTING = ['bcmath', 'Core', 'date', 'gmp', 'intl', 'json', 'random', 'SPL'];

    /** The classes of these extensions that read or write files. */
    private const string FILES = '/^(SplFile|SplTemp|\w*DirectoryIterator|FilesystemIterator|GlobIterator)/i';

    /**
     * @param list<string> $pure
     */
    public function __construct(private array $pure, private ReflectionProvider $classes) {}

    #[Override]
    public function getNodeType(): string
    {
        return Namespace_::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $namespace = (string) $node->name;
        $own = array_find($this->pure, static fn(string $pure): bool => self::isIn($namespace, $pure));

        return $own === null ? [] : ClassNames::errors(
            $node->stmts,
            'orbel.pure',
            fn(string $name): string => self::isIn($name, $own) || $this->isValue($name)
                ? ''
                : sprintf('%s is not for %s, which is pure: it uses its own code and the values of PHP.', $name, $own),
        );
    }

    private static function isIn(string $name, string $namespace): bool
    {
        return str_starts_with($name . '\\', $namespace . '\\');
    }

    /**
     * Whether the name is a class of PHP that only computes, or a function or a constant of PHP.
     */
    private function isValue(string $name): bool
    {
        if (!$this->classes->hasClass($name)) {
            return !str_contains($name, '\\');
        }

        $extension = $this->classes->getClass($name)->getNativeReflection()->getExtensionName();

        return in_array($extension, self::COMPUTING, true) && preg_match(self::FILES, $name) !== 1;
    }
}
