<?php

declare(strict_types=1);

namespace Orbel\Domain\Error;

/** The action is right by itself, but the present state forbids it, such as returning a book twice. */
abstract class Conflict extends DomainError {}
