# Changelog

All notable changes to `orbel/framework` are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project follows
[Semantic Versioning](https://semver.org). See [RELEASES.md](RELEASES.md) for the policy.

## [Unreleased]

### Changed

- **Breaking:** in a domain in layers, the folder `Http/` is `Interfaces/`, the name that DDD gives to the layer that
  faces the client. `orbel check` refuses the former one. [UPGRADE.md](UPGRADE.md) gives the steps; a flat domain changes
  nothing, and neither do the paths of an API.

## [4.0.0-rc.1] - 2026-12-27

Orbel stores no model by itself any more, and finds the domains of a project. [UPGRADE.md](UPGRADE.md) moves a project
from 3.x.

### Added

- Orbel finds the domains of a project: each folder of `src/` whose root has `UserRoutes`, or `OrderModule`, is served.
  `UserV2Routes` answers from version 2 on, and a domain without one answers as before. The start stops on a controller
  that nothing serves, on two entries of one version, and on an entry named `V1`.
- `Application::versions(2)` opens the versions of the API, version 1 alone without it. `orbel routes` names what waits for
  a version that is not open, under `pending` with `--json`.

### Changed

- **Breaking:** `bootstrap/routes.php` is no longer read: delete it. The module of a domain has
  `routes(Application $app): array`, which gives its routes. [UPGRADE.md](UPGRADE.md) shows both.
- **Breaking:** `orbel version new` and `orbel version deprecate` write `bootstrap/app.php`. `orbel make resource` writes in
  no file of `bootstrap/`, except to open the version of a resource that starts in a later one.
- **Breaking:** PostgreSQL needs the extensions `pgsql` and `sockets` of PHP, no longer `pdo_pgsql`. A server that is
  frozen, whose connections stay open and answer nothing, no longer holds a worker for ever: a statement is given up 5
  seconds after `DATABASE_TIMEOUT`, and its request answers `503`. The next requests of the worker answer it in 5 seconds.
- **Breaking:** a `bytea` column of PostgreSQL gives a string, as the other databases do, where PDO gave a stream. A value
  that is an array is refused, as is `COPY`, and the message of an error no longer has the name of its state.
- **Breaking:** `RequestId` and `RequestLog` are in `Orbel\Log`, with the lines that carry the id, no longer in
  `Orbel\Http`. [UPGRADE.md](UPGRADE.md) gives the replacement.
- **Breaking:** `orbel make resource` and `orbel make api` write a model and a service for Doctrine ORM, with the package
  `orbel/doctrine`: the attributes of Doctrine on the model, and `Entities` in the service. `orbel check` counts Doctrine as
  storage, which only the service or the `Infrastructure` of a domain uses, but for the attributes and the collections of a
  model.
- **Breaking:** an `HttpException` never changes. `withHeaders()` and `withExtensions()` give a copy that has more, where
  `headers()` and `extensions()` replaced what the error had. The class is `final`.
- **Breaking:** an error of the database that a library wrapped in its own, such as an ORM, means what it does without it:
  `503` when the database is busy, down or too slow. A unique constraint or a foreign key that refuses a statement answers
  `409`, where it was a `500`, as does a text too long for its column or a number out of its range. The log names it at the
  `notice` level.

### Removed

- **Breaking:** the data mapper of Orbel: `Tables`, `Table`, `#[Unique]`, `Model::make()` and `ModelException`, all of
  `Orbel\Data`. Doctrine ORM takes their place, with the package `orbel/doctrine`, or any other library.
  [UPGRADE.md](UPGRADE.md) gives the replacement of each call.
- **Breaking:** `Application::$container`, and the `Container` and the `Application` given to a constructor or to an
  action. `services()` and `service()` take their place. A worker does not start while a class behind a route, or its
  handler, names either one: it says which.
- **Breaking:** `HttpException::causedBy()` and `Logger::request()`, deprecated in 3.3.

### Fixed

- With SQLite, an integer given to a statement is one, also beside what the database computes: `HAVING COUNT(*) > ?` was
  never true, as the value left as a text. So it no longer equals a text that the database computes, or that a column
  without a type holds: give a string there. A decimal still leaves as a text: write `CAST(? AS REAL)` beside an `AVG()`.

## [3.8.2] - 2026-12-27

### Added

- PHP 8.6 is supported: every change is tested on it, on Linux and on macOS.

### Fixed

- With a file of SQLite, `Database::run()` keeps a write that has a `RETURNING`: since 3.8.1 it threw
  "SQL statements in progress" and wrote nothing. `select()`, which gives these rows, already kept it.

## [3.8.1] - 2026-12-26

### Fixed

- With SQLite, the writes of all the workers and commands of a machine take turns, nearly in the order in which they
  came. Under many writes at once, one could wait for more than half a second, asleep, while others passed before it.
  Two files beside the database, `-turn` and `-bell`, hold the turns. The extension `posix`, which the images of PHP
  have, wakes the next write at once; without it they still take turns, and fewer of them run in a second.
- With SQLite, `replica()` refuses a write hidden in a `select()`, such as an `INSERT ... RETURNING`, as a server does.

## [3.8.0] - 2026-12-26

### Changed

- `orbel check` keeps the tables behind the service by the types of the whole project, and no longer by the names of one
  file:
  - A controller, a response, params, a model, a job, the routes, `Http` and `Application` hold no table, even one that a
    service, a container or a variable gives.
  - The check follows what leads to the tables, however many classes, traits and functions stand between: only the service
    of the domain uses it, and another domain or a seed calls this service.
  - `Http` uses no port that an adapter on the tables fills: it calls a use case.
  - A module, `bootstrap/` and `public/` only give `Tables` or `Database` to what opens them.
  - An interface, a trait, an enum and a function have the role of their folder, as a class has. So has each class of a
    file that declares several.
  - Doctrine, Eloquent and the other libraries of databases, a class that wraps PDO, and the functions such as
    `pg_connect()` are storage too.
- A layer `Domain` is pure without a line in `orbel.pure`, which still lists the namespaces of another name.
- A class whose name ends with `Jobs` has a role: it calls the service, and knows neither HTTP nor the storage.

### Fixed

- Two `orbel make` commands at once, such as `make migration`, that choose the same new file no longer overwrite each
  other: one writes it, and the other fails.

## [3.7.2] - 2026-12-25

### Fixed

- A migration `-- orbel:no-transaction` that waits more than 5 seconds for a table fails, as the other ones do, instead
  of making the API wait behind it. An index of PostgreSQL made, dropped or made again `CONCURRENTLY`, behind which nobody
  waits, still waits as long as it needs.

## [3.7.1] - 2026-12-25

### Fixed

- On PostgreSQL, several processes can run `orbel migrate` at once when a file has `CREATE INDEX CONCURRENTLY`: the ones
  that wait for their turn no longer stop the one that makes the index.

## [3.7.0] - 2026-12-25

### Added

- `GET /ready` has `"database": "read_only"` in its `data` while the database answers and refuses the writes. The log
  has a warning when that starts, and when it ends.

### Changed

- A write hidden in a `select()` of the replica throws a `DatabaseException`, whose previous error is the one of the
  server.
- On MySQL, the server prepares every statement, also when a name is written several times in it.

### Fixed

- After a failover, a worker finds the new main database by itself: it tries another connection, once a second at most,
  while the server of its own only reads. Until then, that server still answers the reads, and a write answers `503`
  with `Retry-After`, and no longer `500`.
- On MySQL, `change()` and `update()` give the row as it is stored when nothing changes in it, also in a transaction
  that had read it before another request changed it.

## [3.6.0] - 2026-12-24

### Added

- `DATABASE_READ_URL`, optional, names a replica of the database. `$tables->replica()->of(Report::class)` and
  `$database->replica()->select(...)` read there; without the setting, they read the database of `DATABASE_URL`. Every
  other read stays where it was. The replica refuses a write, and a read inside a transaction is part of it.

## [3.5.1] - 2026-12-24

### Security

- A `Counter` of a project that gives 0 or a negative number no longer lifts the limit of a `Throttle`: the request
  answers `503`, and the log says what the counter gave. Those of Orbel count from 1.

### Fixed

- A `Throttle` whose counter fails answers `503` with `Retry-After`, and no longer `500`: a disk that is full, a folder
  of the cache that cannot be written, or a counter of the project whose server is down. An error of `DatabaseCounter`
  keeps its answer: `503` for a database that is down, `500` for a table that no migration made.

- The prune of the sessions, the counts and the idempotency keys in the database deletes 1,000 rows at a time, and the
  worker serves requests between them. On MySQL, one `DELETE` of them all held the other writes for seconds, and a limit
  counted in the database held each request. Where it outlasted `DATABASE_TIMEOUT`, the rows stayed.

## [3.5.0] - 2026-12-24

### Added

- `orbel db reset` erases the whole database, on SQLite, PostgreSQL and MySQL, then applies the migrations again:
  `orbel db seed` fills it afresh. It runs with `APP_ENV=local`, `development` or `testing` only, and `production` is the
  default. `Database::erase()` does it in code.
- `orbel make seed orders` writes the next numbered file of `database/seeds`.
- `$app->services([OrderRepository::class => SqlOrderRepository::class])` sets the services of a project: a class, an
  object, or a function whose parameters name the services that it uses. `$app->service(UserService::class)` reads one.
  They replace the deprecated `$app->container`, which still works.

### Changed

- A worker does not start when a class behind a route names an interface that has no service, such as the repository of a
  domain: it names both, where the route answered `500` once deployed. `/health` and `/ready` did not tell.
- `orbel db seed` runs every file of `database/seeds`, in the order of their names: `0001_users.php`, then
  `0002_orders.php`. No line names them any more. A project that calls `->seeds(...)` still runs only the files that it
  names: remove the call, and number the files whose order matters.

## [3.4.0] - 2026-12-24

### Added

- `DATABASE_TIMEOUT`, 30 seconds by default: a statement of a request that runs for longer is stopped, and answers `503`.
  Commands, migrations and seeds have no limit; 0 removes it. MySQL stops a `SELECT` and the wait for a row, not a change
  that runs, and SQLite stops nothing.
- A migration whose first line is `-- orbel:no-transaction` runs outside a transaction, with one statement, such as the
  `CREATE INDEX CONCURRENTLY` of PostgreSQL. SQLite ignores that line.
- `DatabaseCounter`, a `Counter` in the database of the API: a `Throttle` then limits a client on all the machines
  together. It takes 10,000 new keys of a family in each window: a flood of addresses never fills the table.
- `LOG_FORMAT=json` writes each line of the log as one JSON object: `time` in UTC, `level`, `message`, `request_id`,
  `trace_id` and `context`. `Logger` takes a `LogFormat`.
- `CounterFullException`, which a `Counter` throws when it takes no new key.

### Changed

- A statement of a migration that waits for a table for more than 5 seconds fails its file, where the whole API waited
  behind it: run `orbel migrate` again. The wait for another process that migrates ends after 60 seconds on PostgreSQL
  too.
- `throttle()` keeps the counts of 10,000 clients per window in files. Beyond, those it knows keep theirs, and the new
  ones share one by network: /16 in IPv4, /32 in IPv6. Beyond 10,000 networks, all the others share a single one: no
  request passes uncounted. Each limit has its own bound, and a `Counter` of the project the one that it sets. The files
  of the windows that ended stay until the prune.
- `GET /ready` answers `503` when the API, a group or a route has a `Throttle` whose counter fails, on a full disk for
  one.
- `Route::maxBody()` applies to a handler that reads the request itself, and before the middlewares of the route: a
  larger body answers `413`.
- MySQL prepares each statement itself, where PDO wrote the values in the SQL. One call of `select()` or `run()` takes
  one statement, as with PostgreSQL.
- A `sort` that names no column answers `422` with the field, instead of `500`.
- A database that refuses the user, the password or the name of `DATABASE_URL` answers `503` with "The API has no access
  to its data.", and the log says to check `DATABASE_URL`: it was a busy API, or a `500` on MySQL.
- A worker prunes the cache every 5 minutes, instead of 15. It also deletes the expired rows of `DatabaseSessions` and of
  `DatabaseCounter` that are in the container, and so does `orbel cache prune`.
- The values that a database quotes in its errors, such as the email address that another row has, are hidden in the log.
- A server of PostgreSQL that left the network is given up after 20 seconds. A statement of a request that MySQL does not
  answer is given up 5 seconds after `DATABASE_TIMEOUT`, a change that still runs included; 0 waits for a day.
- A worker stops a prune after one second, between two files or tables, and goes on 5 seconds later.
- `?page[]=1`, a list where a page is one number, answers `400` instead of the first page.

### Fixed

- FrankenPHP without a `worker` in its configuration answered `500` to every request: it serves them one by one.
- The prune of a cache of a million files ran out of memory and deleted nothing.
- A path that starts with `//`, such as `//v1/users`, answered as `/v1/users`, past a proxy that guards `/v1/`: it is
  `404`.
- A handler that calls `exit()` answered an empty `200`: it is a `500`, logged. What the handler already printed is sent
  as it is.
- A form larger than `post_max_size` of PHP answers `413`, instead of a `422` for the fields that PHP dropped.
- A service of the project that fails during a prune stopped the worker: it is logged.

### Deprecated

Deprecations in 3.x (planned for 4.0). Nothing breaks in 3.x; [UPGRADE.md](UPGRADE.md) says what to write instead.

- `HttpException::causedBy()`, which reports it since 3.3, also says so to an editor.
- `Application::$container`, and a constructor or an action that receives the `Container` or the `Application`: they
  become internal.
- `Orbel\Http\RequestId` and `Orbel\Http\RequestLog` move to `Orbel\Log`, and the internal `TraceId` with them.

## [3.3.0] - 2026-12-23

### Added

- `HttpException` takes the error that caused it, `new HttpException(503, 'Closed.', $error)`.
- `Table::change()` takes a `$check`, as `update()` and `delete()` do: a `Precondition` and a rule of the model go in one
  call.

### Changed

- What SQLite, PostgreSQL and MySQL each write in their own way is in one place, `Orbel\Database\Dialect`, which is
  internal. A connection to any other database runs the SQL of the project, but no table: Orbel says which three it
  speaks to.
- What answers the requests is built once, with the first one, from the services that `bootstrap/` set: a logger or a
  database set in the container after a request no longer replaces that of Orbel. Set them in `bootstrap/`, or before
  the first request of a test.
- Each line written during a request has its `request_id` and its `trace_id` with any PSR-3 logger, not that of Orbel
  alone. A middleware takes the logger by the type of its constructor, `$app->use(Audit::class)`: a `Logger` that the
  project builds and hands over itself has no ids.
- `orbel make resource` and `orbel make api` write two `final` classes of params, `CreateProductParams` and
  `UpdateProductParams`: what a change accepts no longer follows from what a creation asks for. A class that extends
  another one still works.

### Deprecated

- `HttpException::causedBy()`: give the error to the constructor.
- `Logger::request()`: Orbel gives the ids of the request to any logger.

Both keep working until 4.0, and a call says what replaces it with an `E_USER_DEPRECATED`.

## [3.2.0] - 2026-12-23

A request gets the same answer as in Go, Rust and Node.js. [UPGRADE.md](UPGRADE.md) says what a client may see.

### Changed

- A list of a query string repeats its name, `?tags=a&tags=b`, and `[]` in a name means nothing. Any other field takes its
  last value, and an empty value is none.
- A number of a query is written as in JSON: `1.5` and `-1e3`, neither `.5`, `+1.5` nor `01.5`.
- `page` goes from 1 to `PageRequest::MAX_NUMBER`, 1000000000, and `01` is no page.
- An email address has a domain with a dot and no address of a network: `ada@[127.0.0.1]` is refused.
- The `Location` of what is created has the version that `Accept-Version` named: `/v1/users/7`.
- The limits of `orbel check` no longer count what only declares: the parameters of a value, an empty constructor of a
  `readonly` class with public properties alone, and the lines of a function that only returns a list of routes. A model
  of five fields is one class, and a list of routes is never cut in two.
- `orbel check` refuses a variadic parameter that the function reads by position, such as `$place[0]`: it hid
  parameters from the limit (`orbel.variadic`). Name each one.

### Fixed

- In JSON, `{"0": "a"}` is no list and `[]` no object. An empty object inside the arguments of a tool stays one.
- `/health/`, `/ready/`, `/docs/`, `/openapi.json/` and `/mcp/` answer as without the slash.
- A message of `/mcp` whose `id` is neither a text nor an integer is refused with `-32600`, and `true` or `1.0` is no
  parameter of a path.
- A tool that takes a list in its query gives each element to the route.

## [3.1.0] - 2026-12-23

What Go 2.0 and Node.js 0.1 brought, so that the four languages answer the same way. [UPGRADE.md](UPGRADE.md) says what may change.

### Added

- `Route::cache(3600)` lets a client use the answer of a `GET` without asking again; the answer to a signed-in request
  stays private.
- `Orbel\Http\Accepted` answers `202` for a work that ends later, with its `Location` and its `Retry-After`.
- `Precondition::expectedInt()` and `expectedString()` give the version of `If-Match` to a use case that compares it
  itself, and refuses with an error of its own domain.
- `orbel make migration idempotency` writes the table that the `idempotent()` routes need, for the database of the
  project. Without it, a worker does not start and `GET /ready` answers `500`: each request did, one by one.
- A problem document has its `instance`, `urn:orbel:request:<id>`, the `request_id` of the log.
- An answer that an `Idempotency-Key` already got says `Idempotent-Replayed: true`.
- `$app->checks(static fn(PaymentGateway $payments) => $payments->ping())`: what the API needs besides its database.
  `GET /ready` answers `503` while one throws.
- `ACCESS_LOG_LEVEL`, `debug` unless it is set: the level of the line that each request writes in the log.
- `new Created($response, location: '/v1/payments/9')`: a new resource that is not under the path of its request.
- `Accept-Patch` on `OPTIONS` and on a `405`, for a path with a `PATCH`.
- A `200` to a `POST` has the `ETag` of the version that its response names, `->etag($order->version)`: a client that
  pays an order changes it again without reading it.

### Changed

- A write whose handler takes no `Precondition` answers `412` to an `If-None-Match` too: a `PUT` with `If-None-Match: *`
  wrote over the resource that it asked to leave alone.
- The line of each request follows `LOG_LEVEL` and `ACCESS_LOG_LEVEL`, no longer `APP_DEBUG`: it was at the level `info`,
  in debug alone.
- A body whose `Content-Type` names another charset than UTF-8 answers `415`: it was read wrong, or refused as invalid
  JSON.
- An error that `$app->problems()` receives twice is refused: the last one replaced the other in silence.
- `orbel check` refuses a PHP file out of `bootstrap/`, `bootstrap/middleware/`, `database/`, `examples/`, `public/`,
  `src/` and `tests/`, such as `config/api.php`, a middleware of `bootstrap/middleware/` that uses the storage or a
  domain, and a use case, in `Application`, that calls a function of the system, such as `getenv()`.

### Fixed

- A handler that takes a `Precondition` and never compares the `If-Match` sent answers a logged `500`: it answered a
  success, as if the version had been checked. What it wrote stays, unless the route is `idempotent()`.
- The `409` of a request that still runs says in `Retry-After` what is left of its lease, no longer `1`.
- `POST /health` and `POST /ready` answer `405` with `Allow`, and `OPTIONS` answers `204`, instead of `404`. So do
  `/docs` and `/openapi.json` in debug.
- A short text says `Vary: Accept-Encoding` as a long one does: a cache could give the short version to every client.
- A request that names a whole URL, `GET http://api.example.com/v1/users`, reaches its route: its host counts, not the
  header (RFC 9112 §3.2.2).
- `?status=` and `?page=` are parameters left out, no longer wrong values.
- A version of an aggregate that ends with `-gzip`, the end of a compressed tag, is refused.

## [3.0.0] - 2026-12-23

The next major version, 3.0: an application is written another way, simpler, and the same one in every language of
Orbel. [UPGRADE.md](UPGRADE.md) gives the replacement of each class, rule and command.
Its candidates, `3.0.0-rc.1` and `3.0.0-rc.2`, have their notes on their releases.

### Added

- `Orbel\Routing\Route` and `Group`: a route is a value, `Route::get('/users/{id:int}', [UserController::class, 'show'])`,
  and a domain gives the list of its own. A group writes a guard once: `Route::group('/admin')->requireSession()`.
- `Orbel\Validation\Params`: the input of a route is a class, its fields typed properties, its rules attributes. A
  project adds a rule with a class that implements `Rule`. `#[ListOf(OrderLine::class)]` reads a list of objects at any
  depth, and an error names the path of its field, `lines.0.quantity`.
- `Orbel\Http\Response`: the JSON of a model, one public property per field. `Created` answers `201` with its
  `Location`, `Precondition` gives `If-Match` to the table, which checks it on the row that it holds.
- `Orbel\Data\Tables` and `Table`: the typed table of a model. `change()` applies a rule of the model to the row that it
  holds, so of two requests at once, the second gets what the first stored. `#[Unique]` names the field of a taken value.
- `Orbel\Domain\RefusedException`, `NotFoundException` and `TakenException`: a business rule refuses without naming
  HTTP. The client reads the message in a `409`, a `404` or a `422` problem document, from a route and from an MCP tool.
- `Session::int()` and `Session::string()` read a value of the session with its type, and answer `401` when it is not
  there. **Breaking:** they replace `Session::get()`.
- `Sessions::endAll($account)` ends every session of an account, for example when its password changes. **Breaking:** a
  session names its account, `$sessions->start((string) $user->id, ['role' => 'admin'])`, and lasts 400 days at most.
- `Orbel\Session\SessionStore`: where the sessions are. The cache keeps them on one machine; `DatabaseSessions` keeps
  them in the database, for several. **Breaking:** `Sessions` takes a store, no longer a cache nor a `Counter`.
- `Uploads::locate()` gives the file of a stored path, to send it, and `Uploads::delete()` deletes it. **Breaking:**
  `store()` gives a path of the storage, `uploads/avatars/9f2c….png`: it started at `avatars/`.
- `Cache::take()` deletes an entry and tells whether it was there: of the calls made at once, one alone gets true.
- `/mcp` and `orbel mcp` speak the version 2026-07-28 of the Model Context Protocol, and still those before it. On
  `/mcp`, an error of the protocol has the HTTP status of the specification, no longer always `200`.
- `DATABASE_URL`, one setting for SQLite, PostgreSQL and MySQL. `GET /ready` answers `503` while the database does not.
- A write answers the `ETag` that a `GET` of the resource gives, on a `201`, a `PUT` and a `PATCH`. `Response::etag()` and
  `Created::etag()` name the version of a model instead, and `Precondition::version()` checks `If-Match` against it, by
  the strong comparison.
- `Route::requirePrecondition()` answers `428` to a request without `If-Match`. `Route::header()` describes a header of the
  success in the OpenAPI document, which now has `If-Match`, `412`, `428`, `ETag` and `Location` by itself.
- `$app->problems([OrderClosed::class => 409])` answers the errors of a domain that imports nothing of Orbel, and
  `Orbel\Http\Problem` gives them a `type` and a `title` (RFC 9457).
- `$app->deprecationLink(1, 'https://...')` links the page that explains the end of a version (RFC 9745, RFC 8594).
- The lines of the log carry the `trace_id` of a valid `traceparent` (W3C Trace Context), beside their `request_id`.
- A rich domain may be written in the layers `Domain`, `Application`, `Infrastructure` and `Http`, which `orbel.role`
  holds as it holds the files of a flat one, in any folder. `orbel.pure` lists the namespaces that use nothing but
  themselves and what computes in PHP, and `orbel.readonly` refuses a service or a controller that could keep a request.
- A table stores the `id` that a domain gives it, a UUID or a ULID, when the model says `public string $id`. `find()`,
  `findMany()`, `update()`, `change()` and `delete()` take it.
- **Experimental:** `Route::idempotent()` runs a `POST` or a `PATCH` once per `Idempotency-Key`, whose answer is kept in
  the transaction of its writes for `IDEMPOTENCY_LIFETIME` seconds, a day by default. A missing key answers `400`, a
  request that still runs `409`, a key that came with another request `422`; a `5xx` is never kept. `Orbel\Http\Actor`
  tells the clients apart when they do not use the sessions of Orbel.
- `orbel cache prune` deletes the expired entries of the cache and the expired idempotency keys, from cron under PHP-FPM.
  A FrankenPHP worker does it by itself.
- `WorkerRunner::serve()` runs the worker of a server that hands over PSR-7 requests, such as RoadRunner, whose
  `http.pool.max_jobs` restarts it: `MAX_REQUESTS` is for FrankenPHP.
- `orbel check` holds each class of a domain to its role (`orbel.role`): storage in the service, HTTP in the controller,
  and another domain through the service.

### Changed

- **Breaking:** a domain is a flat folder with a file per role. The façade and the four layers are gone.
- **Breaking:** `bootstrap/` declares the whole API: `app.php` what every domain shares, such as the middlewares and the
  limit of each client, then `routes.php` the domains of each version and the seeds.
- **Breaking:** `Page` and `PageRequest` are in `Orbel\Data`. `Orbel\Http\Json` is split: `Orbel\Codec\Json` encodes and
  decodes, `Orbel\Http\JsonResponse` answers. `Orbel\Http\Date` is `Orbel\Codec\Date`.
- **Breaking:** `ValidationException` is no longer an `HttpException`: the API still answers `422` with its `errors`.
- **Breaking:** `orbel make resource` names the params after the model, `CreateProductParams`.
- **Breaking:** SQLite is the default storage. A table quotes its name and its columns: a field may be called `order`.
- **Breaking:** a path is found before its method and before `Accept-Version`, which no longer hides a path that has a
  route. A segment that holds a `/`, a control character, `.` or `..` once decoded matches nothing.
- **Breaking:** a handler that its route cannot call, or that answers a stored model, stops the start.
- **Breaking:** a taken value answers `422` with its field, no longer `409`.
- **Breaking:** the commands are words, `orbel make resource`.
- **Breaking:** a write whose handler takes no `Precondition` answers `412` to an `If-Match`, which it ignored.
- **Breaking:** `Throttle` sends `RateLimit` and `RateLimit-Policy` as the current draft of the IETF writes them, no
  longer `RateLimit-Limit`, `RateLimit-Remaining` and `RateLimit-Reset`. Two limits are listed side by side.
- **Breaking:** a body in `application/merge-patch+json` or `application/json-patch+json`, which was read as plain JSON,
  answers `415` with `Accept-Patch`, and a body with a `Content-Encoding` answers `415` with `Accept-Encoding`.
- The `type` and the `title` of `HttpException::extensions()` are those of the answer. A `401` without a challenge
  says `WWW-Authenticate: Bearer`, and a `405` without `Allow` is a `500`: the code forgot it (RFC 9110).
- A list of `If-Match` or `If-None-Match` reads a tag that holds a comma, `"a,b"`, and an empty `If-Match` is refused.
- `Orbel\Console\Command` is part of the public API: a project or a package implements it to add a command, and throws
  `UsageException` for a line that it cannot run.
- **Breaking:** a command that is not written well exits `2`, no longer `1`. An unknown command gives its error alone,
  without the list.
- **Breaking:** `orbel routes --json` gives `null` as the version of a route without one, and the list of the commands
  has no `error`. `orbel about` says `postgres`, as `DATABASE_URL`, no longer `pgsql`.
- A database that is busy or down answers `503`, with `Retry-After` when nothing was changed, no longer `500`.
- `maxBody()` limits a form too. In debug, a `500` tells its message only: the class and the trace are in the log.
- The seeds run in one transaction: when a row is refused, none is stored.
- Two refusals say `must be a boolean` and `must be an array`, as in the other languages.
- The limits of the code are 5 paths, 12 statements, 20 lines, 2 levels of nesting and 3 parameters, constructors
  included: they were 3, 8, 20, 1 and 2 or 4.
- `Orbel\Testing\TestCase` gives each test tables that the migrations just created: in memory with SQLite, and in
  `app_test` beside the `app` of `DATABASE_URL` on PostgreSQL and MySQL. `settings()` changes the settings of a test.
- The server of `/mcp` has the name and the version of the API, `APP_NAME` and `APP_VERSION`, no longer those of Orbel.
- `Cache::remember()` has the type of what its closure gives, no longer `mixed`.
- `orbel check` runs every test of `tests/` without `phpunit.xml(.dist)`, so a suite, a group, a bootstrap or a local
  file of the project no longer leaves a test out. It fails on a test that warns, is risky, skipped or incomplete, on
  a deprecation or a notice, on no test at all, and when a test ends PHP before PHPUnit finished, as `exit(0)` does.
  `addToAssertionCount()` and the attributes `IgnoreDeprecations`, `IgnorePhpunitDeprecations` and
  `WithoutErrorHandler` are bypasses, and every refused name is found in any letter case. PHPUnit 11.5.19 is required.
- `orbel check` runs PHP-CS-Fixer and PHPStan with the settings of the core, on every PHP file of the project:
  `php-cs-fixer.php` for the style, the level `max` with the strict and the Orbel rules for the analysis. It no longer
  reads `.php-cs-fixer(.dist).php`, nor `phpstan.neon(.dist)` but for its map `orbel.modules`, so a rule turned off, a
  path left out, an ignored error, a baseline or a lower level of the project no longer apply. A project loads
  `vendor/orbel/framework/php-cs-fixer.php` from its `.php-cs-fixer.dist.php`, for its editor. The analysis does not
  run, and fails, while `phpstan/extension-installer` lists an extension: its services and bootstrap files could hide
  an error. The analysis keeps no result between two runs. A file name that is not UTF-8 or holds a `\` is a bypass.
  PHP-CS-Fixer 3.90 is required: it is the first to have the rule set `@PHP8x4Migration:risky`.

### Removed

- **Breaking:** the storage in JSON files, `Repository`, `$router->resource()`, `Resource`, `Input`, the rules in strings,
  the files of `config/` and `bootstrap/app.php`, the routes files per version, `Lock`, `make:controller` and the other
  commands that wrote one class, and `cache:prune`.
- **Breaking:** `Route::description()`: the summary is the text of the operation and of the tool.

### Fixed

- A malformed `Host`, such as `a:b`, answers `400` (RFC 9110): it was served.
- `Table::findMany()` refuses an id that is not an integer: a text of a client, given without a check, was SQL.
- Several processes that open a new SQLite file together no longer fail with `database is locked`.
- A route with a limit of its own, inside the one of the API, tells it in `RateLimit-*`: the limit of the API replaced
  its headers, so a `429` said that requests were left.
- `orbel check` looks for bypasses in every PHP file of the project but those of `.git`, `node_modules`, `storage`
  and `vendor` at its root, and in the commands of the `bin` section of `composer.json`. It skipped `build/`, and
  now refuses a link to a folder, which hid the files behind it from the check.
- A PHP warning or notice of a route or a middleware, such as a key read that is not there, answers `500` problem+json
  with the id of the request, and is logged: it gave `200 text/html` with the warning and the paths of the server
  before the JSON, or went unseen with `display_errors` off. The tests of `Orbel\Testing\TestCase` see the same `500`.
  A deprecation is logged and the request goes on. The worker sets `display_errors` off, and a fatal error, such as
  the memory or the time limit, is logged, then answered `500` when nothing of a response has left. A warning of a
  command is its error: it exits `1`, and its message names the file and the line.

## [2.2.0] - 2026-12-22

### Added

- `routes/api.php` lists the domains that each version of the API serves, one line each:
  `$v1 = [Users::routes(...), Orders::routes(...)]`, served by `$router->version(1, ...$v1)`. `Router::version()` now
  takes several functions.
  A project that has a file per version, `routes/v{n}.php` and `routes/v{n}/`, keeps working as it is, and may have both.
- `make:resource` and `make:api` write the test of the domain, `tests/Feature/ProductsTest.php`: its list is served,
  and an empty body is refused, or accepted when no field is required. A domain whose test is there already is
  refused before any file is written.
- The PHPStan rule `orbel.layerConcern`: only `Infrastructure\` uses the storage (`Orbel\Database`, PDO, `Repository`),
  only `Interface\` answers a client (a request, a response, a middleware, `Resource`, the router), and `Domain\` knows
  neither. The façade gives the routes of its domain. `Infrastructure\` may still call another API with a PSR-18 client,
  `HttpException` stays the error of every layer, and an uploaded file still goes down to the storage.
- The PHPStan rule `orbel.routesFile`: a file of `routes/` never uses `Application\` nor `Infrastructure\` of a
  domain, nor the storage.

### Changed

- `make:resource` and `make:api` write the routes of a domain in its `Interface\` layer,
  `src/Products/Interface/ProductRoutes.php`, which its façade gives as `Products::routes()`, and add its line to
  `routes/api.php`, created when it is missing. They no longer write `routes/v{n}/products.php`.
- `orbel version:new` lists the domains of the last version in the next one, in `routes/api.php`. It still copies the
  files of a project that has a file per version. It prints `Written:` instead of `Created:`.
- A rule of a route with other arguments than its own stops the start, with a message that shows how to write it:
  `min:abc`, `string:80`, `unique` without a table or `unique:users,email` passed without a word.

### Fixed

- `orbel.moduleDependency` and `orbel.layerDependency` see every name that the code writes. They missed `new Invoice()`,
  `Invoice::of()`, `Invoice::$last`, `instanceof Invoice` and `catch (Invoice)`: only a type or `Invoice::class` was refused.
- The layers of a domain hold in every domain: `orbel.layerDependency` skipped one that `parameters.orbel.modules` did not
  list, such as each domain that `make:resource` or `make:api` writes. It also refuses the use of the façade or of a
  folder that is no layer by a layer, of `Infrastructure\` by the façade, and of a layer by a folder that is none.
- `orbel check` names a cycle of `parameters.orbel.modules` and ends: the check, the hooks and the CI hung for ever.
- With an empty `parameters.orbel.modules`, such as after the example `Users` is removed, the modules of `App\` are still
  kept apart.
- `orbel db:seed` and `Seeder::table()` fill only the tables that hold no row: a second run left the rows of the first
  and added them again, so a seed with a `unique` column, such as the email of the skeleton's users, failed. A table
  that holds rows is left as it is and listed, `Left as they are, since they hold rows: users`, and under `skipped` with
  `--json`.
- The next step that `make:controller` prints names the routes of the domain, `src/Orders/Interface/OrderRoutes.php`.
- A resource renders wherever the body holds it: one in a field of a plain object was `{}`.
- A path is matched as it is written: the `.` of `/files/{slug}.json` matched any character.
- An unknown rule of a route stops the start, instead of failing every request to that route.
- `$router->resource('tags', ['name' => 'required'])` failed on its list and its update: `required` was the only rule.
- `required | in:a, b`, with spaces, is `required|in:a,b` everywhere: the field was required in a partial update, and
  a filter or a stored row of it kept its text.
- The OpenAPI document gives the values of `integer|in:1,2` as numbers, and `null` among those of a `nullable` field.
- An optional service of an interface or an abstract class, such as `?Mailer $mailer = null`, takes its default value
  until one is registered: a constructor or an action that asked for it failed.
- A JSON table keeps the id of its last deleted row only: every deleted row stayed in the file for ever.
- An error whose message is not UTF-8, such as one of the system, is still told in debug: it had no body.

## [2.1.0] - 2026-12-22

### Added

- `Env::storage()` gives the folder of `STORAGE_PATH`, `storage` of the project without one.
- `Resource::only(['id', 'name'])` returns the listed properties of the model in their order: a resource lists its
  public fields in a constant, whatever their number, and `toArray()` stays one line. `make:resource` writes this.
- A namespace right under the root of a project that `parameters.orbel.modules` does not list, such as `App\Http`
  or `App\Console`, is a module that uses no other module and that each module of the map may use, once the map
  lists one module (the first segment of its first key gives the root, so modules sit right under a root of one
  segment, such as `App`): the map lists only the modules that use others.
- The routes of a version can be split into one file per domain: `routes/v1.php`, then each file of `routes/v1/` by
  name, such as `routes/v1/users.php`, is loaded under `/v1`. `orbel version:new` copies them all.
- `APP_HOSTS`, such as `api.example.com,10.0.0.2`: a request to another host answers `421`, except `GET /health` and
  the requests to localhost. Unset, a request to any host is served out of debug.
- `Env::hosts($name)` reads such a list. `TestClient` sends its requests to `localhost` unless a `Host` header names
  another host.
- `Container::bound($id)` tells whether an id was registered with `set()` or `instance()`; `has()` is also true
  for any class that exists.
- `Table::firstRows($limit, $query)` returns the first rows in the order of `paginate()`, with no total.
- Every line logged during a request ends with its `request_id`, those of your code included: the `X-Request-Id` of a
  response finds all its lines. A PSR-3 logger of your own receives `request_id` in the context of the lines of Orbel.
- An exception in the context of a log line, such as `['exception' => $error]`, gives its class, message, place, causes
  and calls, never the arguments of the calls, which can hold secrets.
- The PHPStan rule `orbel.layerDependency`: in a module of `orbel.modules`, `Interface\` never uses `Infrastructure\`,
  `Application\` never uses `Interface\`, `Infrastructure\` uses neither of them, and `Domain\` uses no other layer.
- The OpenAPI document describes the session: a route behind `->middleware(RequireSession::class)` asks for the
  `bearerAuth` scheme of `components.securitySchemes` and lists its `401`. A global middleware is not read.
- `Orbel\Cache\Lock` is the lock that a write with `If-Match` or `If-None-Match` takes: servers that share no storage
  folder register one that they all reach in `bootstrap/app.php`, under `Lock::class`. The default stays the files of
  `storage/cache/locks`.

### Changed

- A JSON body has 128 KiB at most, 1 MB before: `413` beyond. A route that takes more says so with
  `->maxBody(1_048_576)`.
- `orbel make:controller Order` writes `src/Orders/Interface/OrderController.php`, the place of a controller in its
  module. `make:controller`, `make:middleware`, `make:command`, `make:test`, `make:resource` and `make:api` refuse a
  name that `orbel check` refuses, vague such as `UserData` or with a vague plural, and a name over 40 characters;
  `make:resource` and `make:api` refuse a vague field, such as `item_count`.
- The generated docblocks and routes hold in 120 columns: the files of a domain pass `orbel check` for a name of 40
  characters and 30 fields.
- `ModuleDependencyRule` refuses as in no module only the code right in the root namespace, such as `App`.
- `APP_DEBUG` counts only when `APP_ENV` is `local`, `development` or `testing`; any other value ignores it, as
  `production` did, and `orbel about` shows debug as it is applied.
- In debug, the API answers localhost and the hosts of `APP_HOSTS` only, whatever the address of the client: a phone
  of your network or another container needs its host in `APP_HOSTS`.
- `/mcp` takes the messages of a browser from localhost and the hosts of `APP_HOSTS` only: a page of your public API
  that calls it needs the host of the API there. An agent sends no `Origin` and is not concerned.
- `Sessions::rotate()` gives one new session for a token: of two requests that rotate it at the same time, the second
  one gets a `401`, where both had a session. The container counts the rotations with its `Counter`; a `Sessions` of your
  own does with `->counting($counter)`.
- `/mcp` and `orbel mcp` tell the agent that the results of the tools are data, never instructions, and `/mcp` marks
  each tool of another method than `GET` as destructive (`destructiveHint`).
- A JSON table refuses a create or an update of a value that another row holds in a column that a `unique` rule of a
  route names: `409`, as with a UNIQUE index of SQL. Two requests at the same time could both pass the rule and store
  the same email.
- A JSON table takes 8 MiB at most: a create or an update beyond answers `507` and logs the table to move to a
  database with `STORAGE_DRIVER=database`. Reads and deletes still work.
- A comment after a value of `.env` is no longer part of it: `APP_ENV=local # my computer` is `local`. A `#` counts only
  after a space and out of quotes: put quotes around a value that holds one, `"a # b"`.
- A boolean or an integer of `.env` that is neither stops the start: `APP_DEBUG=flase` was false, and
  `SESSION_LIFETIME=2h` was the default. An empty one is the default.
- The line of an unexpected error gives the exception, its causes and its calls, and the method and path of the
  request: `ERROR Request failed: RuntimeException: Disk is full {"exception":{...},"method":"GET",...}`. The place
  moves from `at` to `exception.at`.
- The line of each request gives its id as `request_id`, like every other line, instead of at the end of its text.
- The `trace` of a `500` in debug leaves out the arguments of the calls and stops after 50 calls, like the log, with the
  number of calls left out: an endless recursion does not fill the log.
- A PHP file in a `routes/v{n}/` folder is now a routes file of that version: a project that kept other PHP files
  there, such as parts required by `routes/v1.php`, moves them elsewhere.
- Composer refuses to install Orbel on a 32-bit PHP build (`php-64bit` in `require`): there, an SQL id above
  2,147,483,647 was read wrong, the `integer` rule refused such a value from JSON, and times broke in 2038. No
  change on 64-bit.
- The `string` rule refuses text that is not valid UTF-8 and a NUL character: PostgreSQL cut a NUL, and a row
  stored with other bytes made every JSON answer that held it fail. Orbel requires `ext-mbstring`, which it already
  used.
- The application and `orbel version:deprecate` read an entry of `config/versions.php` with the same code.
- `Repository::first()` and the `unique` rule read the first rows with `Table::firstRows()`: one SQL query with a
  `LIMIT` and no `COUNT(*)` of the matching rows, where they ran two through `paginate()`.
- A `Resource` reads the public properties of its model once, when it is made, instead of at each field: a page
  of 100 models of 10 fields builds 100 arrays of properties instead of 1,000. A property that is private or never
  set is still an error. `$this->name` gives the value the model had when the resource was made; a later change
  to a mutable model shows through `$this->model->name`.
- `make:resource` and `make:api` write a module with its façade and four layers: `Interface/` (controller, resource),
  `Application/` (the use cases, `ProductService`), `Domain/` (the model) and `Infrastructure/` (the repository). The
  existing modules of a project keep working as they are.
- `make:resource` and `make:api` write the routes of a module in a file of its own, `routes/v{n}/products.php`: in the
  last version for `make:resource`, in the version of its path for `make:api`; they leave `routes/v{n}.php` as it is, so
  that a project passes `orbel check` however many modules and fields it has: the rules are constants of the controller
  (`ProductController::STORE`). The routes already in a file stay where they are. `make:api` checks that no routes file
  of a new module is there before it writes any. `make:resource` prints no routes to paste (its `--json` output has no
  `routes` key any more), and `--eject` writes them in the version of the resource: the application starts again once
  the `$router->resource()` line is deleted; the routes of a module that has a routes file already are to be moved to
  `routes/v{n}.php` first.
- `orbel.moduleDependency` also refuses a use of the `Infrastructure\` layer of another module.

### Security

- A JSON body that nests more than 32 arrays and objects answers `400`, and such an MCP message (`/mcp`, `orbel mcp`)
  a parse error `-32700`, where 511 passed.
- A request whose body is shorter than its `Content-Length` no longer stops the FrankenPHP worker: it is logged and
  the worker serves the next one.
- A request that cannot be read, such as a `Host` with a port above 65535, answers `400` as problem details.
- The scheme of `$request->getUri()` comes from `X-Forwarded-Proto` only behind a proxy of `TRUSTED_PROXIES`; for
  any other client it is the scheme of the connection. **If a proxy ends the TLS of your API, list it.**

### Fixed

- `$router->resource()` answers the same types from SQL as from the JSON files: a `boolean` field came back as `1`, a
  `numeric` one of a decimal column as text and an `array` one as its JSON text. Code that reads a `Table` itself
  still gets the stored values.
- A filter on `null` finds the rows without a value in SQL, as in the JSON files: `column = NULL` matched none.
- `orbel cache:clear` also clears a `CacheInterface` that `bootstrap/app.php` registers: it cleared the files of
  `storage/cache` only. It exits with `1` when an entry could not be deleted, where it said that the cache was
  cleared.
- `min` and `max` say nothing of a value of the wrong type, that a rule of its type refuses, or a format because it is
  no text: `numeric|min:1.5` on a text answers only "must be a number", not "must be at least 1.5 characters".
- The problem title of `418`, `423`, `424`, `425`, `451`, `506`, `508` and `510` is its reason phrase: they had the
  title of their class, such as "Bad Request".
- `new HttpException($status)` refuses a status outside 400 to 599 with an `InvalidArgumentException`: a `200` or a
  `302` gave a problem document titled "Internal Server Error".
- `make:api` follows the references inside the document (`$ref: '#/components/schemas/Book'`) to each path, the
  request body, its schema and each of its properties: a body given by reference gave a model without fields and no
  rules. It takes kebab-case paths, such as `/v1/loan-requests`, which it skipped; it types a nested object as
  `array`, not `string`; and it writes no model for a body without properties, such as an `allOf`.
- The JSON of the commands, and the names that `make:api` quotes in its messages, write every character outside
  ASCII as `\uXXXX`: a control character of a document no longer reaches the terminal.
- `make:api` lists every operation of the document that it did not write and says what it does not read; `--json`
  gains `ignored` and `next`, which is `null` when nothing was created.
- `make:api` writes the routes, the controller methods and the use cases of the operations that the document
  declares, GET and POST of the collection, GET, PATCH and DELETE of `/{id}`: it wrote five routes for every POST.
- The OpenAPI document gives the response schema of a controller whose resource, or the model of that resource, is
  imported with `use` from another namespace, such as `App\Users\Domain\User` in `App\Users\Interface\`: it gave
  none. A name of `@extends Resource<User>` and `@return Paginated<UserResource>` is read as PHP reads it in the file.
- An error that carries `WWW-Authenticate` or `Location` keeps its status, such as a `403` with
  `WWW-Authenticate: Bearer error="insufficient_scope"`: PHP turned it into `401` or `302`. The status line is sent
  after the headers.
- A response without a `Content-Type`, such as a `204` or a `304`, goes out without one: PHP added
  `Content-Type: text/html; charset=UTF-8`.
- `Deprecation` and `Sunset` come with every response of a deprecated version, its errors and its paths that no route
  matches too (`401`, `404`, `405`, `422`, `500`...): only the answers of its routes had them. A request that names
  the version with `Accept-Version` has them on any path, `/health` included. `/v01` is no version.
- A `POST` answers a `Location` only when a `GET` route answers it: `POST /v1/orders/1/cancel` answered
  `Location: /v1/orders/1/cancel/1`, which answered `404`. An action that creates nothing returns `Json::ok($result)`.
- A test of `Orbel\Testing\TestCase` keeps its cache, its locks and its sessions in its temporary folder, with its
  rows: they were in the `storage/cache` of the project, so a value or a session of a test reached the development
  server and the next test. A service that `bootstrap/app.php` builds from them, such as a throttle, is in that folder
  too. The project loads with `STORAGE_PATH` at that folder and `STORAGE_DRIVER=json` for the time of the load, and a
  `Storage` that `bootstrap/app.php` registers itself is now kept: build it from `STORAGE_PATH` to keep the tests
  isolated. Code that uses `Database` itself connects with the `DB_*` values: set them in `phpunit.xml`.
- A relative path of `.env` or of the process environment, such as `STORAGE_PATH=storage` or
  `DB_DATABASE=database.sqlite`, starts at the folder of the project, whatever the folder the server or the command
  runs in; an empty value takes the default. With SQLite, a project that names no `DB_DATABASE` gets the file
  `database.sqlite` of the folder of `STORAGE_PATH`, not a temporary database that each connection loses;
  `DB_DATABASE=:memory:` still gives one. The folder of a SQLite file is created before the first connection.
- `DB_SSL_CA` of PostgreSQL is written in quotes, so that the folder of a project may hold a space.
- `orbel migrate` names the file that fails, such as `Migration "0002_create_orders.sql" failed: ...`, with the error of
  the database, in a `DatabaseException`; the files before it stay applied.
- A worker opens the connection to the database again when the server closed it between two requests, after a restart
  or `wait_timeout`: every later request answered `500` until the worker restarted. The first statement of a request
  checks the connection with `SELECT 1`, and no statement runs twice. Pass `static fn(): PDO => ...` to
  `new Database()` so that a connection of your own can be opened again.
- `Database::fromEnv()` connects at the first statement: a route that reads no table answers while the database is down.
- `orbel make:resource List` and the other generators refuse a word of PHP, or a class that the generated code
  imports such as `Page` or `Model`, as a name, where they wrote code that does not run.
- `orbel make:middleware` with no name shows the command with a name, `orbel make:middleware RequireAdmin`, where it
  showed its description.
- The request holds one `Host` header, as sent, where it held it twice: `/mcp` refused every message with an
  `Origin`, the one of the API included.
- A query string or a form field (a name or a value) that is not UTF-8 answers 400, before any rule: it could
  reach a field without the `string` rule.
- An integer beyond the range of its column no longer answers 500 outside a transaction. A read, a change or a
  delete with such an id, such as `/users/9999999999` on an `INTEGER` column of PostgreSQL, matches no row (404), a
  filter gives an empty list and `exists` answers 422. A value that its column cannot hold in a write answers 422
  with `SqlTable::UNFIT_VALUE`: a number or a text too large for it, a date or a time that is none, and on
  PostgreSQL a character its encoding refuses or a text not of the type of the column.
- An `integer` field of a query string or a form beyond 64 bits stays text, so the rule answers 422, where it was
  turned into `PHP_INT_MAX`.
- A write with `If-Match` or `If-None-Match` reads the resource, checks it and writes under a lock of the resource,
  in `storage/cache/locks`, that every worker of the machine shares: of two writes sent with the same ETag, the
  second is checked against what the first wrote, where both could pass the check. `/v1/notes/01/` and `/v2/notes/1`
  share the lock. Servers that share no storage folder share no lock, and an application made with `new
  Application()`, which has none, takes no lock. The storage folder must be writable: a lock that cannot be taken
  fails the write.
- The logger also escapes the control characters of Unicode and its marks that break a line, change the order of the
  text shown or hide, and any byte beyond ASCII of a message that is not UTF-8: a value cannot drive a terminal,
  start a line of its own or hide a part of its line.
- A context value that is not UTF-8 is written with its bad bytes replaced, instead of as `null`.
- The message of an error is a value of its line: `{at}` in it is no longer replaced.
- An `HttpException` of `500` or more is logged, with the error given to `causedBy()`: it left no trace.

## [2.0.1] - 2026-12-22

### Fixed

- A request counts once per limit, whatever the number of `Throttle` with that limit it passes: a tool call of
  `/mcp`, which passes the global middleware again, no longer counts twice, and `RateLimit-Remaining` is right.
  A `Throttle` with another limit, such as one on the route of the tool, still counts the call.
- `SECURITY.md` lists 2.x among the supported versions.
- `Sessions::start()` answers `500` when the cache cannot store the session, instead of returning a token that
  opens nothing; `Sessions::end()` answers `500` when the cache cannot delete it, instead of leaving the token
  working.
- `Sessions::rotate()` stores the new session before it ends the old one: a failed write keeps the user signed in.
- `JsonTable` replaces its file in one step (a temporary file, then a rename) under a lock file of its own,
  `<table>.json.lock`: a full disk leaves the rows whole instead of an empty or half-written table, and readers
  take no lock.
- A path parameter reaches the controller percent-decoded once (RFC 3986): `/files/a%20b` gives `a b`, and an
  encoded slash `%2F` gives `/` without splitting the path. A value that decodes to invalid UTF-8 or a control
  character answers `404`, and an integer parameter still matches digits only. A controller that decoded a
  parameter itself now drops that call; a string parameter may hold `/` or `..`, so never join it to a file path.
- The `201` of a `POST` that returns an array with an `id`, such as the store action of `$router->resource()`,
  carries the `Location` of the new item, as a `Resource` with an `id` already did; a `Location` encodes its id. An
  action route such as `POST /login` returns a `Resource` without `id`, or a response.
- `orbel version:deprecate` keeps the deprecation date of a version deprecated before, and its sunset unless
  `--sunset` gives another one, instead of moving the deprecation to today and losing the sunset.

## [2.0.0] - 2026-12-21

The second major version: the public API meets the strict Orbel limits with no exception. Read UPGRADE.md
before you update; 1.x keeps bug fixes until 2028-06-20 and security fixes until 2028-12-20.

### Added

- `extension.neon` and `Orbel\PHPStan`: PHPStan rules that hold a project to the Orbel limits, tests included. A
  function has a cyclomatic complexity of 3, 8 statements, 20 lines and 1 level of nesting at most, a constructor 2
  parameters; a file 300 lines of 120 characters at most; a vague name such as `data` or `manager` is refused; the
  modules use each other only along an acyclic map (`parameters.orbel.modules`). `parameters.orbel.legacy` lists the
  functions that keep the legacy ceilings while they wait for their refactoring; PHPStan refuses an entry whose
  function meets the limits or no longer exists.
- `orbel check` first looks for what turns a check off, and fails on it: a comment such as `@phpstan-ignore`, a
  skipped or conditional test (`markTestSkipped`, `#[RequiresPhpExtension]`), a test that asserts nothing, PHPStan
  settings below level max, with ignored errors, excluded paths or a folder of code left out, a path left out of the
  coverage or of the style, an ignored mutant, Psalm issue or security advisory. See UPGRADE.md.
- `ModuleDependencyRule` keeps the layers of a module to itself: another module never names a class of its
  `Interface` or `Application` namespace (`App\Users\Application\UserRepository`), only the façade and the model
  at its root.

### Removed

- **Breaking:** the legacy list. `parameters.orbel.legacy` and `parameters.orbel.legacyModules` no longer exist, no
  function keeps higher ceilings, and the CI drops its `Legacy` job. The framework's own list was empty.
- **Breaking:** the `$class` argument of `Database::select()`, `first()`, `find()`, `all()` and `paginate()`: they
  return rows; `Model::make()` builds the model. `Orbel\Database` no longer uses `Orbel\Data`.

### Changed

- **Breaking:** a model has no constructor: it is a class marked `#[Orbel\Data\Model]` whose public typed properties
  are its fields. The hydrator sets them by name without a constructor; a field that allows null may be left out of
  a row, any other is required, and there are no default values. `Model::make(User::class, [...])` builds one in
  code. `extension.neon` tells PHPStan that the readonly properties of a model are initialized. `make:resource`
  writes models this way.
- **Breaking:** `HttpException($status, $detail)` takes its headers, extra members and cause from chained calls
  before the `throw`: `->headers([...])`, `->extensions([...])`, `->causedBy($error)`. `$error->headers` and
  `$error->extensions` still read them.
- **Breaking:** `Cors($origins, $credentials)` sets its preflight cache with `withMaxAge($seconds)`.
  `Throttle($counter, $proxies)` sets its limit with `allowing($requests, $seconds)`, which refuses less than 1. The
  `SESSION_COOKIE` flag moves from `Sessions` to `RequireSession($sessions, $cookies)`; the container wires both.
- **Breaking:** `new Application($container, $debug)` creates its own `Router` and `VersionPolicy`, still read as
  `$app->router` and `$app->versions`; `Application::create()` is unchanged. `WorkerRunner` takes no `$maxRequests`:
  the limit comes from `MAX_REQUESTS` in the `Env` only.
- **Breaking:** `Paginated` holds its records and a `Pages` (the page asked for and the total):
  `new Paginated($records, new Pages($page, $total))`, read `$paginated->pages->total` and
  `$paginated->pages->meta()`. A `Route` is built from an `Endpoint` (method and path pattern, which carries the API
  version); `$route->method`, `->pattern`, `->path` and `->version` still read the same. Cache files store a checked
  `[key, value, expires]` list: a cache file written by 1.x reads as damaged, so it is dropped once, without error.
- **Breaking:** parameters and properties named after vague words are renamed. Named arguments and property
  reads change: `Json::ok($body)` and `Json::created($body)`, `Output::json($value)` and
  `Output::result($arguments, $value, $text)`, `Validator::validate($input, ...)`, `Sessions::start($values)`,
  `Session::$values` (was `$data`) and `Paginated::$records` (was `$items`). See UPGRADE.md.
- `orbel make:resource` and `orbel make:api` write a domain in three layers, like the skeleton: the model and a
  new façade at the root (`src/Products/Product.php`, `src/Products/Products.php`), the repository in
  `Application/`, the resource and the controller in `Interface/`. The controller calls the façade, whose methods
  `list`, `find`, `create`, `change` and `delete` are the use cases; only the façade uses the repository.

- `WorkerRunner` reads `MAX_REQUESTS` from the `Env`, like every other setting, instead of `$_SERVER`: the `env` of
  the FrankenPHP worker directive still sets it, and `.env` can now set it too. The container binds the `Env`, as
  `Application::create()` does.

### Fixed

- The logger replaces each `{name}` of a message once, in one pass: a context value that holds a placeholder, such as
  a user input `{token}`, is written as it is and no longer replaced in turn by another value of the context.
- `in` lists a number written as its text: `integer|in:1,2` accepts `2`, which it refused before; a boolean is
  never listed.
- Only the files named `routes/v{n}.php` are versions: `v1-draft.php` is no longer loaded as version 1, nor
  `vnext.php` as version 0. `orbel version:new` reads the versions the same way.
- An SQL insert of a row with only default values, such as `{}` on a resource whose fields are all optional,
  writes it instead of failing on a syntax error.
- A route declared twice, same method and path, stops the application with `The route GET /users is declared
  twice.`: the second one no longer replaces the first while both stay in OpenAPI and MCP.
- `Throttle` refuses a window of 0 seconds, which divided by zero on every request, and a limit of 0 requests,
  which answered `429` to every request.
- The tables of the console, such as `orbel routes` and `orbel migrate:status`, pad each cell by its characters:
  a cell with an accented letter no longer shifts the columns after it.

## [1.2.0] - 2026-12-21

### Security

- `orbel check`, `orbel serve`, `up`, `down` and `logs` run their programs with `proc_open()` and a list of
  arguments, from the project folder, without a shell: no argument depends on quoting any more. A program that
  cannot start is an error (`Cannot run "docker": ...`); one killed by a signal exits with the number of the
  signal. `orbel check` runs its tools with the PHP of the command, so a missing tool fails its step only.
- `orbel make:*` (the names, the fields of `make:resource`, the paths of `make:api`) refuses a name followed by a
  line break: the patterns ended with `$`, which matches before a final newline.
- The response emitter sends nothing when a header line holds a line break or a NUL byte, or when a body could run
  in a browser: a body needs `X-Content-Type-Options: nosniff`, and an HTML or XML body a `Content-Security-Policy`
  whose scripts, of elements and of attributes, are only its own (`'none'`, `'self'`, a nonce or a hash). Orbel
  answers both by default; the application answers `500` to such a response of a middleware, and logs it.
- `STORAGE_PATH`, `DB_DATABASE` (SQLite) and `DB_SSL_CA` must be paths of this machine (no URL or stream such as
  `data:`, no NUL byte, no `..`), and `DB_HOST` a host name or an IP address: the application stops at startup
  otherwise. A driver reads only its own settings, and a value written in the DSN (`DB_DATABASE` of MySQL and
  PostgreSQL, `DB_SSL_MODE` and `DB_SSL_CA` of PostgreSQL) cannot hold a `;` or whitespace, which would add a setting
  such as another host.
- `Validator` requires the tables that `unique` and `exists` read: without them both rules used to pass.
- The type of an upload is read from its first 8 KB: a large file is no longer loaded in memory by the
  `image` rule and again by `Storage::upload()`. An upload whose stream cannot be read twice is of no known type
  (`application/octet-stream`).
- `orbel make:api` refuses an `openapi.json` whose property names are not plain identifiers (`[a-z_][a-z0-9_]*`,
  not `id`), whose enum values hold `|`, a comma or a control character, or whose bounds are not numbers: such a
  document wrote PHP code into the generated model. Nothing is written when one field is refused.
  `orbel make:resource` refuses the same field names.
- `Throttle` no longer takes a lock file in the shared temporary folder, which another user of the machine could
  hold to answer `500` to every request. It counts with `Cache::increment()`, under a lock in the cache folder
  (mode `0600`). An IPv4 address written as `::ffff:a.b.c.d` shares the counter of `a.b.c.d`.
- The folders of `storage/` are created `0700`, and the cache, JSON table and upload files are `0600`. A cache
  file is named by the SHA-256 of its key, and the entry stores its key: an entry of another key is a miss.
  Entries written by an older version are misses too, and are deleted by `Cache::prune()`. An entry starts with the
  checksum of its contents: a damaged file is a miss instead of a value.
- An upload keeps its extension only when it is on a list of documents, images, media and archives; an image
  takes the extension of its content (`.png`, `.jpg`, `.gif`, `.webp`).
- An `/mcp` tool call with a missing, empty or non-scalar path argument, or whose arguments would reach another
  route, is a tool error instead of a request to that route.
- `unique` runs only when the other rules of the field pass and the value is a string or a number: an array no
  longer reaches the storage.
- The logger escapes control characters of a message and its placeholders: a value can no longer write a log line
  of its own.
- `/docs` answers `frame-ancestors 'none'` in its `Content-Security-Policy`.
- A `412` to `If-Match` has the same message whether the resource changed or does not exist.
- `SqlTable` checks its table name, like `Database` checks every identifier.
- A body with a declared `Content-Type` that is not JSON answers `415` even when it is empty, as a form of
  another site always declares one. On a route without a file, the detail is `Send the body as application/json.`
- `POST /mcp` answers `403` to an `Origin` other than its own `Host`: a page of another site, or of a DNS name
  rebound to a local API, never calls a tool.
- An `/mcp` tool call runs the global middleware again, then the route: a middleware of `$app->middleware()` that
  guards a path guards the tool of that path too. A `Throttle` counts such a call twice.
- `tools/list` lists a route that requires a session only to a request that has one; calling it without one is
  the JSON-RPC error `-32602`.
- `If-Match` reads the `GET` route as a `GET` request would: its `401`, `403` or `422` is the answer, never a
  comparison with what the client may not read.
- In debug, a request of this computer (`REMOTE_ADDR` on loopback) to a `Host` other than `localhost` or a
  loopback address answers `421` (DNS rebinding).
- `SESSION_LIFETIME` below 1 stops the application at startup: it kept the sessions forever.

### Added

- `Table::insertMany()` stores rows at once: `db:seed` writes a JSON table once and an SQL table in one
  transaction, where it wrote the whole file, or read the row back, for each row.
- `orbel cache:prune` deletes the expired entries of the cache, for a server other than a FrankenPHP worker: run it
  from cron (see UPGRADE.md).
- `Json::parse()` decodes any JSON value, with objects as arrays, and throws on invalid JSON; `Json::decode()`
  still requires an object or an array.
- `Cache::increment()`, a counter shared by every worker under a lock.
- `VersionPolicy::isDeprecated()` tells whether a version is deprecated.
- The `datetime` rule takes a date and time of RFC 3339 with its offset, such as `2026-12-31T20:00:00Z`. It is the
  `date-time` format of the OpenAPI document, both ways: `orbel make:api` validates such a field instead of taking
  any text.
- `new Cors([...], credentials: true)` lets the listed origins send the session cookie: it answers
  `Access-Control-Allow-Credentials: true`, which a browser needs to send the cookie. Never to `*`.
- `Sessions::rotate()` gives a session a new token, and ends the old one: call it when a user signs in or changes
  privileges.
- `DB_SSL_MODE` (PostgreSQL) and `DB_SSL_CA` (PostgreSQL and MySQL, which then checks the server certificate) turn
  on TLS to the database server. TLS stays off when they are not set.
- The `lowercase` rule keeps a text in lowercase, in the stored value, for `unique` and in list filters:
  `email|lowercase|unique:users` sees `Ada@example.com` and `ada@example.com` as one address. `unique` itself stays
  case-sensitive, as codes and identifiers need. Under concurrent requests only a `UNIQUE` index of the SQL table
  guarantees the value: write one in the migration of every `unique` field.
- The OpenAPI document describes problem details in `components.schemas.Problem`: `type`, `title`, `status`,
  `detail` and the `errors` of a 422, field => messages. A generated client gets their types.
- The routes of `$router->resource()` describe what they answer in the OpenAPI document and `/docs`: the rows,
  with their `id` and the fields of the rules, in the data envelope (and `meta` for the list).
  `Route::responseSchema()` gives the schema of any closure route, whose return type cannot tell it.
- The `exists:venues` rule takes only the id of a row of that table, such as the `venue_id` of an event: a missing
  row is a 422 on the field, instead of a reference to nothing in JSON or a foreign key error in SQL. Give the field
  `integer` too. List filters leave it out, as they do `unique`.

### Changed

- Each `routes/v{n}.php`, `config/*.php` and `database/seeds/*.php` file returns a function that receives the
  `Router`, the `Env` or the `Seeder`, so its code is typed with no `@var` docblock; a file that returns anything
  else stops the application with the shape to write. `orbel make:api` and `orbel version:deprecate` write
  their files this way, and `orbel make:resource` prints its routes indented for the function.
- A repository, and each SQL query that returns models, reads the model class and the conversion of each of its fields once for all its rows instead of once per row.
- A model field typed `int` refuses a number with a fraction, such as `"7.5"`, instead of cutting it to `7`; integers, floats and booleans otherwise follow the conversion PHP gives the arguments of a constructor.
- An MCP message reads the session once per guard to select its tools, whatever the number of tools it guards.
- An SQL update runs two queries instead of three: it no longer reads the row before writing it.
- `Database::transaction()` inside a transaction already open joins it, instead of failing.
- The cache no longer prunes itself on a random write: pruning reads every file of `storage/cache`, which a
  request must not wait for. A FrankenPHP worker prunes after a response, once every 15
  minutes for all the workers; `orbel cache:prune` does it under another server.
- The response schema of an action, in `orbel openapi` and `/docs`, is still left out when the model or the resource
  refuses its sample with an exception, a `TypeError` or a `ValueError`, but any other `Error`, such as a call on
  `null` in `toArray()`, now goes on: it is a bug of the application, not a missing schema. The sample texts are
  fixed: `Ada Lovelace` for a name and `ada@example.com` for an email.
- A file that cannot be created, read, locked or written raises `Orbel\Filesystem\FilesystemException`, which names
  the file and the reason, instead of a warning hidden by `@` and a message without its cause. `Cache::set()`,
  `delete()` and `clear()` still answer `false`; `get()`, `has()`, `getMultiple()` and `remember()` raise
  `Orbel\Cache\CacheException` (a PSR-16 `CacheException`) when an entry exists and cannot be read or deleted. A
  write to a file checks that every byte was written. A log line that cannot be written goes to the log of PHP. A
  file of `storage/` with another mode than `0600` that the user of the API cannot change, such as a file of
  another owner, is now an error.
- `Cache::remember()` returns `mixed`, like `get()`: a value read back from the cache file is not proved to be of
  the type `$compute` returns.
- A row of `Database::select()`, `first()`, `find()`, `all()` and `paginate()`, and of a `Table`, is typed
  `array<array-key, mixed>`: a column named by a number, such as `SELECT 1`, has an integer key.
- `Cache::prune()` goes on after an entry it cannot delete, and answers `false` when it left one.
- `Route` exposes what a route file declares as read-only properties: `$route->path`, `summary`, `rules`,
  `middleware`, `version`, `mcp`, `responseSchema`, `toolName` and `handlerName`, instead of `getPath()`,
  `getRules()`, `isMcp()`... The version is given to the constructor. `Router::$routes` lists the routes, instead of
  `routes()`.
- `HttpException` exposes `status`, `extensions` and `headers` as read-only properties, and `ValidationException`
  its `errors`, instead of getter methods: `$error->status`, `$error->errors`.
- `Json::decode()` decodes any JSON object or array and throws `JsonException` otherwise; `Json::decodeBody()` reads
  a request body, which must be a JSON object (`400` otherwise). `orbel make:api` names a document that is not JSON.
- Orbel requires the zlib extension, which compresses the responses: a PHP without it used to send them
  uncompressed. The headers go through `Orbel\Http\Sapi` and the commands through `Orbel\Console\ProcessRunner`,
  two interfaces that a test replaces. MySQL with `DB_SSL_CA` on a PHP without pdo_mysql fails on the missing
  `Pdo\Mysql` class instead of the missing driver.
- Orbel requires PHP 8.4 or later: PHP 8.2 gets no security fix after 2026-12-31, and 8.4 keeps them until the end
  of 2028, like the 1.x line. The code uses typed class constants, `#[\Override]` and `new` without parentheses, and
  follows PER Coding Style 3.0. `Dsn` reads the TLS options of MySQL from `Pdo\Mysql`.
- Plumbing classes, such as the route dispatcher, the OpenAPI builder and the console commands, are marked
  `@internal`: they are not part of the public API (see RELEASES.md). `Orbel\Data\Table` and `Orbel\Mcp\Tools`
  are marked "do not implement".
- The session cookie is `__Host-orbel_session`: the browser sends it only to the host that set it, over HTTPS.
  The cookie `orbel_session` of 1.1 is no longer read.
- `Throttle` counts with `Orbel\Cache\Counter`, an interface that `Orbel\Cache\Cache` implements, instead of
  guessing whether its PSR-16 cache can count: a count is always exact across workers.
- `Sessions` are stored in the `CacheInterface` of the container, so a cache bound by the project serves them too.
- With `APP_DEBUG`, `WorkerRunner` logs each request: the HTTP server does it, rather than `Application::create()`
  reading the SAPI. `$app->debug` tells whether the application runs in debug.
- `Repository::$model` is an abstract property: PHP refuses a repository that does not name its model, when the
  class loads. `Seeder::$counts` lists the rows inserted per table, instead of `counts()`.
- `Database::fromEnv()` connects with `PDO::connect()`, which gives the PDO class of the driver, such as
  `Pdo\Pgsql`.
- The classes that `orbel make:*` writes mark the methods of their interface or base class with `#[\Override]`.
- `Application` exposes `container`, `router`, `versions` and `debug` as read-only properties, instead of getter
  methods: `$app->container->make(Cache::class)`, `$app->versions->deprecate(...)`.

### Fixed

- A cache read that finds an entry expired reads it again under the lock of its key before deleting it, and a
  write takes that lock: an entry that another worker stored meanwhile is no longer deleted.
- A row inserted in an SQL table whose `id` is not an integer primary key raises a `DatabaseException`, instead of
  returning a row with a null `id`; the row stays stored, so fix the migration and delete it.
- A cache file holding an object that its class no longer accepts after a deploy is read as damaged and deleted,
  instead of throwing from every read and stopping a prune at that file.
- The type of an upload is read from its first 8 KB even when its stream answers a read with fewer bytes, as a
  PSR-7 stream may: it used to be read from that first answer only.
- The `Deprecation` and `Sunset` dates of `config/versions.php` are midnight UTC whatever the timezone of the
  server. An entry that is not a version with `YYYY-MM-DD` dates, such as `tomorrow` or `2027-02-30`, stops the
  application with the expected shape, instead of being read as another date or of failing without one, as does a
  sunset before its deprecation (RFC 9745). `orbel version:deprecate` refuses such a `--sunset`, or one before
  today, and drops such entries when it rewrites the file.
- `orbel make:resource` and `make:command` keep an acronym whole: `APIKey` gives the summary "List the api keys"
  and `SendHTMLReport` the command `send-html-report`, as its table and route already did.
- A request body that is a JSON list, such as `[1, 2]` or `[]`, answers `400` like any other body that is not a JSON
  object, instead of reaching the rules as numbered fields. `TestClient` sends `[]` as the object `{}`.
- Every problem document carries the reason phrase of its status (RFC 9110 §15, RFC 6585) as its `title`, such as
  `Gone` for 410 or `Not Implemented` for 501, instead of `Error`; an unregistered status takes the phrase of its
  class (`499` is a `Bad Request`).
- A model ending in a consonant and `y` is stored and routed under its English plural: `Category` is the table
  `categories`, the folder `src/Categories` and the route `/categories`, instead of `categorys`; `Address` is
  `addresses`. `orbel make:api` names the model of `/v1/categories` `Category` and of `/v1/statuses` `Status`,
  instead of `Categorie` and `Statuse`. A project that stored a `Category` in 1.1 renames
  `storage/data/categorys.json` (or its SQL table) to `categories`.
- A model of two words is stored in a snake_case table and generated with a kebab-case route: `OrderItem` is the
  table `order_items` and the route `/order-items` of `orbel make:resource`, instead of `orderitems`, as in the Go
  core; `APIKey` is `api_keys`. `orbel make:resource --eject` keeps the path of the `$router->resource()` it
  replaces. A project that stored an `OrderItem` in 1.1 renames `storage/data/orderitems.json` (or its SQL table)
  to `order_items`.
- `orbel migrate` works on PostgreSQL: recording a migration no longer asks `lastval()`, which failed on the
  `migrations` table and silently undid the whole migration. `Database::insert()` reads the new id with
  `RETURNING` on PostgreSQL, and returns `0` for a table without an `id` column.
- `orbel migrate` works on MySQL: MySQL commits by itself on `CREATE`, `ALTER` and `DROP`, and `Database::transaction()`
  no longer fails with "There is no active transaction". Such a statement cannot be taken back on MySQL: a failing
  migration can leave its first statements applied.
- `false` is written as `0` (and `true` as `1`): PostgreSQL refused the empty string PDO sent for a boolean column,
  so `orbel db:seed` and every write of a boolean failed there.
- A write that a constraint of the SQL table refuses (`UNIQUE`, foreign key, `NOT NULL`) answers `409` instead of
  `500` with the SQL error, such as two requests that create the same email at the same time, or the delete of a
  row that a foreign key still points to.
- A `PUT`, `PATCH` or `DELETE` with an `If-None-Match` that matches the current resource, such as `*` on a resource
  that exists, answers `412` (RFC 9110 §13.1.2) instead of changing it.
- A response that sets a cookie, such as the one that starts a session, is `Cache-Control: no-store`.
- `/mcp` and `orbel mcp` answer a body that is not JSON with the parse error `-32700`, and a message without
  `"jsonrpc": "2.0"` with `-32600` (JSON-RPC 2.0).
- The `X-Powered-By` header of PHP, which gives its version, is no longer sent.
- A paginated list declares `page` and `per_page` in the OpenAPI document, in `/docs` and in the input of its MCP
  tool, with the `400` of a page out of range: a client or an agent sees how to reach the next page.
- A field that the model allows to be `null` has the type `["string", "null"]` in the response schema: the
  responses no longer break the published contract when the field is empty.
- The operations of a deprecated version are `deprecated: true` in the OpenAPI document.
- A sort keeps rows of the same value in the order of their id, in a JSON file as in SQL: `?sort=-price` gives
  the same pages with both storages, and a SQL server can no longer repeat or skip a row from one page to the next.
- A list field (`array`), a file or an image is no longer a filter nor a sort of a list. `orbel make:api` types a
  list field with `@var array<mixed>`, so the generated model passes `orbel check`.
- A model field typed with an `int` backed enum reads its case from the text of a SQL driver (`"2"`), instead of
  failing with a `TypeError`. A value that is no case of the enum is a `ModelException`, like any other field that
  cannot be converted.
- `orbel make:api` writes the routes at the path of the document: `/v1/order_items` gives `/order_items`, not
  `/orderitems`. The summaries of `make:api` and `make:resource` name the model in words with the right article:
  `Show an order item`, `List the solar panels`.
- An `int` path parameter beyond `PHP_INT_MAX` is a `404` rather than a wrong id.
- A path ending in a newline no longer matches a route, nor counts as versioned (`\z` instead of `$`).
- A stored value that is not a case of the backed enum of its model field raises a `ModelException`, like any other
  field that cannot be converted, instead of a `ValueError`.

## [1.1.0] - 2026-12-20

### Added

Every response follows the HTTP RFCs; a header the response already sets is kept.

- A `200` to `GET` or `HEAD` has a strong `ETag`; a matching `If-None-Match` answers `304 Not Modified` (RFC 9110).
- A `PUT`, `PATCH` or `DELETE` with `If-Match` answers `412 Precondition Failed` unless the `ETag` of the `GET` of
  the same path matches: two clients can no longer overwrite each other's changes.
- A JSON or text body of 1 KB or more is gzipped when `Accept-Encoding` takes gzip, with `Vary: Accept-Encoding`.
- `Cache-Control: no-cache` by default, `private, no-cache` for a signed-in request, `no-store` for a `401`.
- `Vary: Accept-Version` on a path without `/vN`.
- `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'` and `Referrer-Policy: no-referrer`.
- `Cors` exposes `ETag`.

### Changed

- A wrong or expired bearer token answers `WWW-Authenticate: Bearer error="invalid_token"` (RFC 6750).

### Fixed

- The cache deletes its expired and damaged entries with `Cache::prune()`, which it runs on one write in a thousand:
  a key that is never read again, such as the counter of a client that left, no longer stays on disk.

### Security

- `TRUSTED_PROXIES` (`10.0.0.0/8,192.168.1.10`) names the proxies in front of the API: behind them, `Throttle` counts
  each client by the last address of `X-Forwarded-For` that is not a trusted proxy, instead of counting every client
  as the proxy. With none, the header is never read, so that a client cannot forge its address.

## [1.0.4] - 2026-12-20

### Security

The low risks left open by the attack of 1.0.2, closed where a fix made sense.

- A `multipart/form-data` body is read only on a route with a `file` or `image` rule; the other routes answer `415`.
  A web page of another site can post a form without a CORS preflight, and could write through any route without a
  session of an API served on the developer's machine.
- `/mcp` answers `415` unless the message is sent as `application/json`: a `text/plain` message, which needs no CORS
  preflight either, could call a tool from another site.
- `Throttle` counts the addresses of one IPv6 `/64` network together: a client that owns such a network had a new
  limit, and a new cache file, for each of its addresses.
- `Cors` adds `Vary: Origin` to the answers it gives to an origin that is not allowed, so that a shared cache never
  serves them to an allowed origin.
- An uploaded file is stored with the mode `0600`.

### Fixed

- With `STORAGE_DRIVER=database`, an `array` field is stored as JSON instead of the text `Array`.

## [1.0.3] - 2026-12-20

### Security

Found by attacking a project built from the skeleton (accounts, sessions, notes, uploads, JSON files and SQLite).

- An optional field no longer accepts `null` without the `nullable` rule, and an empty string now goes through the
  rules of its field. `PATCH /v1/users/1` with `{"name": null}` stored the `null`, and every later read of that user
  and of the list answered `500`; `{"email": ""}` stored an empty email in spite of the `email` rule.
- A JSON body is limited to 1 MB and answers `413` beyond it, on the routes and on `/mcp`. A 60 MB body was read and
  stored, and each request on that table then loaded it again.
- A `JsonTable` changes its file under a lock, and a reader waits for the end of a write. With several workers,
  concurrent creations lost rows (28 kept out of 31 answers `201`) and readers got a `500` on a file half written.
- Only `application/json` and `+json` types are read as JSON. `text/plain; json` was accepted, a type that a web
  page of another site can send without a CORS preflight.
- `?page=` answers `400` when its offset does not fit in an integer, instead of `500`.
- The `numeric` rule refuses infinite numbers such as `1e999`, which could not be stored as JSON (`500`).
- An upload no longer keeps the extensions `shtml`, `xht`, `xml`, `xsl`, `asp`, `aspx`, `jsp`, `cfm`, `bat`, `cmd`,
  `com`, `jar`, `swf` and `htaccess`, which some web servers run or browsers execute.

## [1.0.2] - 2026-12-20

### Fixed

- `Throttle` counts the requests under a lock shared by every worker of the machine: concurrent requests of one
  client could read the same count and pass the limit (7 to 12 requests out of 5 with several workers).
- `Throttle` answers `500` and logs the error when the cache cannot store the count, instead of letting every
  request through without a limit.

## [1.0.1] - 2026-12-20

### Fixed

- A `JsonTable` no longer gives the id of a deleted row to the next row, like an auto-increment key in SQL: a client
  holding `/v1/products/2` could otherwise read or change a different product after a delete. The deleted id stays
  in the file as `null`; files written before keep working.

## [1.0.0] - 2026-12-20

The first stable version: from now on, a minor release never breaks your code, and 1.x gets bug fixes until
2028-06-20 and security fixes until 2028-12-20. Nothing changes from 0.7 except what is listed below.

### Changed

- `1.x` is the default branch, `main` is `2.x-dev`; 0.x is no longer supported.

### Security

- `Storage::upload()` drops an extension that a web server could run or a browser execute (`.php`, `.phtml`,
  `.phar`, `.html`, `.svg`, `.js`...): a valid image named `shell.php` is stored without extension.

## [0.7.1] - 2026-12-19

### Fixed

- `make:resource` and `make:api` write routes like the skeleton's: a summary on each, the filters and `sort` on
  the list, and rules on several lines past 120 columns. The generated `index()` passes the query to
  `paginate()`, so the list of a new domain filters and sorts.
- `make:api` keeps the `use` lines of the routes file in alphabetical order, so `orbel check` passes right after.
- The example of a response shows the field name for a text field (`"title": "Title"`), a person only for a
  `name` field.
- A 422 says `The request is invalid.`, since the errors can come from the query string too.
- OpenAPI gives the type `string` to a field that only has `in:` (such as `sort`), and the success description
  no longer shows Markdown backticks on `/docs`.

## [0.7.0] - 2026-12-19

### Added

- Validation: `url` (http or https), `date` (`2026-12-31`) and `uuid` rules, described in OpenAPI with the
  formats `uri`, `date` and `uuid`.
- Data: lists filter and sort. `Repository::paginate($page, $input)` keeps the rows whose fields equal the
  query values and sorts by `sort` (`-id` for descending); `$router->resource()` lists accept every field as a
  filter and `sort` on `id` or any field: `GET /v1/products?price=35&sort=-id`. A sort outside those answers 422.
- Data: `Repository::first(['email' => $email])` and `Repository::findMany([1, 2])`, the models keyed by id in
  one read, to include related models without one query per row.
- Routing: query string values of `integer`, `numeric` and `boolean` fields get their types (`?user_id=3`).
- Validation: `unique:users` refuses a value another row of the table already has (`The email field is already
  taken.`); the item being updated (`{id}`) keeps its own value. List filters leave it out.
- Docs: in development (`APP_DEBUG=true`), `GET /docs` is a page to read and try every endpoint, with a Bearer
  token field, and `GET /openapi.json` serves the OpenAPI document. Both answer 404 in production.
- OpenAPI: a response that an action declares as a resource (`UserResource`, or `Paginated` with
  `@return Paginated<UserResource>`) is described with its fields and an example, rendered from a sample model.
- Uploads: a `multipart/form-data` body is validated like JSON, with the `file` and `image` rules (`image` reads
  the real type: JPEG, PNG, GIF or WebP) and `max:2048` in KB; `$input->file('photo')` returns it and
  `Storage::upload($file, 'avatars')` stores it under `storage/uploads/avatars` with a random name. OpenAPI
  describes the form with binary fields, and `/docs` sends files.
- Design first: `orbel make:api openapi.json` turns each resource of an OpenAPI document (`POST /v1/products`
  with a JSON body) into a domain under `src/` and its five routes in `routes/v1.php`, with the rules of the
  body; an existing domain is left as it is. `OpenApi::rules()` reads the rules back from a schema.

### Changed

- Data: `Table` adds `findMany()`, and `paginate()` takes the query; a custom table implements both.

## [0.6.0] - 2026-12-19

### Added

- Log: `Orbel\Log\Logger`, a PSR-3 logger injected as `LoggerInterface`, writes one readable line per message to
  the standard error (shown by `orbel serve` and `orbel logs`): `2026-12-19 21:00:01 INFO User 3 created`.
  `LOG_LEVEL` sets the lowest level written (`debug` by default). Every unexpected error, the cause of a `500`,
  is logged with its file and line, also in production; the development request log goes through it.

- Data: `Repository::get($id)` returns the model or answers `404` with `User 7 does not exist.`, so a
  controller action fits on one line.
- Routing: `{id}` and any `{..._id}` parameter is an integer without `:int`: `/users/{id}`.
- A `POST` action that returns data answers `201 Created`: `store()` returns the resource, no `Json::created()`.
- Data: `create()` and `update()` of a repository take the validated `Input` as is: `create($input)`.
- HTTP: `OPTIONS` on a route answers `204` with `Allow`; `HEAD` answers like `GET` without a body; a `201`
  carries the `Location` of the new item when it has an `id`; `Allow` lists `HEAD` and `OPTIONS` too.
- Names follow one rule each: environment variables are prefixed by their topic (`STORAGE_DRIVER` and
  `STORAGE_PATH`, like `APP_*`, `DB_*` and `SESSION_*`); a command class is named after its command
  (`DbSeedCommand` for `db:seed`); an exception ends in `Exception` (`Orbel\Cache\InvalidKeyException`); the
  development MCP tools are named after their commands (`routes`, `openapi`, `check`); a table pages with
  `paginate()`, like a repository; the read accessors of `Route` start with `get` (`getPath()`, `getVersion()`,
  `getHandlerName()`, `getToolName()`), its fluent setters do not.

### Changed

- Data: `Repository::update()` and `delete()` answer `404` when the id does not exist; `update()` always
  returns the model and `delete()` returns nothing. `make:controller` and `make:resource` generate the short
  form.

- Data: a repository builds its models with `Orbel\Data\Hydrator` (moved from `Orbel\Database`), like
  `Database::select()`: integers, booleans, dates, backed enums and JSON arrays are converted, so a model reads
  the same from a JSON file and from SQL. A missing or wrong field raises `ModelException`.
- Debug: `APP_DEBUG` is ignored unless `app.env` (from `APP_ENV`) is other than `production`; `orbel about`
  reads the same settings.
- `orbel cache:clear` clears the cache of the application.
- `WorkerRunner` reads `MAX_REQUESTS` itself: `public/index.php` is `(new WorkerRunner($app))->run()`.

- Console: `Output::result()` prints the JSON or the text of a command, by `--json`; `Rule::optional()` gives the
  rules of a partial update, shared by `resource()` and `make:resource --eject`.
- Style: every line of `src` and `tests` stays within 120 columns (PER-CS 2.0), checked by CI.

### Removed

- `Orbel\Http\JsonResource`: a resource extends `Orbel\Http\Resource`.
- `orbel new` in the command line of a project: the global `orbel` command creates projects.
- The unused default version of `VersionPolicy`, `RequestId::__toString()` and `Orbel\Validation\Size`.

### Fixed

- `orbel up` is described as starting the API and its services: there is no documentation service.

## [0.5.1] - 2026-12-19

### Security

- `APP_DEBUG=true` is ignored when `APP_ENV=production`: a prototype put online by mistake with the dev
  `.env` no longer shows exception messages and traces.
- Every response carries `X-Content-Type-Options: nosniff`.
- `Storage::table()` refuses a name that is not a plain identifier (such as `../users`), so a JSON table
  can never be written outside `storage/data`.
- Table and column names, and the client's `X-Request-Id`, are matched up to the end of the string: a
  trailing new line is refused.
- CI: a new `Security` job runs `composer audit` and the taint analysis of Psalm on `src/`.

## [0.5.0] - 2026-12-19

### Added

- Database: `orbel migrate:status` lists the SQL files of `database/migrations`, applied (with the UTC
  date) or pending. `orbel make:migration create_orders` creates the next numbered file,
  `database/migrations/0002_create_orders.sql`. Both accept `--json`.
- Data: `ORBEL_STORAGE=database` stores the rows of `$router->resource()` and of repositories in the SQL
  tables of the database (`DB_*` settings) instead of JSON files. A migration creates each table, with an
  integer `id` primary key. The code of the project does not change.
- Console: `orbel make:resource Product --eject` turns `$router->resource('products', $rules)` into code:
  `src/Products/` gets the model, repository, resource and controller of the same five actions, built
  from the rules of the resource, and the command prints the routes that replace the `resource()` line.
  The rows stay where they are.
- Console: `orbel make:resource` now also creates the `update` action and prints its `PATCH` route.
- Data: `Repository::update()` changes the given fields of a model and returns it.
- Session: with `SESSION_COOKIE=true`, `RequireSession` also accepts the `orbel_session` cookie, for
  browsers. `Sessions::cookie($session)` gives its `Set-Cookie` header (`HttpOnly`, `Secure`,
  `SameSite=Lax`), `Sessions::cookie(null)` removes it. A request sent with the cookie that is not `GET`,
  `HEAD` or `OPTIONS` must carry `$session->csrf()` in `X-CSRF-Token`, otherwise `403`. The bearer token
  works as before and needs no CSRF token.
- Testing: `TestClient` reads the cookies of a `Cookie` header.
- Console: `orbel down` and `orbel logs` stop the Docker services and show their logs, as `orbel up`
  starts them; the three pass their options and arguments to `docker compose` (`orbel logs --follow api`).
- Console: `orbel about` shows the versions of Orbel and PHP, the environment, debug, the database
  driver and the number of routes; `--json` for machines.
- Versions: `orbel version:new` starts the next API version, `routes/v2.php`, as a copy of the last one.
  `orbel version:deprecate 1 --sunset=2027-07-01` writes the deprecation in `config/versions.php`, which
  the application reads: each v1 response then carries `Deprecation` and `Sunset`.
- Responses: `Resource`, the base class of a resource. It receives the model, so a resource only writes
  `toArray()`, where `$this->email` reads the property of the model (typed for PHPStan by
  `@extends Resource<User>`; `$this->model` is the model itself). `UserResource::make($user)` wraps one
  model, `UserResource::collection($models)` a list or a page, which keeps its pagination.
  `JsonResource` keeps working.
- Testing: `Orbel\Testing\TestCase`, the base class of project tests. Each test gets a fresh application with
  an empty storage folder, and `$this->get()`, `post()`, `patch()` and `delete()` send requests to it. The
  assertions of `TestResponse` chain: `assertStatus()`, `assertOk()`, `assertCreated()`, `assertNoContent()`,
  `assertNotFound()`, `assertUnprocessable()`, `assertJson()`, `assertJsonPath('data.email', ...)` and
  `assertHeader()`.

- Data: `orbel db:seed` runs the files of `database/seeds`, in name order, through the storage of the application
  (JSON or SQL): `$seed->table('users', 10, fn(Fake $fake): array => ['name' => $fake->name()])`. `Fake` gives
  simple values (`name()`, `email()`, `word()`, `sentence()`, `number()`, `boolean()`, `date()`, `pick()`), the
  same on every run. `--json` for machines.

- Http: every response carries `X-Request-Id`: the id sent by the client when it is a safe token (64 letters,
  digits, `.`, `_` or `-` at most), a new random id otherwise. A controller receives it as a `RequestId`
  argument, and `Cors` exposes the header.
- Http: with `APP_DEBUG=true`, the server writes one line per request on `stderr`, such as
  `19:40:01 GET /v1/users 200 3.1 ms 9f2c1ab3e4d5f607`, without the query string. `$app->log(new RequestLog($file))`
  writes them elsewhere.

- Http: `GET /health` (and `HEAD`) answers `200` with `{"data": {"status": "ok"}}` and `Cache-Control: no-store`,
  before the global middleware, so probes of load balancers and containers are never throttled nor refused.

### Changed

- Console: `orbel make:test` writes `$this->get('/v1/products')->assertOk()`.
- Console: `ComposeCommand` replaces `UpCommand`.
- Console: `orbel make:resource` writes resources that extend `Resource`, and controllers that use
  `make()` and `collection()`.
- CI: PHPStan now fails on a function of `src/` longer than 30 lines, with more than 4 parameters, a cyclomatic
  complexity above 10 or a nesting deeper than 3, and on a file longer than 300 lines. The new `Coverage` job
  fails under 90 % of covered lines, the `Duplication` job on a duplicated block of `src/`.

## [0.4.1] - 2026-12-19

### Fixed

- `orbel` and `Application::VERSION` report the installed version again (0.4.0 still said 0.3.0).

## [0.4.0] - 2026-12-19

### Added

- AI: `orbel ai:install` copies the skills of `.ai/skills` to `.claude/skills` and `.agents/skills`,
  the folders that AI coding agents read. Run it again after a skill changes: it replaces the copies.

## [0.3.0] - 2026-12-19

### Added

- MCP: `orbel mcp` starts the development MCP server on stdio, for the AI agents that write a project.
  Its tools `list-routes`, `openapi` and `run-check` return what `orbel routes`, `orbel openapi` and
  `orbel check` print with `--json`. Declare it in the project's `.mcp.json` with the command
  `vendor/bin/orbel mcp`.
- MCP: `->mcp()` exposes a route as a tool of the MCP endpoint `POST /mcp` (Streamable HTTP, JSON
  responses). The tool takes the path parameters and the fields of the rules, runs the route with the
  headers of the MCP request (its middleware and validation included) and returns its response; an
  error status is a tool error. `GET` routes are marked read-only. `$router->resource(...)->mcp(['index', 'show'])`
  exposes some actions of a resource. `orbel routes --json` tells which routes are exposed.
- Console: `orbel make:controller`, `make:middleware`, `make:command` and `make:test` create one class
  at its place (`src/Orders/OrderController.php`, `src/Http/`, `src/Console/`, `tests/Feature/`), ready
  for `orbel check`. A project lists its own commands in its `composer.json`, under
  `extra.orbel.commands`, as packages do.

## [0.2.3] - 2026-12-19

### Fixed

- `orbel` and `Application::VERSION` report the installed version again (0.2.2 still said 0.2.1).

## [0.2.2] - 2026-12-19

### Added

- Cache: `Cache` implements PSR-16 with one file per key in `storage/cache`, shared by every worker.
  A controller or a service asks for `Cache` (or `CacheInterface`); `remember($key, $ttl, $compute)`
  computes a value once. `orbel cache:clear` empties it.
- CORS: the `Cors` middleware answers preflight requests and adds the CORS headers to every response,
  errors included. `$app->middleware(Cors::class)` allows any origin; `new Cors(['https://app.example.com'])`
  allows a list.

### Changed

- Global middleware run before the route is matched and receive the `404`, `405` and `422` responses.
  Route middleware are unchanged.
- OpenAPI: `orbel openapi` prints the OpenAPI 3.1 document of the routes (`--output=public/openapi.json`
  writes it): path and query parameters, JSON bodies from the rules, `201`, `204`, `404` and `422`
  responses. The title and version come from `app.name` and `app.version`.
- `orbel serve` serves the API with PHP alone, without Docker (`--host`, `--port`, default `127.0.0.1:8000`).
- `orbel make:resource Product name:string price:float` creates the domain `src/Products/` (model,
  repository, resource, controller with `index`, `show`, `store`, `destroy`) and prints its routes.
- Session: `Sessions::start($data)` returns a `Session` with an opaque token for
  `Authorization: Bearer <token>`; the `RequireSession` middleware answers `401` without a valid token
  and injects the `Session` into the controller; `Sessions::end()` logs out. Only a SHA-256 hash of
  the token is stored, in the cache, for `SESSION_LIFETIME` seconds (2 hours by default).
- A controller receives any request attribute named after its class, as it receives a service.
- Rate limiting: the `Throttle` middleware allows 60 requests per minute and per IP address by default
  (`new Throttle($cache, 120, 60)` for another limit), answers `429` with `Retry-After` beyond it and
  adds `RateLimit-Limit`, `RateLimit-Remaining` and `RateLimit-Reset` to every response.

## [0.2.1] - 2026-12-18

### Added

- Pagination: a controller asks for `Page $page` (`?page=2&per_page=20`, 100 at most) and returns
  `Paginated`, rendered as `{"data": [...], "meta": {"page", "per_page", "total", "last_page"}}`.
  `Repository::paginate($page)` returns one page of models, ordered by id.
- Resources in one line: `$router->resource('products', $rules)` serves a paginated list, show,
  validated create, partial update and delete, stored in `storage/data/products.json`.
  `only: ['index', 'show']` keeps a subset of the actions.
- Database: `Database` runs prepared SQL on PDO (SQLite, MySQL, PostgreSQL, from `DB_*` in `.env`),
  with `select`, `find`, `first`, `all`, `insert`, `update`, `delete`, `paginate` and `transaction`.
  Rows become typed objects when a class is given (ints, bools, dates, enums, JSON).
- `orbel migrate` applies the new `database/migrations/*.sql` files, each in a transaction.

## [0.2.0] - 2026-12-18

### Added

- Package commands: `orbel` runs the commands that installed packages list under `extra.orbel.commands` in their `composer.json`

## [0.1.0] - 2026-12-18

### Added

- Versioned routing: `routes/v{n}.php` files under a `/v{n}` prefix, typed parameters
  (`{id:int}`, `slug`, `uuid`, `string`), groups, O(1) static matching, 404 and 405 with `Allow`.
- Version resolution from the `Accept-Version` header, and `Deprecation` (RFC 9745) and `Sunset`
  (RFC 8594) headers for deprecated versions.
- Validation declared on the route (`required`, `nullable`, `string`, `integer`, `numeric`,
  `boolean`, `array`, `email`, `min`, `max`, `in`), with 422 errors listing every failing field.
- JSON responses in a single `{"data": ...}` envelope, `JsonResource`, 201 and 204 helpers.
- `Repository`: stores a model in a JSON table named after it (`User` in `storage/data/users.json`,
  or under `ORBEL_STORAGE_PATH`), with `find`, `create` and `delete`. A project repository only
  names its model.
- Errors rendered as `application/problem+json` (RFC 9457); internal details hidden outside debug.
- PSR-15 middleware per application and per route.
- PSR-11 container with autowiring by type and circular dependency detection.
- Configuration from `config/*.php` and `.env`.
- FrankenPHP worker runner, with a single-request fallback for other SAPIs.
- In-memory HTTP test client.
- `orbel` CLI: `new`, `up`, `check`, `routes`, with `--json` output.
- Strict quality gate from the first commit: PHPStan level max with strict rules and no baseline,
  PHP-CS-Fixer (PER-CS 2.0), PHPUnit, CI on PHP 8.2 to 8.5.

[Unreleased]: https://github.com/orbelhq/php-framework/compare/v4.0.0-rc.1...HEAD
[4.0.0-rc.1]: https://github.com/orbelhq/php-framework/compare/v3.8.2...v4.0.0-rc.1
[3.8.2]: https://github.com/orbelhq/php-framework/compare/v3.8.1...v3.8.2
[3.8.1]: https://github.com/orbelhq/php-framework/compare/v3.8.0...v3.8.1
[3.8.0]: https://github.com/orbelhq/php-framework/compare/v3.7.2...v3.8.0
[3.7.2]: https://github.com/orbelhq/php-framework/compare/v3.7.1...v3.7.2
[3.7.1]: https://github.com/orbelhq/php-framework/compare/v3.7.0...v3.7.1
[3.7.0]: https://github.com/orbelhq/php-framework/compare/v3.6.0...v3.7.0
[3.6.0]: https://github.com/orbelhq/php-framework/compare/v3.5.1...v3.6.0
[3.5.1]: https://github.com/orbelhq/php-framework/compare/v3.5.0...v3.5.1
[3.5.0]: https://github.com/orbelhq/php-framework/compare/v3.4.0...v3.5.0
[3.4.0]: https://github.com/orbelhq/php-framework/compare/v3.3.0...v3.4.0
[3.3.0]: https://github.com/orbelhq/php-framework/compare/v3.2.0...v3.3.0
[3.2.0]: https://github.com/orbelhq/php-framework/compare/v3.1.0...v3.2.0
[3.1.0]: https://github.com/orbelhq/php-framework/compare/v3.0.0...v3.1.0
[3.0.0]: https://github.com/orbelhq/php-framework/compare/v2.2.0...v3.0.0
[2.2.0]: https://github.com/orbelhq/php-framework/compare/v2.1.0...v2.2.0
[2.1.0]: https://github.com/orbelhq/php-framework/compare/v2.0.1...v2.1.0
[2.0.1]: https://github.com/orbelhq/php-framework/compare/v2.0.0...v2.0.1
[2.0.0]: https://github.com/orbelhq/php-framework/compare/v1.2.0...v2.0.0
[1.2.0]: https://github.com/orbelhq/php-framework/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/orbelhq/php-framework/compare/v1.0.4...v1.1.0
[1.0.4]: https://github.com/orbelhq/php-framework/compare/v1.0.3...v1.0.4
[1.0.3]: https://github.com/orbelhq/php-framework/compare/v1.0.2...v1.0.3
[1.0.2]: https://github.com/orbelhq/php-framework/compare/v1.0.1...v1.0.2
[1.0.1]: https://github.com/orbelhq/php-framework/compare/v1.0.0...v1.0.1
[1.0.0]: https://github.com/orbelhq/php-framework/compare/v0.7.1...v1.0.0
[0.7.1]: https://github.com/orbelhq/php-framework/compare/v0.7.0...v0.7.1
[0.7.0]: https://github.com/orbelhq/php-framework/compare/v0.6.0...v0.7.0
[0.6.0]: https://github.com/orbelhq/php-framework/compare/v0.5.1...v0.6.0
[0.5.1]: https://github.com/orbelhq/php-framework/compare/v0.5.0...v0.5.1
[0.5.0]: https://github.com/orbelhq/php-framework/compare/v0.4.1...v0.5.0
[0.4.1]: https://github.com/orbelhq/php-framework/compare/v0.4.0...v0.4.1
[0.4.0]: https://github.com/orbelhq/php-framework/compare/v0.3.0...v0.4.0
[0.3.0]: https://github.com/orbelhq/php-framework/compare/v0.2.3...v0.3.0
[0.2.3]: https://github.com/orbelhq/php-framework/compare/v0.2.2...v0.2.3
[0.2.2]: https://github.com/orbelhq/php-framework/compare/v0.2.1...v0.2.2
[0.2.1]: https://github.com/orbelhq/php-framework/compare/v0.2.0...v0.2.1
[0.2.0]: https://github.com/orbelhq/php-framework/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/orbelhq/php-framework/releases/tag/v0.1.0
