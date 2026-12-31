---
name: add-domain
description: "Adds a new business subject with its own folder, table and addresses, such as suppliers, appointments or invoices. Use it when the person talks about a thing that no folder of src/ holds yet, or describes a new API."
---

# Add a domain

Code to follow: [example.md](example.md), the orders of a shop. It is in this skill, not in the project.

## 1. Is it a new domain?

- A thing that exists without the others has its own folder: a supplier, a product.
- What happens to a thing that is already there is a gesture of that thing: use the skill `add-action`. The delivery of an order is seen on the order, so it stays in the orders.
- Two things that cannot do their work without looking at each other share a folder, each with its entity and its repository.

## 2. What is each thing inside it?

| Ask, in this order | It is | Write |
| --- | --- | --- |
| When two of them hold the same data, are they the same thing? | A value: a line of an order, an amount | A class without identifier. To change it, replace it |
| Else, is it always followed with another thing? | An entity inside another: an installment of an invoice | A `readonly class` with its own `Identifier`, in a list of its root |
| Else, does it live alone? | A root: an invoice | A class that extends `AggregateRoot`, with its repository |

For the second case, follow [inner-entity.md](inner-entity.md):

- The root alone finds it, changes it, and holds the rules that look at all of them. It is `readonly`, and its list is `private(set)`: `pay` gives back a changed copy, that only the invoice can keep. An action calls `payInstallment` on the invoice, never `pay` on the installment.
- One repository, the one of the root. No repository for an installment, and no parent class for it.
- Its table is created with the one of the root, and has the name of the root, then of the list: `invoice_installments`, with `id`, `invoice_id` and `position`. It has no column `version`: the one of the invoice protects the whole.
- Its gesture follows its address, `POST /v1/invoices/{invoiceId}/installments/{installmentId}/pay`. The action receives the two identifiers, and needs no input.
- A view shows it with its own type, `InstallmentView`, never the entity.
- When another domain must know, the root records the event.

## 3. List what the person said

Write this list for yourself before any code. Each line becomes one piece of code and its test.

```
States     placed -> shipped, placed -> cancelled
Gestures   place: signed in | cancel: the customer, before it is shipped | ship: the team
Limits     1 to 100 lines, quantity 1 to 100000
One only   none
Not said   can the team cancel? -> no, tell the person
```

What is not said: take the choice that opens the least, and tell the person at the end.

## 4. Write it

1. `orbel make domain Supplier` writes a small domain that already works: an owner, three addresses to create, list and see, a table, a test. Then add the real fields, in this order:

| File | What it holds |
| --- | --- |
| `Domain/Supplier.php` | The state and the gestures. The private constructor names what is stored, one method creates, `create` or a better word of the business, such as `place` |
| `Domain/Errors/Supplier….php` | One refusal per file, see `add-rule` |
| `Domain/SupplierRepository.php` | `get($id, $ownerId)` for the owner. `getAny($id)` only for a route with a guard, on the things of others. The two read the table with `$this->database->get(…)` |
| `Application/CreateSupplierInput.php` | What the caller sends |
| `Application/SupplierView.php` | What the API shows. The owner sees it only if the person wants it |
| `Infrastructure/SqlSupplier….php` | `save('suppliers', $supplier)` to write, `$this->reads->get(…)` to read |
| `migrations/…_create_suppliers.sql` | The table |
| `EntryPoints/SupplierRoutes.php` | The addresses, and who can call them |

2. The core names the columns. The table follows the entity, and each field of the view is a column too:

| In PHP | In the table |
| --- | --- |
| `$placedAt` | `placed_at` |
| `Money $total`, your own value with two fields | `total_amount BIGINT`, `total_currency VARCHAR(3)` |
| an enum, an identifier | `VARCHAR(n)` |
| your own value with one field, `BirthDate $birthDate` | one column, `birth_date`, of the type of that field |
| `DateTimeImmutable` | `TIMESTAMPTZ(3)` |
| `array $lines` with `#[ListOf(OrderLine::class)]`, a class that extends `ValueObject` | a table `order_lines` with `order_id` and `position` |
| a list of identifiers or of values with one field | the same, with one column `value` |

   Always `id VARCHAR(255) PRIMARY KEY` and `version BIGINT NOT NULL`: they belong to the core. Always an index that begins with the owner.
3. One gesture after the other, with the skill `add-action`. Each limit, condition and "only one", with the skill `add-rule`.

## 5. Check

`orbel check`. Fix the first line that it says, start again, until `check: OK`. Then the skill `review`.

## Traps

- A value of your own, a line of an order included, extends `ValueObject`. Otherwise the start refuses it in a view.
- A field that is empty at first is nullable everywhere: `?DateTimeImmutable $shippedAt` in the entity and in the view, and no `NOT NULL` in the table.
- A date that is counted, such as "10 days after the shipping", is stored when the shipping happens. Do not count it from the creation.
- A gesture receives the time, `$caller->now`. The domain never asks for it.
- The class that reads never loads the entity: it goes from the table to the view. It can only ask it for a limit, such as `Receipt::oldBefore($now)`.
