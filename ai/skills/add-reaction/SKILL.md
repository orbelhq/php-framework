---
name: add-reaction
description: "Adds something that happens alone: after an event, after a delay, or on a schedule; also a call to an external service, and webhooks, received or sent. Use it when the person says when, after, every day, automatically, expires, send to, webhook."
---

# Add a reaction

Code to follow: [example.md](example.md), the receipts: written after each order, sent to a service, archived each night. It is in this skill, not in the project.

1. Say in one sentence what starts it: an event, a time, or the message of another service, a webhook.
2. **The event**: the entity records it, in the gesture where it happens, `$this->record(new OrderPlaced($this->id))`. It holds identifiers, and what was true at that moment. Record one only when somebody listens. A field added later has a default value where it is read: events recorded before can still wait.
3. **The reaction** is a normal action: `run(Caller $caller, ReceiptId $receiptId): void`. After the caller, its parameters have the names of the fields of the event. It reads the rest itself, and does nothing when it is no longer true.
4. **One line says when**, in `EntryPoints/`:

| The person says | Write |
| --- | --- |
| When an order is placed | `Listen::to('OrderPlaced', WriteReceipt::class);` in `ReceiptListeners.php` |
| 24 hours later, if it is not paid | the same with `->after('24 hours')`. When it is paid in the meantime, the gesture of the entity changes nothing. A refusal there sets the work aside, as a failure that somebody must look at |
| Every night | `Schedule::daily('03:00', SendReport::class)->timeZone('Europe/Paris');` in `ReceiptSchedules.php` |
| Every night, for each old receipt | `Schedule::daily('03:00', ArchiveReceipt::class)->each(ReceiptQueries::class, 'listOldReceipts');` The query receives only `Caller $caller`, has `#[ListOf(ReceiptId::class)]`, and gives identifiers with `$this->reads->ids(…)` |
| Every 10 minutes, each Monday | `Schedule::every('10 minutes', …)`, `Schedule::cron('0 8 * * 1', …)` |

5. **It calls a service**: an interface `ReceiptGateway` in `Application/`, its class `HttpReceiptGateway` with `Http::post(…)` in `Infrastructure/`, and `->outsideTransaction()` on the line that starts it. Its address is a setting: `$settings->text('RECEIPT_SERVICE_URL')`, a line in `.env.example`, and its value for the tests in `phpunit.xml`. Let a failure go up: the core tries again.
   Two classes for this interface, such as a real service and a simulated one: a line of `src/Receipts/Infrastructure/Bindings.php` says which one serves, `Bind::interface(ReceiptGateway::class)->bySetting('RECEIPT_GATEWAY', ['http' => HttpReceiptGateway::class, 'simulated' => SimulatedReceiptGateway::class]);`. The setting has a line in `.env.example`, and its value for the tests in `phpunit.xml`. Only the chosen class is built, and another word stops the start. Without a choice, `->to(CachedReceiptGateway::class)`: to add something to a class, such as a cache, this one asks for `HttpReceiptGateway` by its name in its constructor.
6. **It writes to a person**: the skill `write-to-person`.
7. **Several domains, one after the other, that can be undone**: an entity holds the state, such as `Purchase`. It records each request, listens to each answer, and has a deadline with `->after('30 minutes')`. To cancel, it records one event, and each domain undoes its part.

## Another service tells us: receive a webhook

`orbel add webhooks` writes the table, once: without it, the start is refused. Then one line per service, in the routes of the domain that changes:

```php
Webhook::receive('/v1/webhooks/payments', 'PAYMENT_WEBHOOK_SECRET')
    ->on('payment.succeeded', RecordPayment::class);
Webhook::receive('/v1/webhooks/bank', 'BANK_WEBHOOK_SECRET')
    ->signedBy(BankSignature::class)
    ->on('transfer.received', RecordPayment::class);
```

- One service, one address, one secret. The line gives the **name** of the setting, never the secret. Add this name to `.env.example`, and a value for the tests to `phpunit.xml`: `whsec_`, then any text in base64.
- The action is a normal one. After the caller, its parameters, or the fields of its `Input`, have the names of the fields of `data` in the message.
- A service can tell the same thing twice in two messages, and somebody can send less than the amount: the entity compares what was paid, and a second time changes nothing.
- `on` names the kind of message, as the service writes it. A kind without a line is accepted, and starts nothing.
- The core checks the signature, answers 401 when it is false, and does each message once. Never write that yourself, and never `->public()`: the signature is the access.

The core knows the common format, Standard Webhooks. A service that signs in its own way, as Stripe does, has a class in `Infrastructure/`, named on the line: `->signedBy(BankSignature::class)`, before `->on(…)`. Read the documentation of the service for the names of the headers and what is signed:

```php
final readonly class BankSignature implements WebhookSignature
{
    #[Override]
    public function verify(WebhookRequest $request, #[SensitiveParameter] string $secret): ?ReceivedWebhook
    {
        $time = $request->header('Bank-Timestamp');
        $expected = hash_hmac('sha256', "{$time}.{$request->body}", $secret);

        if (!$request->isRecent($time) || !hash_equals($expected, $request->header('Bank-Signature'))) {
            return null;
        }

        $message = $request->json();

        return new ReceivedWebhook($message['id'] ?? null, $message['type'] ?? null, $message['data'] ?? null);
    }
}
```

Keep `isRecent`, `hash_equals`, and `$request->body`, the exact bytes that were signed. `null` is a no: the core answers 401.

## We tell another program: send a webhook

`orbel add jobs`, when the project has no background work yet, and the setting `WEBHOOK_SENDING_KEY`, that `orbel start` writes on your machine. It only signs what leaves. In a reaction to an event:

```php
$targets = $this->subscribers->listTargets($caller);
$this->webhooks->send($targets, 'order.placed', ['orderId' => $orderId->value]);
```

`subscribers` is a query of the project, `SubscriberQueries`. It gives a `WebhookTarget` for each one: its identifier and its address. The program needs its secret once, to check what it receives: `$this->webhooks->secretFor($target)`. The message is public: choose its fields, never send the event of the domain as it is. The core signs, tries again, and stops when the program answers 410: listen to `WebhookGone` to close this subscriber.

## Test

In `tests/Receipts/EntryPoints/ReceiptJobsTest.php`, through the API. Nothing leaves: `Http::fake();`, after `new TestProject()`, answers in the place of the service, and `Http::sent()` shows what would have left.

| To test | Write |
| --- | --- |
| After an event | the request, then `$api->runJobs();`, then look at the result |
| After a delay | `$api->advanceClock('23 hours'); $api->runJobs();` changes nothing; one hour more, and it is done |
| On a schedule | `$api->advanceClock('1 day'); $api->runJobs();` does it once its time came |
| A webhook received | `$api->postWebhook('/v1/webhooks/payments', 'payment.succeeded', ['orderId' => $order, …])->status` is 204, signed with the secret of `phpunit.xml`; then look at the result. For a service with `->signedBy(…)`, test the action with `$api->run(…)`: this does not check the signature |
| A service that is stopped | `Http::fake(503);`: the request of the user still succeeds. `runJobs()` gives the error of a reaction that fails |

`orbel check` until `check: OK`. Then the skill `review`.

## Traps

- Never a big `UPDATE` for many things: a query lists the identifiers, and the action changes one, through its entity.
- The list and the entity use the same limit: one method, `Receipt::oldBefore($now)`, for both.
- The core does each work once, tries again, waits longer each time, and sets it aside when fifteen new tries failed, or at once when the business refuses or when the thing does not exist: `orbel jobs` shows them. Never write that yourself.
- `Http` in an action that a route starts is refused: the caller would wait for the service. Record an event. Only when the caller needs the answer of the service, `->outsideTransaction()` on its `POST`.
