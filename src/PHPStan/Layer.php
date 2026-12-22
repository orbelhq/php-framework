<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

/**
 * The layers of a domain, read from a name: `App\Users\Interface\UserController` is in the layer `Interface` of the
 * domain `App\Users`. A test, such as `Tests\Unit\Users\Application\UserServiceTest`, is in none.
 */
final readonly class Layer
{
    /** A domain is under a root, such as `App`: a layer right under the root belongs to no domain. */
    private const string NAME = '/^(?!Tests\\\\)((?:\w+\\\\){2,}?)(Interface|Application|Domain|Infrastructure)\\\\/';

    /**
     * The domain of a name with its last `\`, such as `App\Users\`, or an empty string when the name is in no layer.
     */
    public static function domain(string $name): string
    {
        return preg_match(self::NAME, $name, $match) === 1 ? $match[1] : '';
    }

    /**
     * Whether a file, in a namespace with its last `\`, is the façade of a domain: it stands beside the layers.
     */
    public static function isFacade(string $namespace, string $file): bool
    {
        return self::domain($namespace . 'Application\\') === $namespace && is_dir(dirname($file) . '/Application');
    }

    /**
     * The layer of a name, or an empty string when it is in none.
     */
    public static function of(string $name): string
    {
        return preg_match(self::NAME, $name, $match) === 1 ? $match[2] : '';
    }
}
