# Architecture

This page explains how the core is organized: what each module does, where it lives and how to extend
it. Read it before your first change. The rules a change must follow are in [CONTRIBUTING.md](CONTRIBUTING.md).

## The life of a request

```text
public/index.php (project)
  └─ WorkerRunner            Foundation: one loop per FrankenPHP worker, logs each request in debug
      ├─ GlobalRequest          Foundation: the PSR-7 request of the PHP globals; `400` when it cannot be read
      └─ Application::handle Foundation: catches every error and renders it as problem details
          ├─ Hosts                    Foundation: `421` to a `Host` that is not this computer or in `APP_HOSTS`: always in
          │                           debug, with `APP_HOSTS` only otherwise; `/health` answers any
          ├─ ApiDocs                  Foundation: `GET /docs` and `/openapi.json`, in development only
          ├─ VersionPolicy::resolve   Routing: `Accept-Version` header → `/vN` path
          ├─ Pipeline                 Foundation: global middleware (PSR-15), such as `Cors`
          │   ├─ McpEndpoint          Foundation: `POST /mcp` (JSON, same origin), each tool call runs the global middleware again
          │   └─ RouteDispatcher      Foundation: renders every error below as problem details
          │       ├─ Router::match            Routing: finds the route, or throws 404 / 405
          │       └─ Pipeline                 Foundation: route middleware (PSR-15), then `IfMatch` (412)
          │           └─ RouteHandler         Foundation: reads the query or the JSON body (415 for any other declared type)
          │               └─ ControllerInvoker Foundation: validates the input, builds the arguments, calls the controller
          ├─ VersionPolicy::announce  Routing: `Deprecation` and `Sunset` on every response of a deprecated version
          └─ HttpSemantics::finish    Foundation: `Cache-Control`, security headers, `ETag` and `304`, gzip
```

`Application::create($basePath)` builds the application once per worker: it reads `.env` and `config/*.php`,
registers them in the container, then loads every `routes/v{n}.php` file, then each file of `routes/v{n}/` by
name, under the `/v{n}` prefix. Each of these files returns a function, called with the `Env` or the `Router`
(`PhpFile`). Nothing is kept between two requests except these services, which are read-only once the worker
serves traffic; the `Logger` holds the id of the current request until it ends, and the `Database` opens its
connection again when the server closed it.

What a controller returns decides the response, in `RouteHandler`:

| Return value | Response |
| --- | --- |
| A `ResponseInterface` | Sent as is |
| `null` (a `void` action) | `204 No Content` |
| Anything else (a `Resource`, an array, a scalar) | `201` for a `POST` (with `Location` when it has an `id` and a `GET` route answers `<path>/<id>`), `200` otherwise, with `{"data": ...}` |

`HEAD` runs the `GET` route and drops the body; `OPTIONS` answers `204` with `Allow`; a known path with
another method answers `405` with `Allow`.

`HttpSemantics` finishes every response by the HTTP RFCs and keeps any of these headers a response already has:

| Rule | Behaviour |
| --- | --- |
| Caching (RFC 9111) | `Cache-Control: no-cache`; `private, no-cache` for a request with `Authorization` or the session cookie; `no-store` for a `401` |
| Validators (RFC 9110 §8.8, §13) | A `200` to `GET` or `HEAD` has a strong `ETag`, the first 128 bits of the SHA-256 of its body in base64url; a matching `If-None-Match` answers `304` without a body |
| Writes based on an older representation (RFC 9110 §13.1.1) | `IfMatch`: a `PUT`, `PATCH` or `DELETE` with `If-Match` runs the `GET` of the same path first, as a `GET` request would, and answers its `401`, `403` or `422`, or `412` unless its `ETag` matches. The `GET`, the check and the write run under the lock of the resource in `storage/cache/locks`, shared by the workers of the machine: of two writes with the same `ETag`, the second is checked against what the first wrote. Servers that share no storage folder register a `Lock` that they all reach in `bootstrap/app.php`. Without one, or in an application that registers no `Lock`, only a condition in the storage write itself, such as a version compared in the same statement, refuses the second |
| Compression (RFC 9110 §12.5.3) | A JSON or text body of 1 KB or more is gzipped when `Accept-Encoding` takes gzip, with `Vary: Accept-Encoding`; its `ETag` ends with `-gzip` |
| Versions | `Vary: Accept-Version` on a path without `/vN` |
| Security (OWASP) | `X-Content-Type-Options: nosniff`, `Content-Security-Policy: default-src 'none'; frame-ancestors 'none'`, `Referrer-Policy: no-referrer` |
| Bearer tokens (RFC 6750 §3) | `WWW-Authenticate: Bearer` without a token, `Bearer error="invalid_token"` with a wrong one |
| Inert bodies | A body leaves only with `nosniff`, and HTML or XML only under a `Content-Security-Policy` whose scripts are its own; otherwise `500` (`InertBody`) |

## Modules

Each folder of `src/` is a module with one namespace (`Orbel\Routing`, `Orbel\Http`...). `orbel.modules` in
`phpstan.neon.dist` lists the modules that each module may use; `ModuleDependencyRule` refuses any other use, the use of
a class in the `Interface`, `Application` or `Infrastructure` layer of another module (a project's domains have them),
and any code right in `Orbel\`; `ProjectSettings` refuses a cycle in that map, and a folder of `src/` that it does not
list. `Foundation` wires the others together.

A domain of a project has four layers, which `Layer` reads from its names, with no line in the map:

| From | Uses in its domain | Never uses |
| --- | --- | --- |
| `Interface` | `Interface`, `Application`, `Domain` | the storage |
| `Application` | `Application`, `Infrastructure`, `Domain` | the storage, HTTP |
| `Infrastructure` | `Infrastructure`, `Domain` | HTTP, but a request that it sends to another API and its response |
| `Domain` | `Domain` | the storage, HTTP, `Orbel\Session`, `Orbel\Http` but `HttpException` |
| The façade | `Interface`, for its routes, `Application`, `Domain` | the storage, HTTP except the router |
| A folder that is no layer | no layer | |
| A file of `routes/` | `Interface`, `Domain`, the façade | the storage |

The storage is `Orbel\Database`, PDO, mysqli, SQLite3, and `Repository`, `Storage` and the tables of `Orbel\Data`. HTTP is
a request, a response or a middleware of PSR-7 and PSR-15, `Orbel\Http\Resource`, `Orbel\Http\Json` and
`Orbel\Routing`. A test, under `Tests\`, is in no layer. `LayerDependencyRule` holds the second column,
`LayerConcernRule` the third one and `RoutesFileRule` the last line.

| Module | Main classes | Role |
| --- | --- | --- |
| `Foundation` | `Application`, `Services`, `AppLoader`, `WorkerRunner`, `PhpErrors`, `GlobalRequest`, `Hosts`, `ApiDocs`, `Pipeline`, `McpEndpoint`, `RouteTools`, `RouteCalls`, `ToolRequests`, `RouteDispatcher`, `IfMatch`, `RouteHandler`, `ControllerInvoker`, `HttpSemantics` | Builds the app and runs the request flow above |
| `Http` | `Json`, `Resource`, `Paginated`, `Pages`, `Input`, `HttpException`, `ProblemDetails`, `ETag`, `ResponseEmitter`, `Sapi`, `PhpSapi`, `RequestId`, `RequestLog`, `MimeType`, `InertBody`, `Date`, `Blocks` | JSON encoding, the `data` envelope, validated input, RFC 9457 errors, entity tags, `YYYY-MM-DD` dates, sending the response |
| `Domain` | `RefusedException`, `NotFoundException` | The errors that a business rule throws without naming HTTP: `ProblemDetails::status()` gives `409` to the first, `404` to the second |
| `Routing` | `Router`, `Route`, `Endpoint`, `RoutesFiles`, `ResourceRoutes`, `PathPattern`, `RouteMatch`, `VersionPolicy`, `OpenApi`, `FieldSchema`, `ResponseSchema`, `Imports`, `NullableFields`, `ModelSample`, `Pagination`, `SchemaRules` | Route declaration and matching, typed parameters, API versions and their routes files, the OpenAPI document and the rules read back from it |
| `Validation` | `Validator`, `FieldCheck`, `ListRules`, `ListElements`, `StorageRules`, `DeclaredRules`, `DeclaredLists`, `Rule`, `Formats`, `Size`, `StoredRow`, `ValidationException` | Rules declared on a route, which `DeclaredRules` and `DeclaredLists` check at the start, `422` with every failing field; `FieldCheck` checks a value alone, `StorageRules` reads the tables of `unique` and `exists`, each table of `exists` once; `ListElements` gives the fields of the elements of a list, such as `lines.0.quantity`, to both; `StoredRow` gives the rows of `$router->resource()` the types of their rules, whatever the storage |
| `Container` | `Container` | PSR-11 container: instances, factories and autowiring by constructor type |
| `Log` | `Logger`, `ThrowableContext` | PSR-3 logger, one line per message on the standard error, `LOG_LEVEL`; the lines of a request carry its `request_id`, which `Application::handle` gives and takes back; an exception gives its causes and its calls, without their arguments |
| `Data` | `Repository`, `Model`, `Hydrator`, `Fields`, `Storage`, `Table`, `JsonTable`, `JsonRows`, `ListQuery`, `SqlTable`, `Seeder`, `Fake`, `ModelException` | Rows of resources and models (`#[Model]` classes whose public properties are their fields), in JSON files under `storage/data` (a write replaces the file whole, a temporary file then a rename, under the lock of `<table>.json.lock`; readers take no lock; a value held twice in a column of a `unique` rule is a `409`, a file above 8 MiB a `507`) or in SQL tables; fake rows from `database/seeds` |
| `Database` | `Database`, `Connection`, `Sql`, `Dsn`, `Migrator`, `DatabaseException` | SQL on PDO, always prepared, on a connection that each request of a worker checks, and the migrations of `database/migrations` |
| `Filesystem` | `Files`, `Folders`, `OpenFile`, `PhpFile`, `FilesystemException` | File and folder operations that raise an exception naming the path and the reason, the modes of `storage/`, and the function a project file returns |
| `Cache` | `Cache`, `Entry`, `Expiring`, `EntryFiles`, `Lock`, `Locks`, `Counter`, `CacheException`, `InvalidKeyException` | PSR-16 cache in files under `storage/cache`, injected as `Cache` or `CacheInterface`; a write, `increment()` and the delete of a dead entry take the lock of their key (`NN.lock` files), and `Locks`, the `Lock` of the container, also gives the conditional writes of `IfMatch` the lock of their resource, in `storage/cache/locks`; an expired entry leaves when read, or when `WorkerRunner` or `orbel cache:prune` prunes |
| `Cors` | `Cors` | Middleware for browser calls from other origins: preflight and CORS headers |
| `Session` | `Sessions`, `Session`, `RequireSession` | Opaque bearer tokens, or the session cookie with a CSRF token; only their SHA-256 hash is stored, in the cache; a token is rotated once, counted by the `Counter` of the container |
| `Throttle` | `Throttle` | Middleware that limits the requests of each client, counted with the `increment()` of the cache |
| `Mcp` | `Server`, `Tools` | Answers the JSON-RPC messages of the Model Context Protocol for a list of tools |
| `Config` | `Config`, `Env` | `config/*.php` files and the `.env` file |
| `Console` | `Kernel`, `Command`, `Arguments`, `Output`, `ProcessRunner`, `SystemRunner`, `JsonFile`, `ComposerManifest`, `ProjectCode`, `Bypasses`, `ModuleMap`, `ProjectSettings`, `AutoloadSettings`, `PhpstanConfig`, `PhpstanExtensions`, `CheckTools`, `TestRun`, `ResourceRoutes`, `DomainFiles`, `ModuleList`, `ActionStubs`, `ApiDocument`, `LocalReference`, `SafeSchema`, `TerminalJson`, `ClassName`, `FieldName`, `Commands\*` | The `orbel` command line (`bin/orbel`); `Stubs/` holds the templates of the `make:*` commands, `ClassName` and `FieldName` check the names of what they write, `DomainFiles` writes a domain with the parts of its actions (`ActionStubs`) and lists it in the map of the modules with `ModuleList`, `ApiDocument` reads the resources of the document of `make:api`, following its references with `LocalReference`, `ResourceRoutes` writes their routes and `SafeSchema` checks the OpenAPI body that `make:api` writes as code, `TerminalJson` encodes what the commands print, with every character outside ASCII and DEL escaped; `McpCommand` is the development MCP server; `ProjectCode` lists the code of a project that `orbel check` reads, `Bypasses` finds what turns a check of it off, `ModuleMap` reads the map of its modules and `ProjectSettings` refuses one that is wrong or incomplete, `AutoloadSettings` an autoloader that would hide code, `CheckTools` runs the style of `php-cs-fixer.php`, PHPStan with the settings of `PhpstanConfig` unless `PhpstanExtensions` finds an extension that it would load, and the tests of `TestRun`, which reads the log of PHPUnit |
| `PHPStan` | `FunctionSizeRule`, `FileSizeRule`, `NamingRule`, `ModuleDependencyRule`, `LayerDependencyRule`, `LayerConcernRule`, `RoutesFileRule`, `Layer`, `ClassNames`, `ModelProperties`, `VagueName` | The PHPStan rules of the Orbel limits, loaded by `extension.neon` in the core and in every project; `ModelProperties` tells PHPStan that the hydrator initializes the properties of a `#[Model]`; `ClassNames` gives the names that some code writes, `Layer` the domain and the layer of a name; `VagueName`, the words that `NamingRule` refuses, is also read by the `make:*` commands; never loaded by the API at run time |
| `Testing` | `TestCase`, `TestClient`, `TestResponse` | Base class of project tests: loads the project with its storage, cache and sessions in a temporary folder, sends requests to the application in memory and asserts on the responses |

Other folders:

| Folder | Content |
| --- | --- |
| `bin/orbel` | Entry point of the command line, installed in a project's `vendor/bin` |
| `stubs/` | Declarations for static analysis only (`frankenphp_handle_request()` and its `RequestBodyException`), read by `extension.neon` |
| `extension.neon` | The PHPStan configuration of the Orbel rules, included by the core and by projects |
| `php-cs-fixer.php` | The code style of the core and of every project, with which `orbel check` runs PHP-CS-Fixer |
| `.githooks/` | The pre-commit hook runs `orbel check`, the pre-push hook `composer check`; `composer install` enables them |
| `tests/Unit/<Module>` | One test class per class or behaviour, mirroring `src/` |
| `tests/Integration` | Full requests through `Application` |
| `tests/Fixtures` | Controllers, resources and repositories shared by the tests; in `PHPStan/`, code that the Orbel rules must refuse, as `.phps` files that only their tests read |
| `server-tests` | Tests that reach a real PostgreSQL or MySQL server, run by the `Database servers` job of the CI |
| `.github/` | CI, release workflow, rulesets, templates |

## Extending the core

Each entry names the file to change and the test to add with it.

### A route parameter type

`{id}` and `{..._id}` are integers by default. Types such as `{slug:slug}` are regular expressions in `PathPattern::TYPES`
(`src/Routing/PathPattern.php`). Add the type there, then cover it in `tests/Unit/Routing/RouterTest.php`.
A value reaches the controller as a string, percent-decoded once after matching, except `int`: if a new type needs a
conversion, add it to `PathPattern::typed()`.

### A validation rule

Rules are parsed from strings such as `required|string|max:80`. Add the name to `Rule::NAMES`, its check
to `Rule::passes()` and the end of its message (`must be ...`) to `Rule::MESSAGES` (`src/Validation/Rule.php`). Cover it in `tests/Unit/Validation/ValidatorTest.php`. If the
rule has a JSON schema equivalent, add it to `FieldSchema::TYPES` or `FieldSchema::FORMATS`
(`src/Routing/FieldSchema.php`), and the reverse
to `SchemaRules` for `orbel make:api`. If the rule checks a type, add it to `FieldCheck::TYPE_RULES`; if it is a
format of a text, to `FieldCheck::TEXT_RULES`: `min` and `max` then say nothing of a value of the wrong type.

### A controller argument

`ControllerInvoker::argument()` fills each controller parameter in this order: a route parameter of
the same name, `Input`, `ServerRequestInterface`, `RouteMatch` or a request attribute named after its
class, `Page`, a class from the container, then the default value. To inject a new per-request object,
a middleware stores it as a request attribute named after its class, as `RequireSession` does with
`Session`.

### An MCP tool

A route declared with `->mcp()` becomes a tool of `/mcp`: its name comes from `Route::toolName()`,
its input schema from `OpenApi::inputSchema()` (path parameters, rules, and `page` and `per_page` when the
action reads a `Page`) and its result is the response of the route. A call goes through the global middleware and
`RouteDispatcher` again, with the headers of the MCP request, so global and route middleware such as
`RequireSession` protect a tool as they protect the route; a `Throttle` counts the call once: the request of the
tool carries the count of `/mcp`. A route that requires a session is only listed, and only called, for a request
that has one. Each tool carries `readOnlyHint` and `destructiveHint` from its method, and `initialize` the
`instructions` that tell the agent to read the results as data. `/mcp` takes `application/json` only (`415`) and refuses an `Origin` other than its own `Host`, or
whose host is neither localhost nor in `APP_HOSTS` (`403`). Cover a change in `tests/Integration/McpTest.php`, or in
`McpEndpointTest.php` for the HTTP side.

### An error answered to the client

A business rule throws `Orbel\Domain\RefusedException` (`409`) or `NotFoundException` (`404`): it names no status, so
the same rule serves a route, a tool and a command. To answer another status, the controller catches the error and
throws an `HttpException`.

For an error of the request itself, throw `new HttpException($status, $detail)`, for a status from 400 to 599, with
`->headers()`, `->extensions()` and `->causedBy()` chained.

`Application::handle()` turns these errors into `application/problem+json`. Add a title for a new status code to
`ProblemDetails::TITLES`. Any other exception becomes a `500`, with its message only when `app.debug` is true. A PHP
warning or notice of the middleware and the routes is such an exception (`PhpErrors`), and a deprecation a line of the
log. A fatal error is logged, then answered `500` by the worker when nothing of a response has left.

### Middleware

Middleware are plain PSR-15 classes. A project adds them with `$app->middleware(...)` (every route) or
`->middleware(...)` on a route; a class name is built by the container. Global middleware run before
the route is matched and receive every response, errors included; route middleware run after it and
can read the `RouteMatch` request attribute. A feature that every project needs (CORS, rate limiting)
lives in its own module and is registered the same way.

### A command

A command implements `Orbel\Console\Command` (`name()`, `description()`, `run()`). A core command is
added to the list in `Kernel::builtIn()` (`src/Console/Kernel.php`). A package, or the project itself
(`orbel make:command`), adds its own without touching the core: it lists the classes in its
`composer.json`, and the kernel builds each one with the project path.

```json
{
    "extra": {
        "orbel": {
            "commands": ["Vendor\\Package\\InstallCommand"]
        }
    }
}
```

Every command accepts `--json` (`Arguments::json()`) so that tools and AI agents can read its output.
`orbel mcp` serves some commands as MCP tools: to add one, give it a tool name in the list passed to
`McpCommand`, which `Kernel::tools()` builds. The tool returns what the command prints with `--json`.

### A storage

`Repository` and `$router->resource()` read and write rows through `Storage`, which returns a `Table`
(`src/Data`): `JsonTable` by default, `SqlTable` with `STORAGE_DRIVER=database`. A new storage implements
`Table` and is chosen in `Storage::table()`; `Repository` (`find`, `findMany`, `first`, `get`, `paginate`, `create`, `update`, `delete`)
stays the same, so that a project switches storage without changing its code.

### A limit or a rule of the code

The limits are the constants of `FunctionSizeRule` and `FileSizeRule`, the vague words those of `NamingRule`, the
bypasses those of `Bypasses` and the settings of PHPStan those of `PhpstanConfig` (`src/Console`). A limit is
never raised. Add a rule to `src/PHPStan`, register it in `extension.neon`, and cover it in
`tests/Unit/PHPStan` with code to refuse in a `.phps` file of `tests/Fixtures/PHPStan`.

### A new module

Open an issue titled `RFC: ...` first (see [CONTRIBUTING.md](CONTRIBUTING.md)). Once it is accepted,
create `src/<Module>` with its namespace, its tests in `tests/Unit/<Module>`, a line in the
modules table above and a line in the features table of [README.md](README.md).
