<?php

declare(strict_types=1);

namespace Orbel\Http\Webhooks;

use Orbel\Http\Message\Problem;
use Orbel\Validation\Fault;

/** A message whose signature is right. */
final readonly class ReceivedWebhook
{
    public string $id;

    /** Empty when the service gives none: no action waits for it. */
    public string $type;

    /**
     * Give what the service wrote: a wrong value is refused.
     *
     * @param mixed $id the number that the service gives to the message, that the core does once
     * @param mixed $data what the action receives, by name
     */
    public function __construct(mixed $id, mixed $type, public mixed $data)
    {
        if (!is_string($id) || $id === '') {
            throw Problem::invalid([new Fault('id', 'required', 'is required, and is a text')]);
        }

        $this->id = $id;
        $this->type = is_string($type) ? $type : '';
    }
}
