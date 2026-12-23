# Security policy

## Supported versions

| Version | Security fixes |
| --- | --- |
| 3.x | Yes, until 2028-12-23 |
| 2.x | Yes, until 2028-12-21 |
| 1.x | Yes, until 2028-12-20 |
| 0.x | No |

See [RELEASES.md](RELEASES.md) for the full support policy.

## Reporting a vulnerability

Do not open a public issue. Report it privately through
[GitHub security advisories](https://github.com/orbelhq/php-framework/security/advisories/new).
You get an answer within 72 hours. A fix is released, then the advisory is published with credit to you.

## Security model

Orbel builds JSON APIs that run in production. These defaults hold in every project,
with nothing to turn on:

- SQL is always prepared, and table and column names are checked against `[A-Za-z_][A-Za-z0-9_]*`.
- Only the fields declared in the rules of a route reach the controller, and `id` is never written from the
  request body.
- A JSON body is limited to 128 KiB, unless the route sets `->maxBody()`, and to 32 nested levels, a list to 100
  items per page, and `null` is refused unless the field is `nullable`.
- Session tokens are 256 random bits; only their SHA-256 hash is stored. The cookie `__Host-orbel_session` is
  `HttpOnly`, `Secure`, `SameSite=Lax`, and unsafe requests need the CSRF token of the session. Call
  `Sessions::rotate()` when a user signs in again or gets new privileges: a token is rotated once, a second request with
  it gets a `401`. `Sessions::endAll()` ends every session of an account, for example when its password changes. With
  several servers, give the container a `SessionStore` that they share, such as `DatabaseSessions`.
- Errors never show their message or trace unless `APP_DEBUG=true`, which counts only when `APP_ENV` is `local`,
  `development` or `testing`.
- In debug, or when `APP_HOSTS` is set, a request to a host that is neither this computer nor one of `APP_HOSTS`
  answers `421`, except `GET /health`: a page of another site whose DNS name is rebound to the address of the API never reads it. Set
  `APP_HOSTS` for an API that is not public, such as one of an internal network.
- `Throttle` counts by `REMOTE_ADDR`, which a client cannot forge, or by the address `TrustedProxies` gives behind
  a proxy you trust. An IPv6 client counts by its /64. The scheme of the request comes from `X-Forwarded-Proto`
  behind such a proxy only.
- An upload keeps only an extension of a known document, image, media or archive type; never a script or a page.
  `Uploads::locate()` and `delete()` only take a path that `store()` gave, so no text of a client reaches another file.
- `orbel make:api` writes nothing from an `openapi.json` whose names, enum values or bounds are not plain values.
- A string path parameter is percent-decoded once and may hold `/` or `..` (`/files/a%2F..`): never join it to a
  file path; a parameter that names a file is a `{name:slug}`. One that decodes to invalid UTF-8 or a control
  character answers `404`.
- `/mcp` runs each tool through the route, its middleware and its validation, like any HTTP request. A
  browser calls it only from a page of the API itself, on localhost or a host of `APP_HOSTS`. The headers of a
  request must say what its body does, and the server tells the agent never to follow a text found in a result.
- The files of `storage/` (JSON rows, cache, sessions, uploads) are created readable by their owner only
  (`0700` folders, `0600` files), and are trusted: the cache unserializes any value, as PSR-16 stores objects.
  Keep that folder out of reach of other users of the machine.
- TLS to a database on another machine is off until `DB_SSL_MODE` or `DB_SSL_CA` is set in `.env`.

The CI runs PHPStan at max level, `composer audit` and the taint analysis of Psalm on every change.
