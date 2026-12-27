<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Closure;
use Override;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\Rule;

/**
 * Keeps each class of a domain to its role: the controller knows HTTP and calls the service, the service knows the
 * storage, the params and the model know neither. Another domain and the seeds call the service of a domain, with its
 * params, and read its model; `bootstrap/routes.php` and the middlewares of `bootstrap/middleware/` use its routes, or
 * its module, and nothing else.
 *
 * The layers of a rich domain are roles too: `Http` uses `Application`, which uses `Domain`, and only `Infrastructure`
 * knows the storage. Its module, which binds the ports to their adapters, uses them all.
 *
 * @implements Rule<FileNode>
 */
final readonly class RoleRule implements Rule
{
    /** The roles of its own domain that each role never uses. */
    private const array REFUSED = [
        'Routes' => ['Infrastructure', 'Module'],
        'Controller' => ['Routes', 'Infrastructure', 'Module'],
        'Http' => ['Infrastructure', 'Module'],
        'Service' => ['Routes', 'Controller', 'Response', 'Http', 'Module'],
        'Response' => ['Routes', 'Controller', 'Service', 'Params', 'Infrastructure', 'Module'],
        'Params' => ['Routes', 'Controller', 'Service', 'Response', 'Infrastructure', 'Module'],
        'Model' => ['Routes', 'Controller', 'Service', 'Response', 'Params', 'Http', 'Module'],
        'Domain' => [...self::ENTRY, 'Service', 'Application', 'Infrastructure'],
        'Application' => [...self::ENTRY, 'Infrastructure'],
        'Infrastructure' => self::ENTRY,
        '' => ['Routes', 'Controller', 'Response', 'Http', 'Module'],
    ];

    /** What faces the client, and the module that starts the domain: no layer inside knows it. */
    private const array ENTRY = ['Routes', 'Controller', 'Response', 'Params', 'Http', 'Module'];

    /** The roles that no other domain uses, and no seed. */
    private const array PRIVATE = ['Routes', 'Controller', 'Response', 'Http', 'Infrastructure', 'Module'];

    private const array WITHOUT_STORAGE = [
        ...['Routes', 'Controller', 'Http', 'Response', 'Params', 'Model'],
        ...['Domain', 'Application'],
    ];

    private const array WITHOUT_HTTP = ['Service', 'Params', 'Model', 'Domain', 'Application'];

    /** Doctrine is storage too, but for the attributes and the collections that a model has. */
    private const string STORAGE = '/^(?:Orbel\\\\Database\\\\|PDO|mysqli|SQLite3|Orbel\\\\Data\\\\Tables?\z'
        . '|Orbel\\\\Doctrine\\\\|Doctrine\\\\Persistence\\\\'
        . '|Doctrine\\\\ORM\\\\(?!Mapping\\\\)|Doctrine\\\\DBAL\\\\(?!Types\\\\Types\z))/i';

    /** A service still stores a file that a client sent. */
    private const string HTTP = '/^(?:Orbel\\\\Http\\\\|Orbel\\\\Routing\\\\|Nyholm\\\\Psr7\\\\'
        . '|Psr\\\\Http\\\\(?!Message\\\\UploadedFileInterface\z))/i';

    private const string LIST_ONLY = '%s: bootstrap/routes.php lists the routes or the module of each domain, and uses '
        . 'nothing else of it.';

    /** The folder of the namespace `Bootstrap\Middleware`, in any case. */
    private const string MIDDLEWARE = '#^bootstrap/middleware/#i';

    private const string TECHNICAL = '%s: a middleware of bootstrap/ is technical, it uses no storage, and nothing of '
        . 'a domain but its routes or its module. One of a domain goes in its folder.';

    private const string INSIDE = '%s is not for this role: routes use the controller, which uses the service, which '
        . 'uses the model. In layers, Http uses Application, which uses Domain; Infrastructure implements their ports.';

    private const string STORED = '%s is storage, which only the service or the Infrastructure of a domain uses.';

    private const string ASKED = '%s is HTTP, which only the controller or the Http of a domain uses.';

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
            str_starts_with($file, 'bootstrap/routes.') => self::inBootstrap(self::LIST_ONLY),
            preg_match(self::MIDDLEWARE, $file) === 1 => self::inBootstrap(self::TECHNICAL),
            $own !== null, $isSeed => static fn(string $class): string => self::refusal($own, $class),
            default => static fn(): string => '',
        };

        return ClassNames::errors($nodes, 'orbel.role', $refusal);
    }

    /**
     * Why `bootstrap/routes.php` or a technical middleware may not use a class, empty when it may.
     *
     * @return Closure(string): string
     */
    private static function inBootstrap(string $reason): Closure
    {
        return static function (string $class) use ($reason): string {
            $isRefused = !in_array(Role::of($class)->name ?? 'Routes', ['Routes', 'Module', ''], true)
                || preg_match(self::STORAGE, $class) === 1;

            return $isRefused ? sprintf($reason, $class) : '';
        };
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
        return in_array($used->name, self::REFUSED[$own->name] ?? [], true) ? sprintf(self::INSIDE, $class) : '';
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
            $isStorage => sprintf(self::STORED, $class),
            $isHttp => sprintf(self::ASKED, $class),
            default => '',
        };
    }
}
