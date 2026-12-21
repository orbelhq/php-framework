<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Keeps the legacy list exact, so that it only shrinks: an entry leaves it once its function meets the strict limits
 * and names, or once its function no longer exists.
 *
 * @implements Rule<CollectedDataNode>
 */
final readonly class LegacyListRule implements Rule
{
    public function __construct(private Legacy $legacy, private ReflectionProvider $reflection) {}

    #[Override]
    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $collected = $node->get(LegacyCollector::class);
        $found = array_merge(...array_map(self::inFile(...), array_keys($collected), $collected));

        return [...self::strictEntries($found), ...$this->missingEntries()];
    }

    /**
     * @param list<array{string, bool, int}> $found
     *
     * @return list<array{string, bool, int, string}>
     */
    private static function inFile(string $file, array $found): array
    {
        return array_map(static fn(array $function): array => [...$function, $file], $found);
    }

    /**
     * @param list<array{string, bool, int, string}> $found
     *
     * @return list<IdentifierRuleError> an error for each entry whose function and closures meet the strict limits
     */
    private static function strictEntries(array $found): array
    {
        $over = array_column(array_filter($found, static fn(array $function): bool => !$function[1]), 0);
        $meets = static fn(array $function): bool => !in_array($function[0], $over, true);
        $strict = array_values(array_filter($found, $meets));
        $firsts = array_intersect_key($strict, array_unique(array_column($strict, 0)));

        return array_values(array_map(self::strictError(...), $firsts));
    }

    /**
     * @param array{string, bool, int, string} $function
     */
    private static function strictError(array $function): IdentifierRuleError
    {
        $message = '%s meets the strict limits: remove it from parameters.orbel.legacy.';

        return self::error($message, $function[0], $function[3], $function[2]);
    }

    /**
     * @return list<IdentifierRuleError> an error for each entry that names no function
     */
    private function missingEntries(): array
    {
        $missing = array_filter($this->legacy->names(), fn(string $name): bool => !$this->exists($name));
        $message = '%s does not exist: remove it from parameters.orbel.legacy.';
        $error = static fn(string $name): IdentifierRuleError => self::error($message, $name, 'phpstan.neon.dist', 1);

        return array_values(array_map($error, $missing));
    }

    private function exists(string $name): bool
    {
        return str_contains($name, '::')
            ? $this->hasMethod((string) strstr($name, '::', true), substr((string) strrchr($name, ':'), 1))
            : $this->reflection->hasFunction(new Node\Name($name), null);
    }

    private function hasMethod(string $class, string $method): bool
    {
        return $this->reflection->hasClass($class) && $this->reflection->getClass($class)->hasNativeMethod($method);
    }

    private static function error(string $message, string $name, string $file, int $line): IdentifierRuleError
    {
        return RuleErrorBuilder::message(sprintf($message, $name))
            ->file($file)
            ->line($line)
            ->identifier('orbel.legacy')
            ->build();
    }
}
