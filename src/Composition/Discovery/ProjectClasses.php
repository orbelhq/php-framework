<?php

declare(strict_types=1);

namespace Orbel\Composition\Discovery;

use Orbel\Application\View;
use Orbel\Application\ViewFields;
use Orbel\Application\ViewReader;
use Orbel\Domain\AggregateRoot;
use Orbel\Domain\ListOf;
use Orbel\Domain\ValueFields;
use Orbel\Domain\ValueObject;
use Orbel\Http\Webhooks\WebhookTarget;
use Orbel\Persistence\Mapping\Mappings;
use Orbel\Routing\Route;
use Orbel\Security\ApiKeys\ApiKeyView;
use Orbel\Security\Session\SessionView;
use ReflectionAttribute;
use ReflectionClass;
use ReflectionMethod;
use ReflectionParameter;
use ReflectionProperty;

/** @internal */
final class ProjectClasses
{
    private const array OF_THE_CORE = [ApiKeyView::class, SessionView::class, WebhookTarget::class];

    /** @param list<Route> $routes the action of a package shows classes that the project does not name */
    public static function mappingsOf(ProjectFolder $project, array $routes): Mappings
    {
        $actions = array_filter(array_column($routes, 'action'), static fn(?string $action): bool => $action !== null);
        $classes = self::andWhatTheyName([...$project->classes(), ...self::OF_THE_CORE, ...$actions]);
        self::readAtTheStart($classes);

        return new Mappings($classes);
    }

    /**
     * A request finds what the core knows of each class, and reads none (I5).
     *
     * @param list<class-string> $classes
     */
    public static function readAtTheStart(array $classes): void
    {
        ViewFields::readAtTheStart($classes);
        ValueFields::readAtTheStart($classes);
        ViewReader::readAtTheStart($classes);
    }

    /**
     * The classes of a project, with what they name to store or to show, such as a value of a library.
     *
     * @param list<class-string> $classes the ones of the project
     * @return list<class-string>
     */
    public static function andWhatTheyName(array $classes): array
    {
        $new = $classes;

        while ($new !== []) {
            $named = array_merge(...array_map(self::namedBy(...), $new));
            $new = array_values(array_unique(array_diff($named, $classes)));
            array_push($classes, ...$new);
        }

        return $classes;
    }

    /**
     * @param class-string $class
     * @return list<class-string>
     */
    private static function namedBy(string $class): array
    {
        $about = new ReflectionClass($class);
        $places = [...$about->getProperties(), ...$about->getMethods()];

        foreach ($about->getMethods() as $method) {
            array_push($places, ...$method->getParameters());
        }

        return array_merge(...array_map(self::types(...), $places), ...array_map(self::items(...), $places));
    }

    /** @return list<class-string> */
    private static function types(ReflectionMethod|ReflectionParameter|ReflectionProperty $place): array
    {
        $type = $place instanceof ReflectionMethod ? $place->getReturnType() : $place->getType();
        $names = preg_split('/[?|&()]+/', (string) $type, flags: PREG_SPLIT_NO_EMPTY);

        return array_values(array_filter(
            $names === false ? [] : $names,
            static fn(string $name): bool => is_subclass_of($name, View::class)
                || is_subclass_of($name, ValueObject::class)
                || is_subclass_of($name, AggregateRoot::class),
        ));
    }

    /** @return list<class-string> */
    private static function items(ReflectionMethod|ReflectionParameter|ReflectionProperty $place): array
    {
        $lists = $place->getAttributes(ListOf::class);
        $items = array_map(static fn(ReflectionAttribute $list): string => $list->newInstance()->type, $lists);

        return array_values(array_filter($items, class_exists(...)));
    }
}
