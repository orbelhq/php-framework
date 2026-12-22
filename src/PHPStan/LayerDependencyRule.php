<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PhpParser\Node\Stmt\Namespace_;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\Rule;

/**
 * Keeps the layers of a domain in order: `Interface` calls `Application`, which calls `Infrastructure`, and each one
 * may use `Domain`, which uses none of them. The façade gives the use cases to the other modules, never to its own
 * layers. The names alone tell the domain, so that it needs no line in the map of the modules.
 *
 * @implements Rule<Namespace_>
 */
final readonly class LayerDependencyRule implements Rule
{
    /** Each layer, with the layers of its own domain it uses. */
    private const array USES = [
        'Interface' => ['Interface', 'Application', 'Domain'],
        'Application' => ['Application', 'Infrastructure', 'Domain'],
        'Domain' => ['Domain'],
        'Infrastructure' => ['Infrastructure', 'Domain'],
    ];

    /** The layers that the façade, at the root of the domain, uses: `Interface` holds the routes it gives. */
    private const array FACADE_USES = ['Interface', 'Application', 'Domain'];

    #[Override]
    public function getNodeType(): string
    {
        return Namespace_::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $namespace = $node->name . '\\';
        $domain = Layer::isFacade($namespace, $scope->getFile()) ? $namespace : Layer::domain($namespace);

        return ClassNames::errors(
            $node->stmts,
            'orbel.layerDependency',
            static fn(string $class): string => self::crossing($namespace, $domain, $class),
        );
    }

    /**
     * Why the code of a namespace, of a domain or of none, may not use a class of the same domain, empty when it may.
     */
    private static function crossing(string $namespace, string $domain, string $class): string
    {
        $domains = array_diff([$domain, Layer::domain($class)], ['']);
        $holdsBoth = static fn(string $domain): bool => str_starts_with($namespace, $domain)
            && str_starts_with($class, $domain);
        $shared = array_find($domains, $holdsBoth);

        return $shared === null
            ? ''
            : self::inside(self::folder($namespace, $shared), self::folder($class, $shared), $class);
    }

    /**
     * Why a folder of a domain may not use a class of another of its folders, empty when it may.
     */
    private static function inside(string $from, string $to, string $class): string
    {
        return match (true) {
            array_key_exists($from, self::USES) => self::fromLayer($from, $to, $class),
            $from === '' => self::fromFacade($to, $class),
            default => self::fromElsewhere($from, $to, $class),
        };
    }

    /**
     * @param key-of<self::USES> $from
     */
    private static function fromLayer(string $from, string $to, string $class): string
    {
        $uses = implode(', ', self::USES[$from]);
        $place = $to === '' ? 'the façade, made for the other modules' : $to;
        $message = '%s is in %s, which %s never uses: it uses only %s of its domain.';

        return in_array($to, self::USES[$from], true) ? '' : sprintf($message, $class, $place, $from, $uses);
    }

    private static function fromFacade(string $to, string $class): string
    {
        $isRefused = $to !== '' && !in_array($to, self::FACADE_USES, true);
        $message = '%s is in %s, which the façade never uses: call a use case of Application.';

        return $isRefused ? sprintf($message, $class, $to) : '';
    }

    private static function fromElsewhere(string $from, string $to, string $class): string
    {
        $message = '%s is in the layer %s, but %s is no layer: move this code into Interface, Application, Domain or '
            . 'Infrastructure.';

        return array_key_exists($to, self::USES) ? sprintf($message, $class, $to, $from) : '';
    }

    /**
     * The folder of a name in its domain, such as `Interface`, or an empty string at the root of the domain.
     */
    private static function folder(string $name, string $domain): string
    {
        $parts = explode('\\', substr($name, strlen($domain)));

        return count($parts) > 1 ? $parts[0] : '';
    }
}
