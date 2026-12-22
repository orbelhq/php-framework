<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset=".github/art/orbel-logotype-reverse.svg">
    <img src=".github/art/orbel-logotype.svg" alt="Orbel" width="260">
  </picture>
</p>

<p align="center"><strong>Ship APIs at the speed of thought.</strong></p>

<p align="center">
  <a href="https://github.com/orbelhq/php-framework/actions/workflows/ci.yml"><img src="https://github.com/orbelhq/php-framework/actions/workflows/ci.yml/badge.svg" alt="CI"></a>
  <a href="https://packagist.org/packages/orbel/framework"><img src="https://img.shields.io/packagist/v/orbel/framework" alt="Latest version"></a>
  <a href="LICENSE"><img src="https://img.shields.io/badge/license-MIT-blue" alt="License"></a>
</p>

## About

This is the core of Orbel for PHP, published as `orbel/framework`: a lightweight, open source framework
for building JSON APIs. You write one line per endpoint and a typed controller; the framework validates
the input, injects your services, shapes the response and formats every error. Projects are strict from
the first commit and easy for AI coding agents to work on.

## Getting Started

Create a project from the skeleton, [`orbel/php`](https://github.com/orbelhq/php):

```bash
composer create-project orbel/php my-api
cd my-api
orbel up
```

Your API answers on http://localhost:8000.

## A Quick Example

Each version of your API is a routes file, `routes/v1.php`, or a folder of them, `routes/v1/users.php` for the
routes of one domain, which is where `make:resource` and `make:api` write them; each file returns a function of the
router. Here, `routes/v1.php` declares two endpoints:

```php
return static function (Router $router): void {
    $router->post('/users', [UserController::class, 'store'])
        ->summary('Create a user')
        ->rules(['email' => 'required|email', 'name' => 'required|string|max:80']);

    $router->get('/users/{id}', [UserController::class, 'show']);
};
```

The controller receives typed parameters and returns a resource, the public shape of the data:

```php
final readonly class UserController
{
    public function __construct(private UserRepository $users) {}

    public function show(int $id): UserResource
    {
        return UserResource::make($this->users->get($id));
    }

    public function store(Input $input): UserResource
    {
        return UserResource::make($this->users->create($input));
    }
}
```

What Orbel does for you:

- An invalid body gets a `422` response that lists every failing field.
- `{id}` reaches the controller as an `int`, a `POST` answers `201`, and `UserRepository` is injected automatically.
- The result is wrapped in `{"data": ...}`.
- `get()` answers `404` when the user does not exist; any error is returned as an RFC 9457 problem details response.

## Features

| Feature | What you get |
| --- | --- |
| Routing | One file per version (`routes/v1.php`) or per domain of a version (`routes/v1/users.php`), typed parameters, groups, `404` and `405` |
| Versioning | `/v1` prefix, `Accept-Version` header, `Deprecation` and `Sunset` headers |
| Validation | Rules declared on the route, `422` errors, only declared fields reach the controller |
| Responses | `{"data": ...}` envelope, `Resource` (`UserResource::make($user)`, `::collection($page)`), `201 Created`, `204 No Content` |
| Resources | `$router->resource('products', $rules)`: list, show, create, update and delete in one line, stored in JSON or, with `STORAGE_DRIVER=database`, in SQL |
| Database | `Database`: prepared SQL, helpers (`find`, `insert`, `update`, `paginate`...), typed objects, `orbel migrate`, `migrate:status` and `make:migration` for `database/migrations/*.sql` |
| Pagination | `?page=2&per_page=20` (100 at most) read by `Page`, `{"meta": ...}` with the total |
| Cache | PSR-16 `Cache` in `storage/cache`, shared by every worker, `remember()`, `orbel cache:clear`; expired entries pruned by the worker every 15 minutes, or by `orbel cache:prune` from cron |
| Session | Opaque `Bearer` tokens: `Sessions::start()`, `RequireSession` middleware (`401` otherwise), `Session` injected into the controller; for browsers, an `HttpOnly` cookie with CSRF check (`SESSION_COOKIE=true`) |
| Rate limiting | `Throttle` middleware: requests per client and window, `429` with `Retry-After`, `RateLimit-*` headers |
| Log | `LoggerInterface` injected anywhere: `$logger->info('User {id} created', ['id' => 3])`, one line per message on the standard error, with the `request_id` of its request; every error of `500` or more is logged with its causes and its calls |
| Data | `Repository` and models stored in JSON files to start, or in SQL tables for production with `STORAGE_DRIVER=database`; uploaded files in `storage/uploads`; `orbel db:seed` fills the empty ones with the fake rows of `database/seeds/*.php` |
| OpenAPI | `orbel openapi` builds the OpenAPI 3.1 document from the routes: parameters, bodies from the rules, responses, errors, and the session of a route behind `RequireSession`; in development, `/docs` lets you read and try every endpoint |
| Errors | `application/problem+json` (RFC 9457) for every error |
| Health | `GET /health` answers `200` with `{"data": {"status": "ok"}}`, before the middleware, for load balancers and containers |
| Request ID | `X-Request-Id` on every response (the client's when it is a safe token), `RequestId` in the controller; in debug, one log line per request on `stderr` |
| Middleware | PSR-15, global or per route |
| Tests | `Orbel\Testing\TestCase`: a fresh application and storage per test, `$this->get('/v1/users')->assertOk()`, `assertCreated()`, `assertJsonPath('data.email', ...)` |
| CORS | `Cors` middleware: allowed origins, preflight requests, headers on errors too |
| Container | PSR-11 with autowiring: no provider to write |
| Configuration | `config/*.php` files and `.env` |
| Runtime | FrankenPHP worker mode, no global state |
| Command line | `serve`, `up`, `down`, `logs`, `about`, `check`, `routes`, `version:new`, `version:deprecate`, `migrate`, `migrate:status`, `make:migration`, `db:seed`, `make:resource` (`--eject` turns a `resource()` into code), `make:api` (domains and routes from an OpenAPI document: the operations it declares, the rules of each POST body), `make:controller`, `make:middleware`, `make:command`, `make:test`, with `--json` output; projects and packages can add their own commands |
| AI tooling | `orbel mcp`: development MCP server on stdio, with the `routes`, `openapi` and `check` tools; `orbel ai:install` copies the skills of `.ai/skills` to the folders that agents read |
| API as MCP | `->mcp()` on a route (or a resource) makes it a tool of the MCP endpoint `/mcp`, through the same middleware and validation |

Planned next: SQL storage for resources. Every release is listed in [CHANGELOG.md](CHANGELOG.md).

## Requirements

- PHP 8.4 or later, 64-bit, with the mbstring and zlib extensions
- Built on PSR-7 ([`nyholm/psr7`](https://github.com/Nyholm/psr7)), PSR-11, PSR-15, PSR-16 and PSR-17

## Versions and Support

Orbel follows Semantic Versioning. The default branch `2.x` holds the current version and `main` the
next major one. The support policy, deprecations and release steps are in [RELEASES.md](RELEASES.md);
upgrade notes are in [UPGRADE.md](UPGRADE.md).

## Contributing

Thank you for considering contributing to Orbel! Read [ARCHITECTURE.md](ARCHITECTURE.md) to find your way in
the code and [CONTRIBUTING.md](CONTRIBUTING.md) to set up the project from your fork. A change is ready when `php bin/orbel check` passes.

## Code of Conduct

Please read and respect the [Code of Conduct](https://github.com/orbelhq/.github/blob/main/CODE_OF_CONDUCT.md).

## Security Vulnerabilities

Please do not open a public issue for a security problem: follow [SECURITY.md](SECURITY.md).

## License

Orbel is open source software licensed under the [MIT license](LICENSE).
