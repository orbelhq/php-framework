<?php

declare(strict_types=1);

namespace Orbel\PHPStan;

use Override;
use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Keeps the tables behind the service, by the types of the whole project: {@see RoleRule} reads the names of one file,
 * and sees neither a table that a value gives, nor the class between a controller and the database.
 *
 * @implements Rule<CollectedDataNode>
 */
final readonly class TablesRule implements Rule
{
    public function __construct(private string $project) {}

    #[Override]
    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    #[Override]
    public function processNode(Node $node, Scope $scope): array
    {
        $parts = self::partsOf($node);
        $access = new TableAccess(Leads::among($parts));

        return array_merge(...array_map(fn(CodePart $part): array => $this->errors($part, $access), $parts));
    }

    /**
     * An error on each line that is refused.
     *
     * @return list<IdentifierRuleError>
     */
    private function errors(CodePart $part, TableAccess $access): array
    {
        $errors = [];

        foreach ($part->uses as $use) {
            $refusal = $access->refusal($part, $use);

            if ($refusal !== '') {
                $errors[$use->line] ??= RuleErrorBuilder::message($refusal)->identifier('orbel.role')
                    ->file($this->project . '/' . $part->file)->line($use->line)->build();
            }
        }

        return array_values($errors);
    }

    /**
     * The parts of the project, each with what it names and what it holds.
     *
     * @return list<CodePart>
     */
    private static function partsOf(CollectedDataNode $node): array
    {
        $held = self::heldIn($node);
        $parts = [];

        foreach (array_merge(...array_values($node->get(PartCollector::class))) as $packed) {
            $ofFile = array_map(CodePart::unpacked(...), $packed);
            array_push($parts, ...CodePart::holding($ofFile, $held[$ofFile[0]->file] ?? []));
        }

        return $parts;
    }

    /**
     * The values that the code of each file holds, in the order in which the code gives them: that in which PHPStan
     * reads the code changes with its version.
     *
     * @return array<string, list<CodeUse>>
     */
    private static function heldIn(CollectedDataNode $node): array
    {
        $uses = [];
        $held = array_merge(...array_merge(...array_values($node->get(HeldCollector::class))));
        usort($held, static fn(array $one, array $other): int => $one[5] <=> $other[5]);

        foreach ($held as [$file, $line, $class, $isStorage, $isCalled]) {
            $uses[$file][] = new CodeUse($class, $line, $isStorage, true, $isCalled);
        }

        return $uses;
    }
}
