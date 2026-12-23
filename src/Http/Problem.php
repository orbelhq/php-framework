<?php

declare(strict_types=1);

namespace Orbel\Http;

use InvalidArgumentException;

/**
 * How the API answers an error that names no HTTP, for {@see \Orbel\Foundation\Application::problems()}:
 * `new Problem(409, 'https://example.com/problems/order-closed', 'The order is closed')`.
 */
final readonly class Problem
{
    /**
     * @param string $type the URI that names the problem (RFC 9457 §3.1.1)
     * @param string $title what it is in a few words, the reason phrase of the status by default
     *
     * @throws InvalidArgumentException when the status is no refusal, from 400 to 499
     */
    public function __construct(public int $status, public string $type = '', public string $title = '')
    {
        if ($status < 400 || $status > 499) {
            throw new InvalidArgumentException(
                sprintf('A problem has a status from 400 to 499, not %d: any other error is a fault.', $status),
            );
        }
    }

    /**
     * @return array<string, string> the members that the problem sets
     */
    public function members(): array
    {
        return array_filter(
            ['type' => $this->type, 'title' => $this->title],
            static fn(string $member): bool => $member !== '',
        );
    }
}
