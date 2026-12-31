<?php

declare(strict_types=1);

use Orbel\Tests\Composition\Package\Keyring\Keyring;

Keyring::openFor('front');
Keyring::askSecondProof();
