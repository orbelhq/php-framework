<?php

declare(strict_types=1);

namespace Orbel\Tests\Unit\Validation;

use DateTimeImmutable;
use Orbel\Validation\Date;
use Orbel\Validation\Email;
use Orbel\Validation\ListOf;
use Orbel\Validation\Lowercase;
use Orbel\Validation\Max;
use Orbel\Validation\Min;
use Orbel\Validation\OneOf;
use Orbel\Validation\Params;
use Orbel\Validation\Url;
use Orbel\Validation\Uuid;

/**
 * A field of each type and of each rule, each of which may be left out.
 */
final class EveryParams extends Params
{
    #[Min(2), Max(3)]
    public string $text = 'ab';

    #[Email, Lowercase]
    public ?string $email = null;

    #[Url]
    public ?string $url = null;

    #[Uuid]
    public ?string $uuid = null;

    #[Date]
    public ?string $day = null;

    #[OneOf('s', 'm')]
    public ?string $size = null;

    #[Min(1), Max(10)]
    public ?int $count = null;

    public ?float $price = null;

    public ?bool $isNew = null;

    public ?DateTimeImmutable $at = null;

    public ?Colour $colour = null;

    /** @var list<int>|null */
    #[ListOf('int'), Max(2)]
    public ?array $ids = null;

    /** @var list<AddressParams>|null */
    #[ListOf(AddressParams::class)]
    public ?array $addresses = null;

    public ?AddressParams $home = null;
}
