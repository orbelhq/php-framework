<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\FileNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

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
        'Jobs' => self::INNER,
        'Service' => ['Routes', 'Controller', 'Response', 'Http', 'Module'],
        'Response' => ['Routes', 'Controller', 'Service', 'Params', 'Infrastructure', 'Module', 'Jobs'],
        'Params' => ['Routes', 'Controller', 'Service', 'Response', 'Infrastructure', 'Module', 'Jobs'],
        'Model' => ['Service', 'Params', 'Jobs', ...self::INNER],
        'Domain' => [...self::ENTRY, 'Service', 'Application', 'Infrastructure'],
        'Application' => [...self::ENTRY, 'Infrastructure'],
        'Infrastructure' => self::ENTRY,
        '' => ['Routes', 'Controller', 'Response', 'Http', 'Module'],
    ];

    /** What faces the client, and the module that starts the domain: no layer inside knows it. */
    private const array ENTRY = ['Routes', 'Controller', 'Response', 'Params', 'Http', 'Module', 'Jobs'];

    /** What a job, or a model, never uses: it runs without a request, and the module binds the adapters. */
    private const array INNER = ['Routes', 'Controller', 'Response', 'Http', 'Infrastructure', 'Module'];

    /** The roles that no other domain uses, and no seed. */
    private const array PRIVATE = ['Routes', 'Controller', 'Response', 'Http', 'Infrastructure', 'Module', 'Jobs'];

    /** The roles that what starts the API never uses, but for the list of the routes. */
    private const array STARTED = [
        ...['Routes', 'Controller', 'Params', 'Response', 'Service', 'Jobs'],
        ...['Application', 'Infrastructure'],
    ];

    private const array WITHOUT_HTTP = ['Service', 'Params', 'Model', 'Domain', 'Application', 'Jobs'];

    /** A service still stores a file that a client sent. */
    private const string HTTP = '/^(?:Orbel\\\\Http\\\\|Orbel\\\\Routing\\\\|Nyholm\\\\Psr7\\\\'
        . '|Psr\\\\Http\\\\(?!Message\\\\UploadedFileInterface\z))/i';

    private const string LIST_ONLY = '%s: bootstrap/routes.php lists the routes or the module of each domain, and uses '
        . 'nothing else of it.';

    private const string TECHNICAL = '%s: a middleware of bootstrap/ is technical, it uses no storage, and nothing of '
        . 'a domain but its routes or its module. One of a domain goes in its folder.';

    private const string STARTS = '%s: bootstrap/ and public/ start the API. They use the core and the errors of a '
        . 'domain, and bind a port; the database is only given, as Orbel\Data\Tables or Orbel\Database\Database.';

    private const string INSIDE = '%s is not for this role: routes use the controller, which uses the service, which '
        . 'uses the model. In layers, Http uses Application, which uses Domain; Infrastructure implements their ports.';

    private const string STORED = '%s is storage, which only the service or the Infrastructure of a domain uses.';

    private const string OPENED = '%s opens the storage: a module gives Orbel\Data\Tables, or '
        . 'Orbel\Database\Database, to an adapter.';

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
        $file = substr($scope->getFile(), strlen($this->project) + 1);
        $errors = array_map(self::errors(...), CodePart::in($file, $node->getNodes()));

        return array_merge(...$errors);
    }

    /**
     * An error on the line of each name that the part may not use.
     *
     * @return list<IdentifierRuleError>
     */
    private static function errors(CodePart $part): array
    {
        $errors = [];

        foreach ($part->uses as $use) {
            $refusal = self::refusal($part, $use->name);

            if ($refusal !== '') {
                $errors[] = RuleErrorBuilder::message($refusal)->identifier('orbel.role')->line($use->line)->build();
            }
        }

        return $errors;
    }

    /**
     * Why the part may not use a class or a function, empty when it may.
     */
    private static function refusal(CodePart $part, string $name): string
    {
        $isRoutes = str_starts_with($part->file, 'bootstrap/routes.');

        return match (true) {
            $part->isListed() => self::inList($name, $isRoutes ? self::LIST_ONLY : self::TECHNICAL),
            $part->starts() => self::inStart($name),
            $part->isShared() => '',
            default => self::inDomain($part, $name),
        };
    }

    /**
     * Why `bootstrap/routes.php` or a technical middleware may not use a class.
     */
    private static function inList(string $name, string $reason): string
    {
        $isListed = in_array(Role::of($name)->name ?? '', ['Routes', 'Module', 'Jobs', ''], true);

        return $isListed && !Storage::has($name) ? '' : sprintf($reason, $name);
    }

    /**
     * Why the rest of `bootstrap/`, or `public/`, may not use a class.
     */
    private static function inStart(string $name): string
    {
        $isRefused = in_array(Role::of($name)?->name, self::STARTED, true) || self::isOpened($name);

        return $isRefused ? sprintf(self::STARTS, $name) : '';
    }

    /**
     * Why a class of a role, or a seed, may not use a class.
     */
    private static function inDomain(CodePart $part, string $name): string
    {
        $own = $part->unit->role;
        $used = Role::of($name);

        if ($used === null || $own?->isBeside($used) === false) {
            return self::concern($part, $name);
        }

        return $own?->domain === $used->domain ? self::inside($own, $used, $name) : self::fromElsewhere($used, $name);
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

    private static function concern(CodePart $part, string $name): string
    {
        $isHttp = preg_match(self::HTTP, $name) === 1
            && in_array($part->unit->role?->name, self::WITHOUT_HTTP, true);

        return $isHttp ? sprintf(self::ASKED, $name) : self::stored($part, $name);
    }

    private static function stored(CodePart $part, string $name): string
    {
        return match ($part->reach) {
            Reach::Closed => Storage::has($name) ? sprintf(self::STORED, $name) : '',
            Reach::Hands => self::isOpened($name) ? sprintf(self::OPENED, $name) : '',
            default => '',
        };
    }

    /**
     * Whether the name opens the tables, where the database is only given.
     */
    private static function isOpened(string $name): bool
    {
        return Storage::gives($name) && !Storage::isHandle($name);
    }
}
