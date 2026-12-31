<?php

declare(strict_types=1);

namespace Orbel\Composition\Package;

use Orbel\Persistence\Aggregate\Outbox;
use Orbel\Persistence\Source;
use Orbel\Persistence\Transaction\Transaction;
use Orbel\Security\CallerCheck;
use Orbel\Security\Limits\Counter;
use Orbel\Security\SignIn\SecondProofs;

/**
 * What the core lends to a package.
 *
 * @internal
 */
final readonly class Services
{
    /**
     * @param Source $reads for an address that changes nothing
     * @param Counter $counter outside of a transaction: a refused request counts too
     * @param CallerCheck $callers says how the session of a caller was opened
     * @param ?SecondProofs $secondProofs null when the project asks no second proof
     */
    public function __construct(
        public Transaction $transaction,
        public Source $reads,
        public Outbox $outbox,
        public Counter $counter,
        public CallerCheck $callers,
        public ?SecondProofs $secondProofs,
        public ProjectServices $project,
    ) {}
}
