---
name: add-rule
description: "Adds or changes a business rule: a limit, a condition, a refusal, something that can exist only once. Use it when the person says must, cannot, only if, only once, at most, at least, between, until, before, or changes a number."
---

# Add a rule

Read the entity and its tests first. A word keeps the meaning that it already has in the code.

## 1. Where it lives

| The rule | Write it | The API answers |
| --- | --- | --- |
| A number or a length of one field that is sent | On the field of the `Input`: `#[Between(1, 12)]`, `#[Length(1, 200)]`, `#[OneOf('a', 'b')]` | 422 `invalid_input` |
| A form that is the same everywhere, such as a phone number | A class of the domain that extends `ValueObject`, below | 422, its own code |
| It can never be accepted, whatever the state | In the entity: a refusal that extends `Invalid` | 422, its own code |
| The state or the time forbids it | In the entity: a refusal that extends `Conflict` | 409, its own code |
| At most a number among many: three loans per person | The repository also receives `Reads`, and counts with `$this->reads->rows('SELECT COUNT(*) AS total FROM …', $borrowerId)`. The action gives the number to the entity, which refuses with a `Conflict`. Every line that can add one, route, listener or schedule, ends with `->serializable()`: otherwise two requests at once both count two, and both add the third | 409, its own code |
| One only among many: one account per e-mail, one order per locker | A unique key in a migration, and a refusal that extends `Conflict`, below | 409, its own code |

Write a limit in one place. The same number in the field and in the entity will differ one day.

## 2. In the entity

Each refusal has its own name, that begins with the name of the thing. It is a small file, `src/Orders/Domain/Errors/OrderAlreadyShipped.php`:

```php
final class OrderAlreadyShipped extends Conflict
{
    #[Override]
    protected $message = 'The order is already shipped.';
}
```

The entity calls it before it changes anything. The condition says when it is **refused**:

```php
OrderAlreadyShipped::when($this->status === OrderStatus::Shipped);
```

The core makes the code from the name of the class, `order_already_shipped`: programs read it, so a class that is renamed breaks them.

`orbel make rule "The order is already shipped." --domain Orders --code order_already_shipped` writes the refusal and two tests that fail until you fill them. They carry its name, in `tests/Orders/Domain/OrderTest.php`, one on each side of the edge:

```php
public function testOrderAlreadyShippedAccepts(): void
{
    $order = self::order('book');
    $order->cancel();
    self::assertSame(OrderStatus::Cancelled, $order->status);
}

public function testOrderAlreadyShippedRejects(): void
{
    $order = self::order('book');
    $order->ship();
    $this->expectException(OrderAlreadyShipped::class);
    $order->cancel();
}
```

The first test holds the last case that passes. The second holds the first case that does not.

For a time, one second makes the edge: at the deadline, then one second after. Decide which one passes, and tell the person.

A rule with two ends needs a refusal at each end: for "from Tuesday to Saturday, 9 to 17", test Monday, Sunday, 8 and 18.

## 3. In a value

A phone number, an e-mail address, a day or a price is a small class of the domain. The core gives no ready one: each project has its own rule. The rule is in the constructor, so a wrong value cannot exist:

```php
final readonly class PhoneNumber extends ValueObject
{
    public function __construct(public string $value)
    {
        InvalidPhoneNumber::when(preg_match('/\A\+[1-9]\d{7,14}\z/', $value) !== 1);
    }
}
```

With one field, it is a plain value in the JSON and one column. With several, like `Money`, it is an object and one column for each field. To compare two values, compare their fields with `===`. A weight or a rate has a field `Decimal`, see `.agents/kernel.md`. Nobody can guess the form of a phone number: put `#[Example('+33612345678')]` on the field of the `Input`. An e-mail address of the users is already in `src/Users/Domain/UserEmail.php`.

## 4. On a field

The test goes through the API, in `tests/Orders/EntryPoints/OrderRoutesTest.php`: the last good value, then the first bad one, with nothing else changed.

```php
public function testAnOrderHas100LinesAtMost(): void
{
    self::assertSame(201, $this->place('ann', 100)->status);
    self::assertSame(422, $this->place('ann', 101)->status);
}
```

Write one for **each** limit of **each** address, even when another address has the same field. `#[Length(1, 200)]` counts the characters: a text made of spaces passes. When it makes no sense, a value of the domain refuses it, below the title 3.

## 5. One only among many

No entity can see the others, and an action that looks before it saves is wrong: two requests look at the same time. The database holds it, with a key named after the refusal:

```sql
CREATE UNIQUE INDEX locker_already_taken ON pickups ((CASE WHEN collected_at IS NULL THEN locker END));
```

This key counts only the lockers that are still taken: once the order is collected, the formula is empty, and an empty value blocks nobody. `collected_at` is a fact of the business, that the entity keeps anyway: never add a field to the entity for the key. For what is taken for ever, such as an e-mail address, the name of the column is enough: `ON accounts (email)`.

The refusal has its class like the others, in `src/Pickups/Domain/Errors/LockerAlreadyTaken.php`. The core finds it by the name of the key, `locker_already_taken`, and answers 409 with its sentence. Nobody calls it:

```php
final class LockerAlreadyTaken extends Conflict
{
    #[Override]
    protected $message = 'This locker is already taken.';
}
```

The two tests go through the API, because only the database knows:

```php
public function testLockerAlreadyTakenAccepts(): void
{
    $pickup = $this->prepare($this->tom, 'A1')->body['id'];
    $this->api->as($this->tom)->post("/v1/pickups/{$pickup}/collect");

    self::assertSame(201, $this->prepare($this->tom, 'A1')->status);
}

public function testLockerAlreadyTakenRejects(): void
{
    $this->prepare($this->tom, 'A1');

    self::assertSame('locker_already_taken', $this->prepare($this->tom, 'A1')->code);
}
```

## 6. Check

Read the other gestures of the entity: does the rule touch them too? Then `orbel check`: fix the first line that it says, start again, until `check: OK`.

## Traps

- The rule changed? Change its test first and see it fail. A test that still passes was not testing it.
- "Once" needs a memory: a field of the entity, not a guess from the dates.
- A number that comes from a caller always has a largest value.
