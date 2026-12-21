# AGENTS.md — Orbel PHP core

This is the core of the Orbel framework (`orbel/framework`, namespace `Orbel\`, code in `src/`).
Application code never lives here: it lives in a project created from `orbel/php`.

## Commands

- Install: `composer install`
- Verify: `php bin/orbel check` (style, PHPStan max, PHPUnit). A task is finished only when it passes.
- Machine-readable: `php bin/orbel check --json`

## Layout

[ARCHITECTURE.md](ARCHITECTURE.md) describes the request flow, each module of `src/` and where to add a
route type, a validation rule, an error, middleware, a command or a module. Read it before a change and
update it when a module or an extension point changes.

## Rules

- `declare(strict_types=1)` in every file, PER Coding Style 3.0, `final` classes, `readonly` when possible.
- A blank line before every `if`, loop, `try`, `return` and `throw` that follows another instruction (PHP-CS-Fixer fixes it).
- No static mutable state, no `$GLOBALS`, no magic methods (except the read-only
  `Resource::__get()`), no facades: the app runs in FrankenPHP worker mode.
- A module depends only on `Http`, `Container`, `Filesystem` and PSR interfaces, never on another module.
- A file operation goes through `Orbel\Filesystem\Files`, a folder operation through `Orbel\Filesystem\Folders`,
  never through `@` or an unchecked `false`.
- PHPStan level max with strict rules; never add a baseline or `@phpstan-ignore`.
- Functions ≤ 30 lines, files ≤ 300 lines, ≤ 4 parameters, cyclomatic complexity ≤ 10, nesting ≤ 3, lines ≤ 120
  characters. The rules of `tests/PHPStan` check them in `src/`.
- Line coverage stays at 100 % (`Coverage` job): every line of `src/` runs in a test that checks its behaviour, with
  no exclusion. `src/` has no duplicated block (`Duplication` job).
- The tests kill at least 85 % of the mutants of the lines a pull request changes in `src/` (`Mutation` job,
  Infection, `infection.json5`). A surviving mutant means a test that does not check the result: assert it.
- Every behaviour change has a test. Errors are `HttpException` and render as RFC 9457.
- The wire contract is shared and owned by neither core: statuses, headers, the problem+json and {data, meta} shapes
  and the security defaults follow the RFCs; a divergence there is a bug in whichever core breaks the standard.
- Everything else is native: API design, names, CLI, validation syntax, error handling, runtime model, `detail`
  wording and debug output follow this language's conventions.
- Never port from the other core or cite it as a reference: design each feature from the standard and this
  language's idioms, and test it against the standard.
- Code, comments and messages in English. Commits follow Conventional Commits.
- A pull request holds exactly one commit: squash before pushing for review (the `Single commit` check enforces it).
- Fixes and features go to the default branch `1.x`; breaking changes to `main` (see `RELEASES.md`).
