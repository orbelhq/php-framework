<?php

declare(strict_types=1);

namespace Orbel\Http\Server\Endpoint;

use Closure;
use Orbel\Application\ActionMethod;
use Orbel\Application\Caller;
use Orbel\Http\Message\Problem;
use Orbel\Http\Webhooks\ReceivedWebhook;
use Orbel\Validation\Faults;
use Orbel\Validation\FieldPath;
use Orbel\Validation\NamedArguments;
use Orbel\Validation\Reader\TypeReader;
use Orbel\Validation\Sender;

/**
 * What the project does for one type of webhook.
 *
 * @internal
 */
final readonly class WebhookAction
{
    /**
     * @param class-string $name
     * @param Closure(mixed...): mixed $action
     */
    private function __construct(public string $name, private NamedArguments $fields, private Closure $action) {}

    /**
     * @param class-string $action
     * @param Closure(class-string): object $build
     */
    public static function of(string $action, Closure $build): self
    {
        $method = ActionMethod::of($action, 'run');

        $fields = NamedArguments::of($method, new TypeReader(sender: Sender::Webhook));

        return new self($action, $fields, $method->on($build($action)));
    }

    /**
     * @return Closure(): mixed the action, ready to run
     * @throws Problem when a field is missing or wrong
     */
    public function receiving(ReceivedWebhook $webhook, Caller $caller): Closure
    {
        $faults = new Faults();
        $path = new FieldPath($faults);
        $data = Sender::Webhook->objectIn($webhook->data);
        $arguments = $data === null ? [] : $this->fields->read($data, $path);

        if ($data === null) {
            $path->in('data')->refuse('wrong_type', 'must be an object');
        }

        if ($faults->all !== []) {
            throw Problem::invalid($faults->all);
        }

        return fn(): mixed => ($this->action)($caller, ...$arguments);
    }
}
