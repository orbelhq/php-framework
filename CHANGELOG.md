# Changelog

All notable changes to `orbel/framework` are documented here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the project follows
[Semantic Versioning](https://semver.org). See [RELEASES.md](RELEASES.md) for the policy.

## [Unreleased]

## [0.1.0] - 2026-12-18

### Added

- Versioned routing: `routes/v{n}.php` files under a `/v{n}` prefix, typed parameters
  (`{id:int}`, `slug`, `uuid`, `string`), groups, O(1) static matching, 404 and 405 with `Allow`.
- Version resolution from the `Accept-Version` header, and `Deprecation` (RFC 9745) and `Sunset`
  (RFC 8594) headers for deprecated versions.
- Validation declared on the route (`required`, `nullable`, `string`, `integer`, `numeric`,
  `boolean`, `array`, `email`, `min`, `max`, `in`), with 422 errors listing every failing field.
- JSON responses in a single `{"data": ...}` envelope, `JsonResource`, 201 and 204 helpers; dates
  and backed enums rendered as JSON values.
- `Model` trait for readonly classes: `from()` an array (snake_case keys, dates, enums and nested
  models cast), `with()` for a changed copy, `toArray()` in snake_case.
- `JsonTable`: a table stored in a JSON file, to prototype without a database.
- Errors rendered as `application/problem+json` (RFC 9457); internal details hidden outside debug.
- PSR-15 middleware per application and per route.
- PSR-11 container with autowiring by type and circular dependency detection.
- Configuration from `config/*.php` and `.env`.
- FrankenPHP worker runner, with a single-request fallback for other SAPIs.
- In-memory HTTP test client.
- `orbel` CLI: `new`, `up`, `check`, `routes`, with `--json` output.
- Strict quality gate from the first commit: PHPStan level max with strict rules and no baseline,
  PHP-CS-Fixer (PER-CS 2.0), PHPUnit, CI on PHP 8.2 to 8.5.

[Unreleased]: https://github.com/orbelhq/php-framework/compare/v0.1.0...HEAD
[0.1.0]: https://github.com/orbelhq/php-framework/releases/tag/v0.1.0
