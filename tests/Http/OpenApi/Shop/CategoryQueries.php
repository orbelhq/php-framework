<?php

declare(strict_types=1);

namespace Orbel\Tests\Http\OpenApi\Shop;

use Orbel\Application\Caller;
use Orbel\Tests\Routing\Library\BookId;
use Orbel\Tests\Routing\Library\LoanView;

final readonly class CategoryQueries
{
    public function findCategory(Caller $caller, string $name = 'books'): ?CategoryView
    {
        return $name === $caller->id ? new CategoryView(new Category($name)) : null;
    }

    public function getCategoryOrLoan(Caller $caller, string $name): CategoryView|LoanView
    {
        return $name === 'loan'
            ? new LoanView(new BookId($name), $caller->now)
            : new CategoryView(new Category($name));
    }
}
