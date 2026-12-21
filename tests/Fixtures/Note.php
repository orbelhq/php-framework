<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures;

use Orbel\Http\Input;

/**
 * A note kept in memory, which the routes of a test read and change.
 */
final class Note
{
    private string $text = 'first';

    /**
     * @return array{text: string}
     */
    public function show(): array
    {
        return ['text' => $this->text];
    }

    /**
     * @return array{text: string}
     */
    public function change(Input $input): array
    {
        $this->text = $input->string('text');

        return $this->show();
    }
}
