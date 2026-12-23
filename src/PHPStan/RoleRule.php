<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\Rule;

/**
 * Keeps each class of a domain to its role: the controller knows HTTP and calls the service, the service knows the
 * storage, the params and the model know neither. Another domain and the seeds call the service of a domain, with its
 * params, and read its model; `routes/api.php` lists its routes, and nothing else.
 *
 * @implements Rule<FileNode>
 */
final readonly class RoleRule implements Rule
{
    /** The roles of its own domain that each role never uses. */
    private const array REFUSED = [
        'Routes' => [],
        'Controller' => ['Routes'],
        'Service' => ['Routes', 'Controller', 'Response'],
        'Response' => ['Routes', 'Controller', 'Service', 'Params'],
        'Params' => ['Routes', 'Controller', 'Service', 'Response'],
        'Model' => ['Routes', 'Controller', 'Service', 'Response', 'Params'],
        '' => ['Routes', 'Controller', 'Response'],
    ];

    /** The roles that no other domain uses, and no seed. */
    private const array PRIVATE = ['Routes', 'Controller', 'Response'];

    private const array WITHOUT_STORAGE = ['Routes', 'Controller', 'Response', 'Params', 'Model'];

    private const array WITHOUT_HTTP = ['Service', 'Params', 'Model'];

    private const string STORAGE = '/^(?:Orbel\\\\Database\\\\|PDO|mysqli|SQLite3|Orbel\\\\Data\\\\Tables?\z)/i';

    /** A service still stores a file that a client sent. */
    private const string HTTP = '/^(?:Orbel\\\\Http\\\\|Orbel\\\\Routing\\\\|Nyholm\\\\Psr7\\\\'
        . '|Psr\\\\Http\\\\(?!Message\\\\UploadedFileInterface\z))/i';

    public function __construct(private string $project) {}

    #[Override]
    public function getNodeType(): string
    {
        return FileNode::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $nodes = $node->getNodes();
        $file = substr($scope->getFile(), strlen($this->project) + 1);
        $own = Role::declaredIn($nodes);
        $isSeed = str_starts_with($file, 'database/');
        $refusal = match (true) {
            str_starts_with($file, 'routes/') => self::inRoutes(...),
            $own !== null, $isSeed => static fn(string $class): string => self::refusal($own, $class),
            default => static fn(): string => '',
        };

        return ClassNames::errors($nodes, 'orbel.role', $refusal);
    }

    /**
     * Why `routes/api.php` may not use a class, empty when it may.
     */
    private static function inRoutes(string $class): string
    {
        $isRefused = !in_array(Role::of($class)->name ?? 'Routes', ['Routes', ''], true)
            || preg_match(self::STORAGE, $class) === 1;

        return $isRefused
            ? sprintf('%s: routes/api.php lists the routes of each domain, and uses nothing else of it.', $class)
            : '';
    }

    /**
     * Why a class of a role, or a seed, may not use a class, empty when it may.
     */
    private static function refusal(?Role $own, string $class): string
    {
        $used = Role::of($class);

        if ($used === null || $own?->isBeside($used) === false) {
            return self::concern($own->name ?? '', $class);
        }

        return $own?->domain === $used->domain
            ? self::inside($own, $used, $class)
            : self::fromElsewhere($used, $class);
    }

    private static function inside(Role $own, Role $used, string $class): string
    {
        $message = '%s is not for this role: routes use the controller, which uses the service, which uses the model.';

        return in_array($used->name, self::REFUSED[$own->name] ?? [], true) ? sprintf($message, $class) : '';
    }

    private static function fromElsewhere(Role $used, string $class): string
    {
        return in_array($used->name, self::PRIVATE, true)
            ? sprintf('%s belongs to %s: another domain, or a seed, calls its service.', $class, $used->domain)
            : '';
    }

    private static function concern(string $role, string $class): string
    {
        $isStorage = preg_match(self::STORAGE, $class) === 1 && in_array($role, self::WITHOUT_STORAGE, true);
        $isHttp = preg_match(self::HTTP, $class) === 1 && in_array($role, self::WITHOUT_HTTP, true);

        return match (true) {
            $isStorage => sprintf('%s is storage, which only the service of a domain uses.', $class),
            $isHttp => sprintf('%s is HTTP, which only the controller of a domain uses.', $class),
            default => '',
        };
    }
}
