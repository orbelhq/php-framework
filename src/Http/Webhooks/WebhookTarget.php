<?php

declare(strict_types=1);

namespace Orbel\Http\Webhooks;

use InvalidArgumentException;

/** Who receives the webhooks of a project. */
final readonly class WebhookTarget
{
    private const int LONGEST_ID = 255;

    /**
     * @param string $id its secret comes from it
     * @param int $secretNumber add one to change its secret: the one before still signs, until the next change
     */
    public function __construct(public string $id, public string $url, public int $secretNumber = 1)
    {
        if ($id === '' || mb_strlen($id) > self::LONGEST_ID || $secretNumber < 1) {
            throw new InvalidArgumentException(
                'A webhook target has an identifier of 1 to 255 characters, and a secret number from 1 (B20).',
            );
        }
    }
}
