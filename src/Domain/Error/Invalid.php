<?php

declare(strict_types=1);

namespace Orbel\Domain\Error;

/** The value is wrong by itself, such as a negative weight. */
abstract class Invalid extends DomainError {}
