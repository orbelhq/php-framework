# Orbel framework for PHP

[![CI](https://github.com/orbelhq/php-framework/actions/workflows/ci.yml/badge.svg)](https://github.com/orbelhq/php-framework/actions/workflows/ci.yml)
[![Latest version](https://img.shields.io/packagist/v/orbel/framework)](https://packagist.org/packages/orbel/framework)
[![License](https://img.shields.io/badge/license-MIT-blue)](LICENSE)

**Ship APIs at the speed of thought.**

Orbel is a lightweight, open source framework to design and ship APIs in minutes.
Strict by default, AI-friendly by design. This repository is the PHP core (`orbel/framework`).
To start a project, use the skeleton [`orbel/php`](https://github.com/orbelhq/php):

```bash
composer create-project orbel/php my-api
cd my-api && ./orbel up
```

## One route, the whole contract

```php
// routes/v1.php
$router->post('/users', [UserController::class, 'store'])
    ->summary('Create a user')
    ->rules(['email' => 'required|email', 'name' => 'required|string|max:80']);

$router->get('/users/{id:int}', [UserController::class, 'show']);
```

```php
final readonly class User implements JsonResource
{
    use Model; // User::from($row), $user->with([...]), snake_case JSON

    public function __construct(public int $id, public string $email, public string $name) {}
}

final readonly class UserController
{
    public function __construct(private UserRepository $users) {}

    public function show(int $id): User
    {
        return $this->users->find($id) ?? throw new HttpException(404, "User $id does not exist.");
    }

    public function store(Input $input): ResponseInterface
    {
        return Json::created($this->users->create($input->all()));
    }
}
```

Orbel validates the body (422 with every failing field), types the path parameters, injects the
services, wraps the result in `{"data": ...}` and renders every error as RFC 9457 problem details.

## What 0.1 contains

| Module | What it does |
| --- | --- |
| Routing | `routes/v{n}.php`, typed parameters, groups, O(1) static matching, 404 and 405 |
| Versioning | `/v{n}` prefix, `Accept-Version` fallback, `Deprecation` and `Sunset` headers |
| Validation | Rules on the route, 422 errors, only declared fields reach the controller |
| Responses | `{"data": ...}` envelope, `JsonResource`, 201 and 204 |
| Models | `Model` trait: `from()` an array, `with()` changes, snake_case JSON; `JsonTable` file storage |
| Errors | `application/problem+json` (RFC 9457) for every error |
| Middleware | PSR-15, global or per route |
| Container | PSR-11 with autowiring |
| Config | `config/*.php` and `.env` |
| Runtime | FrankenPHP worker mode, no global state |
| CLI | `orbel new`, `up`, `check`, `routes`, all with `--json` |

Cache, session, rate limiting, CORS, resources in one line, the micro ORM and OpenAPI arrive in 0.2;
AI tooling (skills, MCP) in 0.3. See [CHANGELOG.md](CHANGELOG.md).

## Requirements

PHP 8.2 or newer. Built on [PSR-7](https://www.php-fig.org/psr/psr-7/) (`nyholm/psr7`),
PSR-11, PSR-15 and PSR-17.

## Versions and support

Orbel follows Semantic Versioning with a maintained branch per minor version and a written
deprecation policy: read [RELEASES.md](RELEASES.md). Upgrade notes live in [UPGRADE.md](UPGRADE.md).

## Contributing

Read [CONTRIBUTING.md](CONTRIBUTING.md). The work is done when `php bin/orbel check` passes.
Security issues: [SECURITY.md](SECURITY.md).

## License

MIT, see [LICENSE](LICENSE).
