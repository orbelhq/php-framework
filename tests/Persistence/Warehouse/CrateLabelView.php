<?php

declare(strict_types=1);

namespace Orbel\Tests\Persistence\Warehouse;

use Orbel\Application\View;

final readonly class CrateLabelView extends View
{
    public function __construct(public CrateId $id, public Label $label, public ?string $currency) {}
}
