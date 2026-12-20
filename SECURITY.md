# Security policy

## Supported versions

| Version | Security fixes |
| --- | --- |
| 1.x | Yes, until 2028-12-20 |
| 0.x | No |

See [RELEASES.md](RELEASES.md) for the full support policy.

## Reporting a vulnerability

Do not open a public issue. Report it privately through
[GitHub security advisories](https://github.com/orbelhq/php-framework/security/advisories/new).
You get an answer within 72 hours. A fix is released, then the advisory is published with credit to you.

## Security model

Orbel is built to prototype and design APIs; these defaults keep a prototype safe when it is put online:

- SQL is always prepared, and table and column names are checked against `[A-Za-z_][A-Za-z0-9_]*`.
- Only the fields declared in the rules of a route reach the controller, and `id` is never written from the
  request body.
- A JSON body is limited to 1 MB, a list to 100 items per page, and `null` is refused unless the field is
  `nullable`.
- Session tokens are 256 random bits; only their SHA-256 hash is stored. Cookie sessions are `HttpOnly`,
  `Secure`, `SameSite=Lax`, and unsafe requests need the CSRF token of the session.
- Errors never show their message or trace unless `APP_DEBUG=true`, and never when `APP_ENV=production`.
- `Throttle` counts by `REMOTE_ADDR`, which a client cannot forge.
- `/mcp` runs each tool through the route, its middleware and its validation, like any HTTP request.
- The files of `storage/` (JSON rows, cache, sessions) are trusted: keep that folder out of reach of other
  users of the machine.

The CI runs PHPStan at max level, `composer audit` and the taint analysis of Psalm on every change.
