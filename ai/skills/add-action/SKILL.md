---
name: add-action
description: "Adds or changes something that a user can do or see on a thing that already exists: cancel an order, list the bookings, correct a name. Use it when the person says that someone can now do or see something, with its address, its access and its tests."
---

# Add an action

Code to follow: [example.md](example.md), "cancel an order", "ship an order", and their tests. It is in this skill, not in the project.

## 1. Before

Read the entity, its tests and the output of `orbel routes`. Then answer, from the words of the person:

- Who? The owner, a role, everybody signed in, or everybody. Not said: the owner only.
- From which states? For each state that exists, yes or no.
- Which limits, and what can exist only once? See the skill `add-rule`.
- "The same rules as …" means the same code: one private method of the entity, called by both gestures. Only the numbers differ.

## 2. Write

`orbel make action CancelOrder --domain Orders` or `orbel make query listLateOrders --domain Orders` writes the files, the address and empty tests. Fill them.

**It changes something**: a method of the entity named after the gesture, `cancel`. It refuses first, one line per refusal, then changes the state. The action does three things: find, ask the entity, save. It never decides.

| Who | The action finds with | The route |
| --- | --- | --- |
| The owner | `$this->orders->get($orderId, new CustomerId($caller->id))` | nothing to add: signed in |
| A role, on the things of others | `$this->orders->getAny($orderId)` | `->guard(TeamOnly::class)` |
| Everybody | what the case needs | `->public()` |

`getAny` without `->guard(…)` opens the things of everybody. Never write one without the other.

A guard is a small class of the project, in `Application/`, that answers yes or no: `TeamOnly` and `AdminOnly` are in `src/Users/Application/`. Look for the one that fits before you write another. Its name says who passes, then `Only`.

- It receives the caller, and nothing else. "Only the customer of this order" is not a guard: the repository finds the order with its customer.
- A right that only makes sense in one domain has its guard there: `ProductEditorOnly`, in `src/Products/Application/`.
- No folder has a guard? The project has no people yet: `orbel add auth` writes `src/Users/`.
- Background work and `orbel run` pass no guard.

**It only reads**: a method of `OrderQueries`, its SQL in `SqlOrderQueries`, a view. No entity, no other class. Each read receives `Caller $caller` first, even when it does not use it.

- One thing: `$this->reads->get(OrderView::class, 'FROM orders WHERE id = ? AND customer_id = ?', $orderId, $caller->id)`.
- A list is a page: `$this->reads->page($page)->of(OrderView::class, 'FROM orders WHERE customer_id = ? [AND status = ?]', $caller->id, $input->status)`. The part between brackets goes away when its value is null. It always receives `PageRequest $page`, alone or in its `Input`, its method has `#[ListOf(OrderView::class)]`, and its view always has the `$id` of the line: the next page starts after it.
- A column with another name, or counted, is named in the text, which then begins with `SELECT` and names every column of the view: `SELECT l.id, l.title, (SELECT COUNT(*) FROM bookings b WHERE b.lesson_id = l.id) AS taken_seats FROM lessons l`.
- The last created comes first. For another order, end with `ORDER BY starts_at`: one column only, never empty, and the core sorts equal values by `id`. The clock of a test does not move alone: to test an order of time, sort by the column of that time and write `$api->advanceClock('1 minute');` between two things. When the text joins several tables, it is a name of the `SELECT` without its table: `ORDER BY starts_at`, not `ORDER BY l.starts_at`. An amount is `ORDER BY total_amount`: only the number is compared, not the currency.
- The team sees the things of all: another method, another address, `->guard(TeamOnly::class)`.

**It needs another domain**, such as the products of an order:

- To show it: its table is joined in the SQL of your queries. Always a `LEFT JOIN`, never a `JOIN`, so that the line stays when the other thing is gone.
- To decide with it: an interface `ProductGateway` in `Application/`, and `SqlProductGateway` in `Infrastructure/`, that reads the table of the other: `$this->reads->list(OrderedProduct::class, 'FROM products WHERE id IN (?)', $ids)`. It gives a small value of your own domain, `OrderedProduct`, found with your own `ProductId`. See the end of [example.md](example.md). The action asks first, and gives the answer to the entity, which decides. Keep a copy of what must not move afterwards, such as the price that was paid.
- When others read a domain, it can publish a view in a migration, with only the columns that it agrees to show: `CREATE VIEW product_catalog AS SELECT id, name, price_amount, price_currency FROM products;`. The others read `product_catalog` in the place of `products`, and the domain can change its table without breaking them. A view reads only the tables of its own domain, and nobody writes through it. It is an advice: propose it, do not impose it.
- It must still be true at the end, like the last one in stock: the answer can be old. The owner decides, by event: the skill `add-reaction`.

**What it receives**: `run(Caller $caller, OrderId $orderId, CancelOrderInput $input)`. Leave out what it does not need. An `Input` only has public fields:

| Field | Means |
| --- | --- |
| `public string $name;` | required |
| `public int $guests = 1;` | 1 when it is left out |
| `public ?string $note = null;` | can be left out; in a `PATCH`, left out means unchanged |
| `#[ListOf(WantedLine::class)] public array $lines;` with `/** @var list<WantedLine> */` | a list, always of a class |
| `string`, `int`, `bool`, `Decimal` for a weight or a rate, a value of your domain like `Money` or `PhoneNumber`, an identifier, `#[File(types: ['image/png'])] public UploadedFile $photo;` for a file, after `orbel add files`, an enum, `DateTimeImmutable` | the types that exist |

**The address**: the skill `design-endpoint`.

**A new column** is a new file in `migrations/`. Never change an old file. The lines that exist need a value: `ALTER TABLE orders ADD COLUMN priority VARCHAR(20) NOT NULL DEFAULT 'normal'`, or a nullable column. One change per file.

## 3. Test

In `tests/Orders/Domain/OrderTest.php`, the refusals: see `add-rule`. In `tests/Orders/EntryPoints/OrderRoutesTest.php`, only what the entity cannot prove: the limits of the fields, the unique keys, and the access of **each** address that you add:

| Access | The test |
| --- | --- |
| The owner only | another user gets 404, the owner succeeds |
| A role | a signed-in user whom the guard refuses gets 403, somebody with the role succeeds |
| Public | `$this->api->get(…)`, without `as`, succeeds |
| A list | another user gets an empty list |
| A list with its own order | three things, created in this order: the middle one, the first, the last. With two, a forgotten `ORDER BY` can pass by chance: the core already gives the last created first |

One test per address: a test on `ship` says nothing about `refund`. Ask the refused one first, then the good one on the same thing: it proves that only the access refused.

Do not test a refusal of the entity a second time through the API: its two tests are enough.

## 4. Check

`orbel check`. Fix the first line that it says, start again, until `check: OK`. Then the skill `review`.

## Traps

- A new state touches every gesture that exists: read them all again, one by one, and write what each says to it.
- A changed number is often written in several places: the field, the entity, the sentence of the refusal, the tests. Search for the old one.
- A gesture that changes nothing, such as cancelling twice, is accepted and does nothing, unless the person wants a refusal.
- `404` for the thing of somebody else, never `403`: the API does not say that it exists.
