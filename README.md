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
is a module of its own, with a façade and four layers, and `orbel check` refuses the code that crosses them.

You write one line per endpoint and a typed controller; Orbel validates the input, shapes the response, formats every
error and documents the route. An application answers JSON only; the one HTML page, `/docs`, is a
development tool, served in debug only. Orbel follows the same design in PHP, Go, Node.js and Rust, and keeps the
idioms of each language.

## Getting Started

Create a project from the skeleton with Composer, then start it with Docker:

```bash
composer create-project orbel/php my-api
cd my-api
./orbel up
```

Your API answers on http://localhost:8000. The [installation guide](https://orbelhq.com/php/2.x/installation) also
covers the global `orbel` command and a start without Docker.

## A Quick Example

`routes/api.php` lists the domains that each version of your API serves, one line each:

```php
$v1 = [
    Users::routes(...),
];

return static function (Router $router) use ($v1): void {
    $router->version(1, ...$v1);
};
```

Each domain declares its own endpoints. Here, `Users::routes()` declares two, served under `/v1`:

```php
public static function routes(Router $router): void
{
    $router->post('/users', [UserController::class, 'store'])
        ->summary('Create a user')
        ->rules(['email' => 'required|email', 'name' => 'required|string|max:80']);

    $router->get('/users/{id}', [UserController::class, 'show'])
        ->summary('Show a user');
}
```

`make:resource` and `make:api` write the domain, its endpoints and its line in `routes/api.php`.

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
        return UserResource::make($this->users->create($input->all()));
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
| [Routing](https://orbelhq.com/php/2.x/routing) and [versions](https://orbelhq.com/php/2.x/versioning) | One file that lists the domains of each version, typed parameters, groups, and headers that announce the end of a version |
| [Validation](https://orbelhq.com/php/2.x/validation) | Rules declared on the route, [uploaded files](https://orbelhq.com/php/2.x/uploads) included; only the declared fields reach the controller |
| [Responses and errors](https://orbelhq.com/php/2.x/responses) | A `{"data": ...}` envelope, resources, pages, and RFC 9457 problem details for every error |
| [Resources in one line](https://orbelhq.com/php/2.x/resources) | List, show, create, update and delete from `$router->resource('products', $rules)` |
| [Database](https://orbelhq.com/php/2.x/database) and [models](https://orbelhq.com/php/2.x/repositories) | JSON files to start, then SQL from `.env`, with migrations and seeds |
| [Sessions](https://orbelhq.com/php/2.x/sessions), [rate limiting](https://orbelhq.com/php/2.x/rate-limiting), [CORS](https://orbelhq.com/php/2.x/cors) | Bearer tokens stored as hashes, a limit per client, [PSR-15 middleware](https://orbelhq.com/php/2.x/middleware) |
| [Cache](https://orbelhq.com/php/2.x/cache) and [log](https://orbelhq.com/php/2.x/logging) | A PSR-16 cache shared by every worker, a log line that carries the id of its request |
| [OpenAPI](https://orbelhq.com/php/2.x/openapi) | The OpenAPI 3.1 document built from the routes, and a `/docs` page in development |
| [MCP](https://orbelhq.com/php/2.x/mcp) | A development server for coding agents, and an endpoint that exposes your routes as tools |
| [Tests](https://orbelhq.com/php/2.x/testing) | Requests without a server, an empty storage for each test |

Every release is listed in [CHANGELOG.md](CHANGELOG.md).

## Documentation

The guide is on [orbelhq.com](https://orbelhq.com/php/2.x/installation). Start with [your first
endpoint](https://orbelhq.com/php/2.x/first-endpoint), then read the page of each feature above.

## Requirements

PHP 8.4 or later, 64-bit, with the mbstring and zlib extensions. Orbel is built on PSR-7, PSR-11, PSR-15, PSR-16 and
PSR-17, and runs in [FrankenPHP](https://frankenphp.dev) worker mode.

## Versions and Support

Orbel follows [Semantic Versioning](https://semver.org). The default branch `2.x` holds the current version and `main`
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
