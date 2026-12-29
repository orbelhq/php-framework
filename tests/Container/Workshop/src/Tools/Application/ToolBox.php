<?php

declare(strict_types=1);

namespace Workshop\Tools\Application;

use ArrayObject;

final readonly class ToolBox
{
    /** @var ArrayObject<int, string> */
    private ArrayObject $tools;

    public function __construct()
    {
        $this->tools = new ArrayObject();
        $this->tools->append('hammer');
    }
}
