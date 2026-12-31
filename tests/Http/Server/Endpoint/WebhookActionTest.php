<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\Server\Endpoint;

use Orbel\Application\Caller;
use Orbel\Clock\SystemClock;
use Orbel\Decimal\Decimal;
use Orbel\Http\Message\Problem;
use Orbel\Http\Server\Endpoint\WebhookAction;
use Orbel\Http\Webhooks\ReceivedWebhook;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class WebhookActionTest extends TestCase
{
    /** @param array<string, mixed> $data */
    #[TestWith([['kilograms' => '12.50', 'shelf_rank' => 3]], 'names with an underscore')]
    #[TestWith([['kilograms' => '12.50', 'shelfRank' => 3, 'colour' => 'red']], 'a field that nobody reads')]
    public function testReadsTheDataAsTheAnswerOfAService(array $data): void
    {
        self::assertSame(['12.5 on 3'], self::weigh($data));
    }

    /** @param array<string, mixed> $data */
    #[TestWith([['kilograms' => '12.50']], 'missing')]
    #[TestWith([['kilograms' => '12.50', 'shelfRank' => null]], 'null')]
    public function testGivesItsDefaultToAFieldThatHoldsNothing(array $data): void
    {
        self::assertSame(['12.5 on 1'], self::weigh($data));
    }

    /** @param array<string, mixed> $data */
    #[TestWith([[], 'kilograms'], 'missing')]
    #[TestWith([['kilograms' => '1e3'], 'kilograms'], 'an exponent')]
    #[TestWith([['kilograms' => 5, 'shelfRank' => '3'], 'shelfRank'], 'a text')]
    public function testNamesAFieldThatIsWrong(array $data, string $field): void
    {
        try {
            self::weigh($data);
            self::fail('It is read.');
        } catch (Problem $refusal) {
            self::assertSame([$field], $refusal->knownWrongFields());
        }
    }

    /**
     * @param array<mixed> $data
     * @return list<string>
     */
    private static function weigh(array $data): array
    {
        $scale = new class {
            /** @var list<string> */
            public array $weights = [];

            public function run(Caller $caller, Decimal $kilograms, int $shelfRank = 1): void
            {
                $this->weights[] = "{$kilograms->value} on {$shelfRank}";
            }
        };
        $action = WebhookAction::of($scale::class, static fn(): object => $scale);

        $webhook = new ReceivedWebhook('msg_1', 'crate.weighed', $data);
        $action->receiving($webhook, Caller::system(new SystemClock()->now()))();

        return $scale->weights;
    }
}
