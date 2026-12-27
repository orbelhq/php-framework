# Architecture

This page explains how the core is organized: what each module does, where it lives and how to extend
it. Read it before your first change. The rules a change must follow are in [CONTRIBUTING.md](CONTRIBUTING.md).

## The life of a request

```text
public/index.php (project)
  └─ WorkerRunner               one loop per FrankenPHP worker
      ├─ GlobalRequest          the PSR-7 request of the PHP globals; `400` when it cannot be read
      └─ Application::handle
          └─ Dispatcher         the id of the request, its line in the log
              └─ Responder      answers every error with `Failures`
                  ├─ EntryPoints    `400` to a malformed `Host`, `/health`, `/ready`, `421` to another host, `/docs` and `/openapi.json` in debug
                  ├─ Pipeline       the middlewares of `$app->use()`, such as `Cors`, and the `throttle()`
                  │   └─ McpEndpoint       `POST /mcp`, when a route is a tool; any other request goes on
                  │       └─ RouteHandler  finds the route, `404` or `405`; answers every error below
                  │           └─ Pipeline  the middlewares of the route and of its groups
                  │               └─ EndpointHandler  reads the params and calls the handler
                  └─ HttpSemantics  `Cache-Control`, security headers, `ETag` and `304`, gzip
```

`Application::open($folder)` builds the API once per worker. It reads `.env`, builds the services, then calls the
function that `bootstrap/app.php` returns, what the project adds, and serves the domains. `Domains` finds them by the
names of the files of `src/`: each folder is a `ServedDomain`, opened once with its `Entry` of each version, its
`OrderModule` or else its `UserRoutes`. A version without an entry keeps the one before. The start stops on a file that
would be left out without a word: two entries of a version, or a controller without an entry. Every route is prepared
there: `Action` reads the types of its handler, and stops the start on a type that no request can give, a path declared
twice or a contract that says less than the handler answers. No reflection is left for a request.

`Wiring` builds the objects above with the first request, when `bootstrap/` has set the services and declared the routes.
Each constructor names what its class uses, and none asks the container during a request; only `RouteHandler` has it, for
the middlewares that a route names by their class. A service that can fail to be built, such as the database, is built by
its first use: `/health` answers without it. `services()` refuses to replace a service that something already uses, and
would keep.

`Ports` reads the constructors behind the routes when a worker starts, and stops it on an interface that has no service:
it names the interface and the class that needs it. It stops it too when one of them, or a handler, names the `Container`
or the `Application`. It builds nothing. Under PHP-FPM it would cost every request, so the first request that needs the
service fails there.

Nothing is kept between two requests except these services, read-only once the worker serves traffic. The
`RequestLogger` around the logger, that of Orbel or of the project, holds the id of the current request until it ends,
and the `Database` opens its connection again when the server closed it.

### Finding the route

`RouteTree` is a tree of segments. A search reads the path one segment at a time: it costs the length of the path, not
the number of routes. Each segment is decoded once; one that holds a `/`, a control character, `.` or `..` matches
nothing. A literal wins over a parameter, whatever the order of declaration. The path is found before the method, so a
known path answers `405` with `Allow` to another method, and `204` with `Allow` to `OPTIONS`. `Accept-Version: 2` serves
`/v2/users` under `/users`, and never changes a path that has a route.

### Answering

What a handler returns decides the response, in `EndpointHandler`:

| Return value | Response |
| --- | --- |
| A `Response`, or a list of them | `200` with `{"data": ...}` |
| A `Page` | `200` with `{"data": [...], "meta": {...}}` |
| A `Created` | `201` with `{"data": ...}` and its `Location` |
| Nothing (`void`) | `204` |
| A PSR-7 `ResponseInterface` | Sent as it is |

A stored model is never an answer: the start refuses a handler that returns one, and `EndpointHandler` a page of them.

`HttpSemantics` finishes every response by the HTTP RFCs and keeps any of these headers a response already has:

| Rule | Behaviour |
| --- | --- |
| Caching (RFC 9111) | `Cache-Control: no-cache`; `private, no-cache` for a request with `Authorization` or the session cookie; `no-store` for a `401`. `Route::cache(3600)` gives `max-age=3600` to a `200` instead, `private` for the same requests |
| Validators (RFC 9110 §8.8, §13) | A `200` to `GET` or `HEAD` has a strong `ETag`, the first 128 bits of the SHA-256 of its body in base64url, or the version that `Response::etag()` names; a matching `If-None-Match` answers `304` without a body. A `201`, a `PUT` or a `PATCH` that answers what a `GET` of the resource answers has the same `ETag`. A `200` to a `POST` has one only when its response names its version (`Validators`) |
| Compression (RFC 9110 §12.5.3) | A JSON or text body says `Vary: Accept-Encoding`; one of 1 KB or more is gzipped when `Accept-Encoding` takes gzip, and its `ETag` ends with `-gzip` |
| Security (OWASP) | `X-Content-Type-Options: nosniff`, `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'`, `Referrer-Policy: no-referrer` |
| Inert bodies | HTML or XML leaves only under a `Content-Security-Policy` whose scripts are its own; otherwise `500` (`InertBody`) |

A write based on an older version (RFC 9110 §13.1) is refused where the row is held: a handler asks for a
`Precondition`, and gives `$condition->on(UserResponse::of(...))` to its service. The service runs it on the row that
its transaction has locked, so of two writes with the same `If-Match`, the second gets `412`. A model
with a version of its own gives it, `$condition->version($order->version)`, and its response names it too, `->etag()`.
A use case that compares the version itself takes it from `$condition->expectedInt()` or `expectedString()`.
A write whose handler takes no `Precondition` answers `412` to an `If-Match` or an `If-None-Match`, before it runs: the
client would believe that it was checked. A handler that takes one and never compares the `If-Match` sent is a fault of
the code, a logged `500`. A route with `->requirePrecondition()` answers `428` to a request without one (RFC 6585).

### Storing

Orbel has no ORM. It gives the connection, the transaction and the migrations; a library stores the models. By default
it is Doctrine ORM, through the package `orbel/doctrine`, which `make resource` writes for. Any other one runs on the
public methods of `Database`, with a savepoint for a transaction of its own. A `#[Model]` marks what is stored, so that
no route answers it.

A write is one transaction: the service holds the row, applies the check or the rule of the model, then writes. `SELECT
... FOR UPDATE` holds the row on PostgreSQL and MySQL; SQLite takes the lock of the file when the transaction begins.
The service looks for a unique value before the write, to name its field in a `422`. The constraint of the table catches
a race, with `409`: `DatabaseFailure` finds the error of the database under those of the library.

SQLite is the default, `DATABASE_URL` names PostgreSQL or MySQL, and the same tests run on the three
(`tests/Contracts`). A name is checked as a plain identifier and quoted by `Database::identifier()`; a value is always
bound.

`DATABASE_READ_URL` names a replica, for the projects that want one. Nothing goes there by itself, as a replica is a
little late: `$database->replica()` asks for it, and reads the main database without that setting. `ReplicaConnection` refuses every write in both cases, and reads inside the transaction that the main database
has open. The session of a real replica only reads, so the server refuses a write hidden in a `select()`, a fault of the
code that answers `500`. Sessions, counters, idempotency keys and migrations stay in the main database, and `/ready`
does not check the replica: every instance shares it, and would stop writing with it.

When another server takes the place of the main one, the old connection still answers, and refuses the writes. So a
worker asks its connection, before each request, whether the server takes them. While it does not, the worker tries
another one, once a second at most, until the address leads to the new server. Meanwhile a write answers `503` with
`Retry-After`, the old connection serves the reads, and `/ready` stays `200` with `"database": "read_only"`. Each worker
that answers `/ready` tells the log when that changes; under PHP-FPM, each call does while the database only reads.

A file of SQLite takes one write at a time, and its lock keeps no order: a write that waits for it sleeps, for up to
100 ms, while others take it again and again. The workers share no memory, but they share the disk. So a transaction, or
a statement alone that writes, first waits for the lock of `<database>-turn` (`Turns`), where the kernel wakes it. It is
then alone to ask SQLite, and lets the next one in as soon as its transaction is open. When that one ends, it writes a
byte in the pipe `<database>-bell` (`Bell`), which wakes the one that asks. After the `busy_timeout` of the connection,
5 seconds, a write answers `503` with `Retry-After`.

The lock of SQLite still guards the data. A process that dies leaves its turn, and a lost ring costs 10 ms. Every worker
and command that opens the file on the same machine takes turns; the kernel wakes all those that wait, so the order is
close, not strict. A program that writes without Orbel, a script (`runScript()`), a `VACUUM` and a `PRAGMA` wait for
SQLite alone. PostgreSQL, MySQL and a database in memory have no turns.

### A request that is sent twice

`Route::post(...)->idempotent()` runs `Idempotency` inside the middlewares of the route: a client is signed in before it
gets an answer kept for it. The row of `idempotency_keys` is named by a hash of the `Actor` (or else of the
`Authorization` header), the method, the path and the key.

1. `Keys::claim()` stores the row, committed at once, for a lease of 60 seconds: the same request answers `409`, with
   what is left of the lease in `Retry-After`. An answer that was kept is given again with `Idempotent-Replayed: true`.
2. `Keys::keep()` opens the transaction of the handler, and holds the row in it. The answer is written there, beside
   what the handler writes: a crash leaves both or none.
3. An exception or a `5xx` rolls all of it back and gives the key up. After a crash, the end of the lease does.

A handler that outlasts its lease still holds its row: another request waits for it on the lock, then reads its answer,
or gets a `503` when the wait is too long, 5 seconds on SQLite.

`orbel make migration idempotency` writes the table. Without it, a worker does not start, and `GET /ready` answers `500`:
PHP-FPM starts the API again for each request, and checks the table there only.

## Modules

Each folder of `src/` is a module with one namespace (`Orbel\Routing`, `Orbel\Http`...). `orbel.modules` in
`phpstan.neon.dist` lists the modules that each one uses; `ModuleDependencyRule` refuses any other use, `LayoutTest`
a line that no code needs any more, and `ProjectSettings` a cycle in that map. `Foundation` wires the others together.

| Module | Role | Start reading at |
| --- | --- | --- |
| `Foundation` | Builds the API and runs the request flow above | `Application`, `Wiring`, `Dispatcher` |
| `Routing` | Routes and groups as values, the tree of the paths, what a handler takes and answers, versions, the OpenAPI document | `Route`, `Action`, `RouteTree`, `OpenApi` |
| `Validation` | The input of a route as a class: a type per property, a rule per attribute, every wrong field in one `422` | `Params`, `Rule`, `ParamsReader` |
| `Http` | The JSON of a model, `201`, `If-Match`, errors as problem details (RFC 9457), entity tags, the end of a version, trusted proxies. It knows no database | `Response`, `Created`, `ProblemDetails` |
| `Codec` | JSON and dates, written and read one way everywhere. It uses no other module | `Json`, `Date` |
| `Domain` | What a business rule says without naming HTTP: its refusals | `RefusedException`, `TakenException` |
| `Data` | The mark of a model, a page of a list, fake rows for the seeds | `Model`, `Page`, `PageRequest`, `Seeder` |
| `Database` | SQL, always bound, on a connection that each request of a worker checks, and leaves when its server takes no write, and whose statements it limits (`DATABASE_TIMEOUT`); the replica of `DATABASE_READ_URL`; migrations. PDO speaks to SQLite and MySQL, and the extension `pgsql` to PostgreSQL: PDO has no limit on the answer of a frozen server. `Dialect` alone knows what differs between SQLite, PostgreSQL and MySQL; `Turns` orders the writes of SQLite | `Database`, `Driver`, `Dialect`, `DatabaseUrl`, `Turns`, `Migrator`, `MigrationLock` |
| `Idempotency` | The answer of a `POST` or a `PATCH` that its client sends twice, kept in the transaction of its writes | `Idempotency`, `Keys` |
| `Session` | Opaque bearer tokens, or the session cookie with a CSRF token; only their hash is stored | `Sessions`, `SessionStore`, `RequireSession` |
| `Throttle` | A middleware that limits each client | `Throttle` |
| `Cors` | A middleware that takes the calls of other origins | `Cors` |
| `Cache` | A PSR-16 cache in files, shared by the workers of the machine, with exact counters; the same counts in the database, for several machines | `Cache`, `Counter`, `BoundedCounter`, `DatabaseCounter` |
| `Filesystem` | File operations that raise an exception naming the path, the files that clients sent | `Files`, `Uploads` |
| `Config` | `.env` and the process environment | `Env` |
| `Log` | A PSR-3 logger, one line per message on the standard error, as text or as JSON; the id of a request and of its trace, in the lines of any logger. `SqlMessage` hides the values that a database quotes | `Logger`, `LogFormat`, `RequestLogger`, `RequestId` |
| `Container` | A PSR-11 container that builds a class from the types of its constructor | `Container` |
| `Mcp` | The JSON-RPC messages of the Model Context Protocol, whatever the transport | `Server`, `Tools` |
| `Console` | The `orbel` command line; `Templates/` holds the files of `make resource` | `Kernel`, `CommandList`, `ResourceFiles` |
| `PHPStan` | The rules of the Orbel limits, loaded by `extension.neon` here and in every project, never by a running API | `FunctionSizeRule`, `RoleRule`, `TablesRule`, `PureRule` |
| `Testing` | The base class of the tests of a project: an API of its own for each test, called without a server, on a database that only the tests use | `TestCase`, `TestDatabase` |

Other folders:

| Folder | Content |
| --- | --- |
| `bin/orbel` | Entry point of the command line, installed in a project's `vendor/bin` |
| `stubs/` | Declarations for static analysis only (`frankenphp_handle_request()` and its `RequestBodyException`), read by `extension.neon` |
| `extension.neon` | The PHPStan configuration of the Orbel rules, included by the core and by projects |
| `php-cs-fixer.php` | The code style of the core and of every project, with which `orbel check` runs PHP-CS-Fixer |
| `.githooks/` | The pre-commit hook runs `orbel check`, the pre-push hook `composer check`; `composer install` enables them |
| `tests/Unit/<Module>` | One test class per class or behaviour, mirroring `src/` |
| `tests/Feature` | Full requests through `Application`, on the small shop of `tests/Fixtures/Shop` |
| `tests/Contracts` | What a table and a migration do on every database, run on SQLite by `tests/Unit` |
| `server-tests` | The same contracts on PostgreSQL and MySQL, run by the `Database servers` job of the CI. One test makes the server refuse the writes for a moment: use a server of your own, whose user of MySQL has `SYSTEM_VARIABLES_ADMIN` |
| `server-tests/Postgres` | The driver of PostgreSQL on a real server, frozen too, run by the jobs `Database servers`, `Coverage` and `Mutation` of the CI: `POSTGRES_URL=postgres://user:password@host:5432/name vendor/bin/phpunit --testsuite Postgres` |

## The domains of a project

A domain is a flat folder, `src/Users`, with a file per role. Its name says its role, and `RoleRule` holds it there:

| Role | Holds | Uses |
| --- | --- | --- |
| `UserRoutes` | The list of its routes | The controller, the response |
| `UserController` | What each route takes and answers | The service, the params, the response |
| `CreateUserParams`, `UpdateUserParams`, `ListUsersParams` | The input, with its rules | Nothing |
| `UserService` | The use cases, the only way in for another domain | The model, the params, the storage |
| `User` | What is stored, and its business rules | `Orbel\Domain` |
| `UserResponse` | The JSON, the public contract | The model |

Storage stays in the service, and HTTP in the controller. Another domain and the seeds use the service, its params and
the model. Doctrine is storage too, but for the attributes and the collections of a model. `make resource` and `make api`
write this layout, with the package `orbel/doctrine`. A class of any other name, such as an enum, a query or the
client of another API, sits beside them. A service and a controller are `readonly` (`ReadonlyRule`): a worker shares
them between the requests.

`RoleRule` reads the names of a file. `TablesRule` reads the whole project, and refuses what a name does not show: a table
that a value gives (`HeldCollector`), or a class between the controller and the database (`PartCollector`, `Leads`). A
class without a role that opens the tables belongs to the service. `Storage` lists what reaches a database, and
`DatabaseClasses` finds the wrappers that it does not know.

A domain with rules of its own weight may be written in layers instead, and `RoleRule` holds them the same way:

| Layer | Holds | Uses |
| --- | --- | --- |
| `Orders\Domain` | Entities, values, errors and ports | Itself |
| `Orders\Application` | The use cases, one class each | `Domain`, the use cases of another domain |
| `Orders\Infrastructure` | The adapters of the ports: SQL, the clients of other APIs | `Domain`, `Application`, the storage |
| `Orders\Interfaces` | The routes, the controller, the params and the responses | `Application`, `Domain` |
| `Orders\OrderModule` | `register()`: binds each port to its adapter, gives the errors a status, declares the routes | All of them |

A layer `Domain` uses nothing but itself and the values of PHP, and so do the namespaces that `orbel.pure` lists in
`phpstan.neon.dist`: `PureRule` refuses the classes of Orbel, of a PSR or of PDO there, `PureCallRule` the functions that
reach a file, a server or a setting, and `ProjectSettings` a namespace that holds no code.

## Extending the core

Each entry names the file to change and the test to add with it.

### A parameter of a path

`Segment` holds the kinds of a parameter: `{name}`, `{id:int}` and `{key:uuid}`. Add a kind to `KINDS`, to `takes()` and
to `schema()`, then cover it in `tests/Unit/Routing`.

### A validation rule

A rule is an attribute that implements `Orbel\Validation\Rule`: `refusal()` says what the value must be, `schema()` its
JSON Schema. A project adds its own the same way, without touching the core. For `make api` to write it, add its keyword
to `SchemaKeywords` and `PropertySchema` (`src/Console`). Cover it in `tests/Unit/Validation`.

### The type of a field

`TypeNames::TYPES` (`src/Validation/Types`) gives a `ValueType` to each PHP type that a property may have.

### An argument of a handler

`Action::argument()` finds what each parameter of a handler takes, at the start: a parameter of the path by its name;
the `Params`, `PageRequest`, `Precondition` or request by their type; then what a middleware put in the request under
its class, as `RequireSession` does with the `Session`; then a service of the container.

### A tool for an AI agent

A route with `->mcp()` is a tool of `POST /mcp`, named after its operation (`get_v1_users_id`). A call is a request to
the route with the headers of the message, so its guards and its checks run as for any other request. The middlewares of
`$app->use()` have run around the message, whose path is `/mcp`: guard some of the routes with a group, never by their
path. `/mcp` takes `application/json` only (`415`), and answers `403` to an `Origin` other than its own host, or whose host
is neither this computer nor in `APP_HOSTS`. Cover a change in `tests/Feature/McpTest.php`.

The server speaks the version 2026-07-28 of the protocol, whose requests each carry their version, and those before it,
which start with `initialize`: `ProtocolVersion` holds what differs. It names itself after `APP_NAME` and `APP_VERSION`.

### An error answered to the client

A business rule throws `RefusedException` (`409`), `NotFoundException` (`404`) or, for a taken value, `TakenException`
(`422`), of `Orbel\Domain`. None names a status, so the same rule serves a route, a tool and a command. An error of the
request itself is an `HttpException`. `Failures` turns them into `application/problem+json`. Any other exception is
logged and answered `500`, with its message only in debug, and an outage of the database `503` (`Outage`).
`DatabaseFailure` finds the error of the database under those of a library, such as an ORM: a unique value or a foreign
key that refuses the change is `409`.

A domain that imports nothing of Orbel throws its own exceptions: `$app->problems([OrderClosed::class => 409])` gives
them a status, or a `Problem` with its `type` and its `title`. An `HttpException` gives its own to
`withExtensions()`. A `401` always has a `WWW-Authenticate`, `Bearer` by default, and a `405` without `Allow` is a fault
of the code.

### Middleware

Middlewares are plain PSR-15 classes: `$app->use()` around every route, `->use()` on a route or a group. A class name is
built by the container. A feature that most projects need (CORS, a limit per client) lives in its own module.

### A command

A command implements `Orbel\Console\Command` and joins `CommandList`. A package, or the project itself, lists its own in
its `composer.json`; each is built with the path of the project:

```json
{
    "extra": {
        "orbel": {
            "commands": ["Vendor\\Package\\InstallCommand"]
        }
    }
}
```

Every command answers `--json`, so that tools and AI agents can read its output. `CommandList::tools()` holds those that
`orbel mcp` also serves.

### A limit or a rule of the code

The limits are the constants of `FunctionSizeRule` and `FileSizeRule`, the vague words those of `VagueName`, the bypasses
those of `Bypasses` and the settings of PHPStan those of `PhpstanConfig` (`src/Console`). A limit is
never raised. Add a rule to `src/PHPStan`, register it in `extension.neon`, and cover it in
`tests/Unit/PHPStan` with code to refuse in a `.phps` file of `tests/Fixtures/PHPStan`.

### A new module

Open an issue titled `RFC: ...` first (see [CONTRIBUTING.md](CONTRIBUTING.md)). Once it is accepted,
create `src/<Module>` with its namespace, its tests in `tests/Unit/<Module>`, a line in the
modules table above and a line in the features table of [README.md](README.md).
