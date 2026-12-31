<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\OpenApi;

use Orbel\Http\Message\Problem;
use Orbel\Http\OpenApi\ProblemSchema;
use Orbel\Validation\Fault;
use PHPUnit\Framework\TestCase;

final class ProblemSchemaTest extends TestCase
{
    public function testHasTheFieldsOfARefusal(): void
    {
        $limits = ['min' => 1, 'max' => 3, 'choices' => ['rent', 'sale']];
        $refusal = Problem::invalid([new Fault('kind', 'wrong_choice', 'must be rent or sale', $limits)]);

        $sent = WrittenJson::read($refusal->response()->content);
        $schema = WrittenJson::of(ProblemSchema::written());

        self::assertSame($sent->namesAt(), $schema->namesAt('properties'));
        self::assertEqualsCanonicalizing(
            $sent->namesAt('errors', 0),
            $schema->namesAt('properties', 'errors', 'items', 'properties'),
        );
    }

    public function testSaysWhatEveryRefusalHas(): void
    {
        $schema = WrittenJson::of(ProblemSchema::written());
        $sent = WrittenJson::read(Problem::internal()->response()->content);

        self::assertSame($sent->namesAt(), $schema->at('required'));
        self::assertSame(['type' => 'integer'], $schema->at('properties', 'status'));
    }
}
