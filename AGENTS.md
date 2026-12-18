# AGENTS.md — Orbel PHP core

This is the core of the Orbel framework (`orbel/framework`, namespace `Orbel\`, code in `src/`).
Application code never lives here: it lives in a project created from `orbel/php`.

## Commands

- Install: `composer install`
- Verify: `php bin/orbel check` (style, PHPStan max, PHPUnit). A task is finished only when it passes.
- Machine-readable: `php bin/orbel check --json`

## Layout

| Folder | Content |
| --- | --- |
| `src/Foundation` | Application, pipeline, controller invocation, worker runner |
| `src/Http` | JSON responses, problem details (RFC 9457), input, emitter |
| `src/Routing` | Router, routes, path patterns, version policy |
| `src/Validation` | Validator and rules |
| `src/Container` | PSR-11 container with autowiring |
| `src/Data` | `Repository`, `Storage` and `JsonTable` |
| `src/Config` | Config and Env |
| `src/Console` | The `orbel` CLI and its commands |
| `src/Testing` | In-memory HTTP test client |
| `tests/Unit`, `tests/Integration` | PHPUnit tests, one test class per class or behaviour |

## Rules

- `declare(strict_types=1)` in every file, PER Coding Style 2.0, `final` classes, `readonly` when possible.
- A blank line before every `if`, loop, `try`, `return` and `throw` that follows another instruction (PHP-CS-Fixer fixes it).
- No static mutable state, no `$GLOBALS`, no magic methods, no facades: the app runs in FrankenPHP worker mode.
- A module depends only on `Http`, `Container` and PSR interfaces, never on another module.
- PHPStan level max with strict rules; never add a baseline or `@phpstan-ignore`.
- Functions ≤ 30 lines, files ≤ 300 lines, ≤ 4 parameters, nesting ≤ 3, lines ≤ 120 characters.
- Every behaviour change has a test. Errors are `HttpException` and render as RFC 9457.
- Code, comments and messages in English. Commits follow Conventional Commits.
- A pull request holds exactly one commit: squash before pushing for review (the `Single commit` check enforces it).
- Fixes and features go to the default branch `0.x`; breaking changes to `main` (see `RELEASES.md`).
