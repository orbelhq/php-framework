<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".github/art/orbel-logotype-reverse.svg">
    <img src=".github/art/orbel-logotype.svg" alt="Orbel" width="260">
  </picture>
</p>

<p align="center"><strong>Production APIs, domain by domain.</strong></p>

<p align="center">
  <a href="https://github.com/orbelhq/php-framework/actions/workflows/ci.yml"><img src="https://github.com/orbelhq/php-framework/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <a href="https://packagist.org/packages/orbel/framework"><img src="https://img.shields.io/packagist/v/orbel/framework" alt="Latest version"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue" alt="License"></a>
</p>

## About Orbel

> **Note:** This repository holds the core of Orbel for PHP. To build an API, start from the skeleton,
> [orbelhq/php](https://github.com/orbelhq/php).

Orbel is an open source framework for JSON APIs that are built to run in production. Each business domain
is a flat folder with a file per role, and `orbel check` refuses the code that leaves its role.

You write one line per endpoint and a typed controller. Orbel reads the types: it validates the input, shapes the
response, formats every error and documents the route. An application answers JSON only; the one HTML page, `/docs`, is
a development tool, served in debug only. Orbel follows the same design in PHP, Go, Node.js and Rust, and keeps the
idioms of each language.

## Getting Started

Create a project from the skeleton with Composer, then start it with Docker:

```bash
composer create-project orbel/php my-api
cd my-api
./orbel up
```

Your API answers on http://localhost:8000. The [installation guide](https://orbelhq.com/php/3.x/installation) also
covers the global `orbel` command and a start without Docker.

## A Quick Example

`bootstrap/routes.php` lists the domains that each version of your API serves:

```php
return static fn(Application $app): Application => $app
    ->version(1, UserRoutes::all());
```

Each domain declares its own routes. Here, two of them, served under `/v1`:

```php
final class UserRoutes
{
    public static function all(): array
    {
        return [
            Route::post('/users', [UserController::class, 'create'])
                ->summary('Create a user')
                ->returns(UserResponse::class),
            Route::get('/users/{id:int}', [UserController::class, 'show'])
                ->summary('Show a user'),
        ];
    }
}
```

The input is a class: its properties are the fields, its attributes their rules.

```php
class CreateUserParams extends Params
{
    #[Email, Lowercase, Max(254)]
    public string $email;

    #[Min(1), Max(80)]
    public string $name;
}
```

The controller takes what it needs by its type, and answers a response, the public shape of the data:

```php
final readonly class UserController
{
    public function __construct(private UserService $service) {}

    public function show(int $id): UserResponse
    {
        return UserResponse::of($this->service->find($id));
    }

    public function create(CreateUserParams $params): Created
    {
        return new Created(UserResponse::of($this->service->create($params)));
    }
}
```

What Orbel does for you:

- An invalid body gets a `422` response that lists every wrong field.
- `{id:int}` reaches the controller as an `int`, a creation answers `201` with its `Location`, and `UserService` is
  injected by its type.
- The result is wrapped in `{"data": ...}`; a stored field that `UserResponse` does not declare never leaves.
- `find()` answers `404` when the user does not exist; any error is an RFC 9457 problem details response.
- A handler that does not fit its route, such as a parameter that the path does not give, stops the start.

`orbel make resource Product name:string price:number` writes a whole domain this way, with its table and its test. Its
service stores the products with Doctrine ORM, in the package `orbel/doctrine`.

## Features

| Feature | What you get |
| --- | --- |
| Routing and versions | One file that lists the domains of each version, typed parameters, groups that share a guard, and headers that announce the end of a version |
| Validation | A class per input, a rule per attribute, uploaded files included; only the declared fields reach the controller |
| Responses and errors | A `{"data": ...}` envelope, pages, and RFC 9457 problem details for every error |
| Database | SQLite to start, PostgreSQL or MySQL with `DATABASE_URL`; tables of typed models, migrations and seeds; reads in a replica for a project that sets `DATABASE_READ_URL` |
| Concurrent writes | A business rule applied to the row that it holds, and `If-Match` for a client that read an older version |
| Requests sent twice | `->idempotent()`, experimental: one write per `Idempotency-Key`, whose answer is kept in the same transaction |
| Sessions, rate limiting, CORS | Bearer tokens stored as hashes, a limit per client, PSR-15 middlewares |
| Cache and log | A PSR-16 cache shared by every worker, a log line that carries the id of its request |
| OpenAPI | The OpenAPI 3.1 document built from the routes, and a `/docs` page in development |
| MCP | A development server for coding agents, and `->mcp()` to expose a route to an agent |
| Tests | Requests without a server, a database of its own for each test |

Every release is listed in [CHANGELOG.md](CHANGELOG.md).

## Documentation

The guide is on [orbelhq.com](https://orbelhq.com/php/3.x/installation). 3.0 changes how an application is written:
[UPGRADE.md](UPGRADE.md) says how, and the examples of the [skeleton](https://github.com/orbelhq/php/tree/3.x/examples)
show it.

## Requirements

PHP 8.4 or later, 64-bit, with the fileinfo, mbstring, pdo and zlib extensions, and those of your
database: `pdo_sqlite` by default, `pdo_mysql` for MySQL, `pgsql` and `sockets` for PostgreSQL. Orbel is
built on PSR-7, PSR-11, PSR-15, PSR-16 and PSR-17, and runs in [FrankenPHP](https://frankenphp.dev) worker mode.

| Server | What to know |
| --- | --- |
| FrankenPHP, worker mode | The default. The API starts once per worker, which prunes the cache by itself |
| PHP-FPM | The API starts for each request, so it reads every route each time. Run `orbel cache prune` from cron, every 5 minutes |
| RoadRunner | `new WorkerRunner($app)->serve($psr7->waitRequest(...), $psr7->respond(...))`. To restart a worker after some requests, set `http.pool.max_jobs` of RoadRunner, not `MAX_REQUESTS` |
| Swoole | Not supported with coroutines: the requests that it runs together would share a connection to the database |

## Versions and Support

Orbel follows [Semantic Versioning](https://semver.org). The default branch `3.x` holds the current version and `main`
the next major one. The support policy is in [RELEASES.md](RELEASES.md), and the upgrade notes are in
[UPGRADE.md](UPGRADE.md).

## Contributing

Thank you for considering contributing to Orbel! The [contribution guide](CONTRIBUTING.md) explains how to set up the
project from your fork and send a change, and [ARCHITECTURE.md](ARCHITECTURE.md) shows where each feature lives.

Questions, bugs and ideas go to the [issues of php-framework](https://github.com/orbelhq/php-framework/issues),
whatever the language.

## Code of Conduct

To keep the Orbel community welcoming to all, please read and respect the
[Code of Conduct](https://github.com/orbelhq/.github/blob/main/CODE_OF_CONDUCT.md).

## Security Vulnerabilities

Please do not open a public issue for a security problem: follow the
[security policy](SECURITY.md).

## License

Orbel is open source software licensed under the [MIT license](LICENSE).
