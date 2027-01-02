# What the core gives

Written from the code of the core: you do not need to open `vendor/`. Search for a word, such as `Password`.
`->` is called on an object, `::` on the class. `T` is the class that you give.

## Application

### `Orbel\Application\Caller`

Use `$now` rather than a clock: all that the action stores then has the same moment.

- Fields: `DateTimeImmutable $now`, `string $id`, `string $address`.

### `Orbel\Application\Page`

- Fields: `list<T> $items`, `?string $nextCursor`.

### `Orbel\Application\PageRequest`

The page that a caller asks for: an input receives it with the field `public PageRequest $page`.

- Fields: `int $limit`, `string $cursor`.

### `Orbel\Application\UnitOfWork`, an interface

One short transaction, for an action that calls a service: call it first, then store what it said.

- `->run(Closure(): T $work): T`

### `Orbel\Application\View`, to extend

What an answer shows: only the fields of its constructor, each with all that it holds.

- `::of(AggregateRoot $aggregate): static` Each field takes the public field with the same name, and `$version` takes `version()`.

## Cache

### `Orbel\Cache\Cache`

Keeps for a moment what a query read.

- `->remember(string $name, int $seconds, Closure(): mixed $query): RememberedQuery` Runs the query only when nothing is kept by this name. The name of a private value holds its user. `remember('best-sellers', 60, fn() => …)->list(ProductView::class)`.
- `->forget(string $name): void` Call it in a repository, beside what changes. It is done once the change is stored.

### `Orbel\Cache\CacheStore`, an interface

Another place for the cache: a class of the project, in the infrastructure of the domain that uses the cache.

- `::name(): string` Gives the word of CACHE_STORE that chooses it.
- `->open(): CacheInterface`

### `Orbel\Cache\RememberedQuery`

Gives what the query reads, or what the cache still keeps of it.

- `->get(class-string<T> $view): T`
- `->list(class-string<T> $view): list<T>`
- `->page(class-string<T> $view): Page<T>`

## Composition

### `Orbel\Composition\Bind`

Says which class serves, in `src/<Domain>/Infrastructure/Bindings.php`, when several classes implement an interface.

- `::interface(class-string<I> $contract): self<I>` `Bind::interface(ExchangeRates::class)->to(CachedExchangeRates::class)`: an interface of the same domain.
- `->to(class-string<T> $class): void` Always this class. Its constructor can ask for another one by its name, to add something to it, such as a cache.
- `->bySetting(string $setting, array<string, class-string<T>> $classes): void` The word of a setting chooses: `->bySetting('PAYMENT_GATEWAY', ['stripe' => StripePaymentGateway::class])`. When a class asks for this interface, the project does not start without one of these words. `$classes`: by word.

## Config

### `Orbel\Config\Settings`

The settings of the project, such as the address of a service that it calls.

- `->text(string $name): string` Without it the project does not start.
- `->integer(string $name, ?int $min = null, ?int $max = null): int` Written in digits, both limits accepted.
- `->boolean(string $name): bool` `true` or `false`, and no other word.

## Decimal

### `Orbel\Decimal\Decimal`

An exact number: a float would lose digits.

- `new Decimal(int|string $value)` `$value`: written here, because PHP would cut the decimals of a float to make a native int.
- `::sum(list<self> $numbers): self`
- `->plus(self $other): self`
- `->minus(self $other): self`
- `->times(self $other): self`
- `->dividedBy(self $divisor, int $places, RoundingMode $rounding): self`
- `->remainder(self $divisor): self` It has the sign of the number: what remains of -7 divided by 3 is -1.
- `->power(int $exponent, int $places, RoundingMode $rounding): self`
- `->compareTo(self $other): int` Gives below 0, 0 or above 0, as `usort` expects.
- `->isLessThan(self $other): bool`
- `->isGreaterThan(self $other): bool`
- `->isZero(): bool`
- `->isWhole(): bool`
- `->equals(self $other): bool`
- `->rounded(int $places, RoundingMode $rounding): self`
- `->isNegative(): bool`
- `->negated(): self`
- `->absolute(): self`
- `->split(list<int> $weights, int $places): list<self>` What a division leaves goes to the first parts, one smallest unit each: their sum is the number itself. `$weights`: `[1, 1, 1]` for three equal parts, `[70, 30]` for two unequal ones.
- Fields: `int|string $value`.

### `Orbel\Decimal\InvalidDecimal`, an error

## Domain

### `Orbel\Domain\AggregateRoot`, to extend

What is loaded, changed and stored as one, such as an order with its lines.

- `->version(): int` 0 until it is stored, then one more at each change.
- `->record(object $event): void`
- `->recordedEvents(): list<object>` A method, because a public property would take the name of a field from the aggregates of a project.

### `Orbel\Domain\Error\Conflict`, to extend

The action is right by itself, but the present state forbids it, such as returning a book twice.

- `::when(bool $isRefused): void` Throws this refusal when the condition is true.
- `->errorCode(): string` The code that a caller receives: `OrderAlreadyShipped` is `order_already_shipped`.

### `Orbel\Domain\Error\Invalid`, to extend

The value is wrong by itself, such as a negative weight.

- `::when(bool $isRefused): void` Throws this refusal when the condition is true.
- `->errorCode(): string` The code that a caller receives: `OrderAlreadyShipped` is `order_already_shipped`.

### `Orbel\Domain\Error\Missing`, to extend

What the action needs does not exist, such as an unknown country.

- `::when(bool $isRefused): void` Throws this refusal when the condition is true.
- `->errorCode(): string` The code that a caller receives: `OrderAlreadyShipped` is `order_already_shipped`.

### `Orbel\Domain\FileId`, extends `Identifier`

The name of a stored file. Its content never changes.

### `Orbel\Domain\Identifier`, to extend

- `new Identifier(string $value)`
- `::new(): static` A UUID of version 7: it begins with the time. Two of the same millisecond have no order.
- Fields: `string $value`.

### `Orbel\Domain\ListOf`, an attribute

PHP cannot write what a list holds: `#[ListOf(OrderLine::class)]`.

- `new ListOf(class-string $type)`

### `Orbel\Domain\ValueObject`, to extend

A value without an identity: two with the same fields are the same, such as two amounts of 5 euros.

## Files

### `Orbel\Files\File`, an attribute

What a field accepts: `#[File(types: ['application/pdf'], maxMegabytes: 5)]`, 50 at most.

- `new File(non-empty-list<string> $types, int $maxMegabytes = 10)`

### `Orbel\Files\FileContent`

A whole file: `new FileContent('invoice.pdf', 'application/pdf', $pdf)`.

- `new FileContent(string $name, string $type, string $content)`
- Fields: `string $name`, `string $type`, `string $content`.

### `Orbel\Files\Files`

An action receives it to store a file that it makes, or to remove one.

- `->add(FileContent $file): FileId` The core erases this file, unless the action saves its identifier in an aggregate.
- `->remove(FileId $id): void` The file is erased in the background, once the action succeeded.

### `Orbel\Files\UploadedFile`

A stored file. The core erases it, unless the action saves its identifier in an aggregate.

- Fields: `FileId $id`, `string $name`, `string $type`, `int $size`.

## Http/Client

### `Orbel\Http\Client\Http`

Calls another service. An answer that is not a success is thrown.

- `::fake(int $status = 200, array<mixed>|string $body = '', array<string, string> $headers = []): void` In a test: every call receives this answer, and nothing leaves. `sent()` starts again from zero. `$body`: an array is written in JSON.
- `::sent(): list<HttpRequest>` Gives what left since `fake()`, in order.
- `::get(string $url): HttpResponse`
- `::head(string $url): HttpResponse`
- `::post(string $url, ?array<mixed> $json = null): HttpResponse`
- `::put(string $url, ?array<mixed> $json = null): HttpResponse`
- `::patch(string $url, ?array<mixed> $json = null): HttpResponse`
- `::delete(string $url, ?array<mixed> $json = null): HttpResponse`
- `::withHeaders(array<string, string> $headers): HttpRequest`
- `::withToken(string $token): HttpRequest`
- `::withBasicAuth(string $user, string $password): HttpRequest`
- `::withQuery(array<string, int|string> $query): HttpRequest`
- `::withForm(array<string, int|string> $form): HttpRequest`
- `::withFile(string $field, FileContent $file): HttpRequest` Sent as `multipart/form-data`, with the fields of `withForm()` and the other files.
- `::withBody(string $body, string $contentType): HttpRequest` For a body that is neither JSON nor a form, such as `text/csv`.
- `::withTimeout(string $duration): HttpRequest` `withTimeout('2 minutes')`: only in background work, and never longer than the job.
- `::withMaxMegabytes(int $megabytes): HttpRequest` Only in background work. A larger answer sets the job aside.

### `Orbel\Http\Client\HttpRequest`

Each `with…()` gives another one, so a gateway can write once what comes back at each call.

- `->get(string $url): HttpResponse`
- `->head(string $url): HttpResponse`
- `->post(string $url, ?array<mixed> $json = null): HttpResponse`
- `->put(string $url, ?array<mixed> $json = null): HttpResponse`
- `->patch(string $url, ?array<mixed> $json = null): HttpResponse`
- `->delete(string $url, ?array<mixed> $json = null): HttpResponse`
- `->withHeaders(array<string, string> $headers): HttpRequest`
- `->withToken(string $token): HttpRequest`
- `->withBasicAuth(string $user, string $password): HttpRequest`
- `->withQuery(array<string, int|string> $query): HttpRequest`
- `->withForm(array<string, int|string> $form): HttpRequest`
- `->withFile(string $field, FileContent $file): HttpRequest` Sent as `multipart/form-data`, with the fields of `withForm()` and the other files.
- `->withBody(string $body, string $contentType): HttpRequest` For a body that is neither JSON nor a form, such as `text/csv`.
- `->withTimeout(string $duration): HttpRequest` `withTimeout('2 minutes')`: only in background work, and never longer than the job.
- `->withMaxMegabytes(int $megabytes): HttpRequest` Only in background work. A larger answer sets the job aside.
- `->header(string $name): string`
- Fields: `string $body`, `array $form`, `array $files`, `string $method`, `string $url`.

### `Orbel\Http\Client\HttpResponse`

What another service answered.

- `->header(string $name): string`
- `->json(): array<mixed>` A number with a point is a text, `'12.5'`, that keeps its digits. Throws `ServiceFailed` when the service did not answer an object or a list.
- `->read(class-string<T> $type): T` Checks the answer as an input. A field `$trackingNumber` also reads `tracking_number`. Throws `ServiceFailed` when a field is missing or wrong.
- `->readList(class-string<T> $type): list<T>` Checks each object of a list, as `read()` does for one. Throws `ServiceFailed` when a field is missing or wrong.
- `->file(string $name): FileContent` The whole answer as a file. The project gives the name: the one of the service can be anything.
- Fields: `int $status`, `string $body`.

### `Orbel\Http\Client\RoundRobin`

Shares the calls between several services that do the same thing.

- `::of(S $first, S ...$others): self<S>` `RoundRobin::of($this->first, $this->second)->call(fn(Carrier $carrier) => $carrier->quote($parcel))`: each one has its turn, on all the servers together.
- `->weights(int ...$weights): self<T>` Not the same quantity for each: `->weights(70, 30)`.
- `->failover(): self<T>` Always the first one. The next ones are there for when it does not work.
- `->call(Closure(T): R $use): R` Another service is called when the last call of `$use`, the one that does the work, did nothing for sure. Otherwise the error is thrown, and a job calls the same service again at its next try.

### `Orbel\Http\Client\ServiceFailed`, an error

The service refused, or nobody knows what it did.

- Fields: `?HttpResponse $response`.

### `Orbel\Http\Client\ServiceUnavailable`, an error

The service did nothing, for sure: the same call can be sent again.

- Fields: `?HttpResponse $response`.

## Http/Message

### `Orbel\Http\Message\OutgoingResponse`

- `->withHeader(string $name, string $value): OutgoingResponse`
- Fields: `int $status`, `string $content`, `array<string, string> $headers`, `string $errorCode`, `?Iterator<string> $pieces`.

## Http/Server

### `Orbel\Http\Server\Callers`, an interface

Recognizes who calls in another way than a session, such as a badge: `->accepts(BadgeCallers::class)`.

- `->findUserId(IncomingRequest $request): ?string` Gives null when this request proves nobody.

### `Orbel\Http\Server\IncomingRequest`

What a class of the project sees of a request.

- `->header(string $name): string` Empty when the caller did not send it.
- Fields: `string $route`, `Caller $caller`.

### `Orbel\Http\Server\Middleware`, an interface

Measures, notes, or adds a header around a route: `->middleware(CountDownloads::class)`. A `Guard` refuses.

- `->handle(IncomingRequest $request, Next $next): OutgoingResponse`

### `Orbel\Http\Server\Next`

What a middleware goes on with: the next middleware, the guards, then the action.

- `->handle(IncomingRequest $request): OutgoingResponse` Asked twice, it gives the same answer: the action runs once.

## Http/Webhooks

### `Orbel\Http\Webhooks\ReceivedWebhook`

A message whose signature is right.

- `new ReceivedWebhook(mixed $id, mixed $type, mixed $data)` Give what the service wrote: a wrong value is refused. `$id`: the number that the service gives to the message, that the core does once. `$data`: what the action receives, by name.
- Fields: `mixed $id`, `string $type`, `mixed $data`.

### `Orbel\Http\Webhooks\Webhook`

Receives what another service announces.

- `::receive(string $path, string $secret): Webhook` `$secret`: the name of the setting that holds it, such as `PAYMENT_WEBHOOK_SECRET`.
- `->signedBy(class-string $signature): Webhook` For a service that does not sign as https://www.standardwebhooks.com says.
- `->on(string $type, class-string $action): Webhook` `->on('payment.succeeded', MarkOrderPaid::class)`: the other types are ignored.

### `Orbel\Http\Webhooks\WebhookGone`

An event of the core: this target answered 410, and does not want the webhooks any more.

- Fields: `string $targetId`.

### `Orbel\Http\Webhooks\WebhookRequest`

What arrived, before the core knows who sent it.

- `->header(string $name): string` Empty when the service did not send it.
- `->isRecent(string $time): bool` `$time`: in seconds since 1970: five minutes ago at most, or ahead.
- `->json(): array<mixed>` A number with a point is a text, `'12.5'`, that keeps its digits.
- Fields: `string $body`.

### `Orbel\Http\Webhooks\WebhookSignature`, an interface

How a service signs, when it does not follow Standard Webhooks.

- `->verify(WebhookRequest $request, string $secret): ?ReceivedWebhook` Compare the signature before you read the message. Gives null when the signature is wrong or too old.

### `Orbel\Http\Webhooks\WebhookTarget`

Who receives the webhooks of a project.

- `new WebhookTarget(string $id, string $url, int $secretNumber = 1)` `$id`: its secret comes from it. `$secretNumber`: add one to change its secret: the one before still signs, until the next change.
- Fields: `string $id`, `string $url`, `int $secretNumber`.

### `Orbel\Http\Webhooks\Webhooks`

Tells other programs what happened, in the format of https://www.standardwebhooks.com.

- `->send(list<WebhookTarget> $targets, string $type, array<string, mixed> $data): void` Each target receives it soon after the action, and never when the action is refused. `$data`: what you want to make public.
- `->secretFor(WebhookTarget $target): string` `whsec_…`, that the target needs to check what it receives. Show it to nobody else.

## Jobs

### `Orbel\Jobs\Listen`

- `::to(string $event, class-string $action): Listen` `Listen::to('OrderPlaced', WriteReceipt::class)`: the action runs soon after each event that has this name.
- `->after(string $duration): Listen` `->after('24 hours')`: the action runs later, and does not wait for the events before this one.
- `->within(string $duration): Listen` `->within('1 hour')`: gives up a notification that could not leave in this time after its event.
- `->anyOrder(): Listen` Does not wait for the events before this one. Otherwise, one that fails keeps the next ones waiting.
- `->timeout(string $duration): static` `->timeout('10 minutes')`: 15 minutes at most. Cut a longer work into parts.
- `->concurrency(int $jobs): static` `->concurrency(5)`: five at the same time at most, on all the servers together.
- `->serializable(): static` Two of these jobs never decide on what the other one is changing.
- `->outsideTransaction(): static` For an action that calls a service. It stores with a `UnitOfWork`, and can run twice after a crash.

### `Orbel\Jobs\Schedule`

- `::every(string $duration, class-string $action): Schedule` `Schedule::every('10 minutes', CloseUnpaidOrder::class)`: one minute at least.
- `::daily(string $hour, class-string $action): Schedule` `Schedule::daily('03:00', ArchiveReceipt::class)`, in UTC.
- `::cron(string $fields, class-string $action): Schedule` `Schedule::cron('0 8 * * 1', SendWeeklyReport::class)`: each Monday at 8, in UTC. `$fields`: the minute, the hour, the day, the month and the day of the week.
- `->timeZone(string $name): Schedule` `->timeZone('Europe/Paris')`: the hour is the one of this place.
- `->each(class-string $queries, string $method): Schedule` `->each(ReceiptQueries::class, 'listOldReceipts')`: the action runs once for each identifier that this method lists, 100,000 at most.
- `->concurrency(int $jobs): static` `->each(…)->concurrency(5)`: five items at the same time at most, on all the servers together.
- `->timeout(string $duration): static` `->timeout('10 minutes')`: 15 minutes at most. Cut a longer work into parts.
- `->serializable(): static` Two of these jobs never decide on what the other one is changing.
- `->outsideTransaction(): static` For an action that calls a service. It stores with a `UnitOfWork`, and can run twice after a crash.

## Lock

### `Orbel\Lock\Lock`

Avoids doing the same work twice. It protects no data: `Database::lock()` does.

- `::alone(string $name, string $duration, Closure(): T $work): T` Does the work, unless another program does it: the caller then has to try again later. `$duration`: longer than the work, such as `30 seconds`: the lock ends then, even after a crash.

## Notifications

### `Orbel\Notifications\Channel`

Says which companies carry the messages, in `src/Notifications/Infrastructure/Channels.php`.

- `::email(class-string<EmailProvider> $company, class-string<EmailProvider> ...$others): Channel` `Channel::email(ResendEmail::class)`: this company carries the e-mails, and `EMAIL_URL` has no use.
- `::sms(class-string<SmsProvider> $company, class-string<SmsProvider> ...$others): Channel` `Channel::sms(OrangeSms::class, TwilioSms::class)`: each company has its turn.
- `::push(class-string<PushProvider> $company, class-string<PushProvider> ...$others): Channel` `Channel::push(FirebasePush::class, ApnsPush::class)`: each device says which one is its own.
- `::add(string $method, class-string $company, class-string ...$others): Channel` Another channel: `Channel::add('toWhatsapp', MetaWhatsapp::class)`. This class has a method `send`, that receives what the method `toWhatsapp` of a notification gives.
- `->failover(): Channel` Always the first company. The next ones are there for when it does not work.
- `->weights(int ...$weights): Channel` Not the same quantity for each company: `->weights(70, 30)`.
- `->sticky(): Channel` The same person always has the same company, as long as it works.
- `->forPrefix(string $prefix, string ...$others): Channel` Only the phone numbers that begin so: `->forPrefix('+225', '+226')`. The first line that fits is used.

### `Orbel\Notifications\EmailMessage`

- `new EmailMessage(?string $to, string $subject, string $text, ?string $html = null)` `$to`: the address, or `null` to send nothing. `$html`: the same message as a page, for those who read it so.
- Fields: `?string $to`, `string $subject`, `string $text`, `?string $html`.

### `Orbel\Notifications\EmailProvider`, an interface

A company that carries e-mails, when it is not the SMTP server of `EMAIL_URL`.

- `->send(EmailMessage $email): void` `$email->to` is never null here.

### `Orbel\Notifications\Message`, an interface

What a channel sends. Nothing leaves when `to` is null: no address, or a person who does not want it.

- Fields: `?string $to`.

### `Orbel\Notifications\Notification`, to extend

A message to a person. Each public method is a channel, such as `toSms`: it receives the caller and the fields of the event, and gives the message. It changes nothing and sends nothing.

### `Orbel\Notifications\PushAddress`

A device that receives pushes.

- `new PushAddress(string $deviceId, ?string $provider = null)` `$provider`: such as `apns` for `ApnsPush`, and nothing when the project has one company.
- Fields: `string $deviceId`, `?string $provider`.

### `Orbel\Notifications\PushAddresses`, an interface

The devices of a person. A project that already keeps them writes this class in one of its `Infrastructure/`.

- `->listByUser(string $userId): list<PushAddress>`
- `->forget(PushAddress $address): void` The company does not know this device any more.

### `Orbel\Notifications\PushMessage`

- `new PushMessage(?string $to, string $title, string $text)` `$to`: the `id` of the person in a notification, and one of their devices in a `PushProvider`.
- Fields: `?string $to`, `string $title`, `string $text`.

### `Orbel\Notifications\PushProvider`, an interface

A company that sends pushes. Its class calls it with `Http`, once for each device, and lets the errors through. When the company does not know this device any more, it throws `UnknownDevice`: a 410 already says it.

- `->send(PushMessage $push): void`

### `Orbel\Notifications\SmsMessage`

- `new SmsMessage(?string $to, string $text)` `$to`: the phone number, or `null` to send nothing.
- Fields: `?string $to`, `string $text`.

### `Orbel\Notifications\SmsProvider`, an interface

A company that sends SMS. Its class calls it with `Http`, and lets the errors through. The last call is the one that sends: when the company refuses it, another one takes the message.

- `->send(SmsMessage $sms): void`

### `Orbel\Notifications\UnknownDevice`, an error

The company does not know this device any more, so the core forgets it.

## Observability

### `Orbel\Observability\Log`

The message never changes: the values go in the fields.

- `::debug(string $event, string $message, array<string, bool|float|int|string> $fields = []): void`
- `::info(string $event, string $message, array<string, bool|float|int|string> $fields = []): void`
- `::warn(string $event, string $message, array<string, bool|float|int|string> $fields = []): void`
- `::error(string $event, string $message, array<string, bool|float|int|string> $fields = []): void`

## Persistence

### `Orbel\Persistence\Database`

- `->get(class-string<T> $class, literal-string $sql, mixed ...$values): T` `get(Order::class, 'FROM orders WHERE id = ?', $id)`: the core names the columns, and the others wait. Throws `NotFound`.
- `->save(literal-string $table, AggregateRoot $aggregate, list<string> $searchable = []): void` `save('products', $product, searchable: ['name'])` also fills `name_search`, for `Search::contains()`. `$searchable`: the fields that people search as they type them.
- `->remove(literal-string $table, AggregateRoot $aggregate): void`
- `->lock(string $name): void` Only one action at a time holds this name, until its transaction ends. The others wait 5 seconds at most.

### `Orbel\Persistence\NotFound`, an error

`get()` throws it, and the caller receives a 404: a project does not write its own `OrderNotFound`.

- Fields: `string $thing`.

### `Orbel\Persistence\PageReader`

- `->of(class-string<T> $view, literal-string $sql, mixed ...$values): Page<T>` The text begins with FROM, or with SELECT when it joins several tables. It can end with one column to sort by.

### `Orbel\Persistence\Reads`

- `->get(class-string<T> $view, literal-string $sql, mixed ...$values): T` `get(OrderView::class, 'FROM orders WHERE id = ?', $orderId)`: the core names the columns. Throws `NotFound`.
- `->list(class-string<T> $view, literal-string $sql, mixed ...$values): list<T>`
- `->page(PageRequest $page): PageReader` `page($input->page)->of(OrderView::class, 'FROM orders WHERE customer_id = ?', $input->customerId)`.
- `->ids(class-string<T> $identifier, literal-string $sql, mixed ...$values): list<T>` For `Schedule::…->each(…)`: `ids(ReceiptId::class, 'FROM receipts WHERE archived_at IS NULL')`, the oldest first.
- `->rows(literal-string $sql, mixed ...$values): list<Row>` For what is not a view, such as a sum.

### `Orbel\Persistence\Row`

- `->isEmpty(string $column): bool`
- `->text(string $column): string`
- `->integer(string $column): int`
- `->boolean(string $column): bool` MySQL and SQLite keep true and false as 1 and 0.
- `->time(string $column): DateTimeImmutable`
- `->decimal(string $column): Decimal` For a column that stores a `Decimal`, or for its sum. A count is an `integer()`.

### `Orbel\Persistence\Search`

- `::contains(?string $text): ?string` For the column that `searchable:` fills: `'[AND name_search LIKE ?]', Search::contains($input->name)`.

## Routing

### `Orbel\Routing\Route`

- `::get(string $path, class-string $action, string $actionMethod = 'run'): Route`
- `::file(string $path, class-string $action, string $actionMethod): Route` Sends the file whose `FileId` this method returns.
- `::post(string $path, class-string $action, int $status = 200): Route`
- `::patch(string $path, class-string $action): Route`
- `::delete(string $path, class-string $action): Route`
- `::search(string $path, class-string $action, string $actionMethod): Route` A phone number or a name must not be written in an address, so this read is a POST on `/search`.
- `::globalMiddleware(class-string $middleware): void` Puts a middleware around every route, before the ones of the route. Write them all in the same file.
- `->public(): Route` Anybody can call it, without signing in.
- `->recentLogin(): Route` For what a stolen session must not do: the caller signed in less than 10 minutes ago.
- `->accepts(class-string $program): Route` Not only the signed in users, but also these callers: `->accepts(ApiKeys::class)`, or a class that implements `Callers`.
- `->guard(class-string $guard): Route` Only for the callers that this class allows. With several guards, all must say yes.
- `->middleware(class-string $middleware): Route` `$middleware`: what measures, notes, or adds a header around this route.
- `->limit(string $limit, list<string>|string $per = 'caller'): Route` `->limit('5 per 15 minutes', per: 'phone')`: how often one caller, one `ip` or one field can ask. `$per`: with several names, their values are counted together.
- `->limitSignInAttempts(string $field): Route` `->limitSignInAttempts('email')`: a stranger cannot try many passwords on the user that this field names.
- `->withoutMfa(): Route` For an action that opens a session: its proof is enough, even in a project that asks a second one.
- `->feature(string $name, ?class-string $otherwise = null): Route` Only for the callers for whom this feature is open. For the others, the route does not exist. `$otherwise`: the action that answers them instead.
- `->deprecated(string $since, string $until, string $guide): Route` `->deprecated(since: '2026-01-15', until: '2026-06-30', guide: 'https://example.com/v2')`: the answers say that this address ends. It still answers after this day.
- `->etag(string $field): Route` `->etag('version')`: the header `ETag` repeats this field of the view.
- `->header(string $name, string $field): Route` `->header('X-Shop', 'shop')`: this field of the input comes from the header.
- `->tool(string $description): Route` `->tool('Places an order.')`: an AI can use this route, and chooses it by this sentence.
- `->maxPageSize(int $items): self`
- `->maxBody(string $size): self` `->maxBody('5 MB')`: 50 MB at most.
- `->timeout(string $duration): self` `->timeout('2 minutes')`: 5 minutes at most.
- `->serializable(): self` Two of these writes never decide on what the other one is changing.
- `->repeatableRead(): self` All that this read asks sees the same moment.
- `->fromReplica(): self` The copy of the database is a little late: a thing that was just created can be missing.
- `->outsideTransaction(): self` For an action that calls a service. It stores with a `UnitOfWork`.

## Security

### `Orbel\Security\AccountPart`, an interface

What lets a user in without a session, such as a PIN or a badge. Each one is a class of an infrastructure.

- `->revokeAll(string $userId): void` `$sessions->endAll($userId)` calls it, in the same transaction.

### `Orbel\Security\Crypt`

For a secret that must be read again, such as the key of another service. A password is hashed.

- `::encrypt(string $text): string`
- `::decrypt(string $encrypted): string` Throws `DecryptionFailed`.

### `Orbel\Security\DecryptionFailed`, an error

The value was changed, or its key is no longer in `ENCRYPTION_KEY`.

### `Orbel\Security\Guard`, an interface

Says who can call a route: `->guard(TeamOnly::class)`.

- `->allows(Caller $caller): bool`

### `Orbel\Security\NewSession`, extends `View`

The token is only shown here: the core keeps its hash.

- Fields: `string $token`, `DateTimeImmutable $expiresAt`.

### `Orbel\Security\NextStep`, extends `View`

The first proof is right, and no session is open yet: the user gives the second one.

- Fields: `string $step`, `string $mfaToken`, `DateTimeImmutable $expiresAt`, `bool $needsEnrollmentCode`.

### `Orbel\Security\Password`

It does not know whose password it is.

- `::hash(string $text): string` Throws `WeakPassword`.
- `::verify(string $text, ?string $hash): bool` Without a hash, because nobody has this email for example, it is false after the same time.
- `::generate(): string`

### `Orbel\Security\SessionStart`

Who signs in, on which device, and the password that replaces a temporary one.

- `new SessionStart(string $userId, string $deviceName = '', ?string $newPasswordHash = null)`
- Fields: `string $userId`, `string $deviceName`, `?string $newPasswordHash`.

### `Orbel\Security\Sessions`

- `->start(Caller $caller, SessionStart $start): NewSession|NextStep` Call it once the action knows who this user is. A new password is saved with the session, or not at all. When the project asks a second proof, the session opens after it. Throws `WrongCredentials` when `endAll()` ended the sessions of this user during this request.
- `->endAll(string $userId): void` Such as for a suspended user. The transaction of the action also ends the sessions that open at this moment.
- `->endAllForNewPassword(string $userId): void` Also ends what a thief may have added to come back: a passkey, an account of Google or of Apple (J32).

### `Orbel\Security\UserProvider`, an interface

What the core and the package `auth` ask of the domain of the users. One class of its infrastructure answers. Each method that receives a `$userId` refuses the one of nobody, with an error of the domain.

- `->findByEmail(string $email): ?string` Gives the identifier of the user, null when nobody has this email.
- `->getEmail(string $userId): ?string` Gives null when this user has none.
- `->hasPassword(string $userId): bool`
- `->checkCanSignIn(string $userId): void` Refuses a user who cannot sign in any more, such as a suspended one, with an error of the domain.
- `->changePassword(string $userId, string $passwordHash): void`
- `->changeEmail(string $userId, string $email): void`

### `Orbel\Security\WeakPassword`, an error

### `Orbel\Security\WrongCredentials`, an error

Say the same for an unknown email and for a wrong password.

## Security/ApiKeys

### `Orbel\Security\ApiKeys\ApiKeys`

`->accepts(ApiKeys::class)`: a program calls this route in the name of the user who gave it a key.

- `->revokeAll(string $userId): void` With `endAll()` when a user is suspended: a key does not end with a session.

### `Orbel\Security\ApiKeys\SignedRequests`

`->accepts(SignedRequests::class)`: a program signs each request with a secret that it never sends.

## Testing

### `Orbel\Testing\LogsOnFailure`

Shows the logs of a test only when it fails. `phpunit.xml` names it.

- `new LogsOnFailure()`
- `->bootstrap(Configuration $configuration, Facade $facade, ParameterCollection $parameters): void`
- `->trace(Event $event): void`

### `Orbel\Testing\TestAnswer`

What the API answered to a test.

- Fields: `int $status`, `string $code`, `array<mixed> $body`.

### `Orbel\Testing\TestCaller`

Somebody who calls the API of the project.

- `->get(string $address): TestAnswer`
- `->post(string $address, array<string, mixed> $fields = []): TestAnswer`
- `->patch(string $address, array<string, mixed> $fields): TestAnswer` Sends the version that was read just before, as a client does.
- `->delete(string $address): TestAnswer` Sends the version that was read just before, as a client does.

### `Orbel\Testing\TestProject`

Runs the whole API of a project on an empty database, without a server or a network.

- `new TestProject()`
- `->replace(class-string<T> $contract, T $object): void` Puts an object of the test in the place of a contract of the project.
- `->run(class-string $action, string ...$fields): View|Page<View>|null` Runs an action as the system does, without a route.
- `->as(string $userId): TestCaller` Signs in this person for the request that follows it.
- `->get(string $address): TestAnswer`
- `->post(string $address, array<string, mixed> $fields = []): TestAnswer`
- `->patch(string $address, array<string, mixed> $fields): TestAnswer`
- `->delete(string $address): TestAnswer`
- `->postWebhook(string $address, string $type, array<string, mixed> $data): TestAnswer` Sends a new webhook each time, signed as its service does, with the secret of the tests. `$data`: what the action receives, by name.
- `->sentEmails(): list<EmailMessage>` The e-mails that `runJobs()` sent, the oldest first. The ones of `Channel::email()` are in `Http::sent()`.
- `->advanceClock(string $duration): void` Moves the time of the API, of the database and of the jobs: `advanceClock('24 hours')`.
- `->runJobs(): void` Does the jobs and the schedules whose time came.

## Validation

### `Orbel\Validation\Between`, an attribute

- `new Between(int $min, int $max)`

### `Orbel\Validation\Example`, an attribute

A value that nobody could guess, shown in the documentation: `#[Example('REF-1')]`.

- `new Example(string|int|bool $value)`

### `Orbel\Validation\Length`, an attribute

The characters of a text, or the items of a list.

- `new Length(int $min, int $max)`

### `Orbel\Validation\OneOf`, an attribute

- `new OneOf(string ...$texts)`
