<?php

declare(strict_types=1);

return static fn(int $value): string => $value === 1 || $value === 2 || $value === 3 ? 'few' : 'many';
