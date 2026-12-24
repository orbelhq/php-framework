<?php

declare(strict_types=1);

namespace Orbel\Tests\Fixtures\Lending;

final readonly class LoanController
{
    public function __construct(private FindBorrower $findBorrower) {}

    /**
     * @return array{borrower: string}
     */
    public function show(int $id): array
    {
        return ['borrower' => $this->findBorrower->execute($id)];
    }
}
