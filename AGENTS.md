# AGENTS.md — Orbel PHP core

The single source of rules for this repository, for every person and every AI agent. `CLAUDE.md`,
`.github/copilot-instructions.md` and `.cursor/rules/project.mdc` only point here: never copy a rule into them.

This is the core of the Orbel framework (`orbel/framework`, namespace `Orbel\`, code in `src/`). Application code
never lives here: it lives in a project created from the skeleton `orbel/php`, which applies the same limits through
`extension.neon`.

## Verify

```bash
composer install       # also enables the pre-commit hook of .githooks
php bin/orbel check    # bypasses, style, PHPStan max with the Orbel rules, PHPUnit; --json for machines
```

A task is finished only when `orbel check` passes. The pre-commit hook and the `PHP` jobs of the CI run this same
command. The CI also blocks on: 100 % line coverage, 85 % of the mutants of the changed lines killed (Infection),
no duplicated block (jscpd), `composer audit`, Psalm taint analysis, lowest dependencies, PostgreSQL and MySQL, a
legacy debt that does not grow (`Legacy`), and one commit per pull request. Run the tests as a user other than root.

## Limits

`src/PHPStan` checks them on every analysed file, `bin/orbel` and the tests included (`extension.neon`); the numbers
are in `FunctionSizeRule::STRICT`.

| Measure | Limit |
| --- | --- |
| Cyclomatic complexity of a function | 3 |
| Statements in a function | 8 |
| Lines of a function | 20 |
| Nesting of blocks | 1 |
| Parameters of a constructor / of another function | 2 / 4 |
| Lines of a file / characters of a line | 300 / 120 |

- Complexity: 1, plus 1 for each `if`, `elseif`, loop, `case` and `match` arm other than the default, `catch`,
  ternary, `&&`, `||`, `and`, `or`, `??` and `??=`. Statements: every statement of the body, closures included,
  except the `else`, `elseif`, `case`, `catch` and `finally` clauses. Nesting: `if`, loops, `switch`, `try` and a
  closure each open a level. A closure counts in its function and is also checked alone.
- `orbel.legacy` in `phpstan.neon.dist` lists the functions (`Class::method` or `function`) that wait for their
  refactoring, with the closures they hold. They keep the legacy ceilings (`FunctionSizeRule::LEGACY`: complexity
  10, 18 statements, 30 lines, nesting 3, 8 constructor parameters), and their own name and parameter names. The
  list only shrinks: PHPStan refuses an entry whose function meets the limits or no longer exists
  (`LegacyListRule`), and the CI refuses a pull request that adds an entry (`Legacy`). New code never joins it.

## Architecture

- [ARCHITECTURE.md](ARCHITECTURE.md) describes the request flow and each module; read it before a change and
  update it when a module or an extension point changes.
- Each folder of `src/` is a module. `orbel.modules` in `phpstan.neon.dist` lists the modules each one may use;
  that map has no cycle and the rules refuse any other use, and any code under `Orbel\` outside a listed module.
  `orbel.legacyModules` lists the uses that wait for their removal (`Database` uses `Data`): it only shrinks too.
  `Foundation` wires the modules together.
- No speculative abstraction, factory, empty layer or pass-through class: a file or an abstraction that brings no
  real value is deleted.

## Architecture

- [ARCHITECTURE.md](ARCHITECTURE.md) describes the request flow and each module; read it before a change and
  update it when a module or an extension point changes.
- Each folder of `src/` is a module. `orbel.modules` in `phpstan.neon.dist` lists the modules each one may use;
  that map has no cycle and the rules refuse any other use. `Foundation` wires the modules together.
- No speculative abstraction, factory, empty layer or pass-through class: a file or an abstraction that brings no
  real value is deleted.

## Code

- `declare(strict_types=1)` in every file, PER Coding Style 3.0, `final` classes, `readonly` when possible.
- No static mutable state, no `$GLOBALS`, no magic methods (except the read-only `Resource::__get()`), no static
  facades: the app runs in FrankenPHP worker mode.
- A file operation goes through `Orbel\Filesystem\Files`, a folder operation through `Orbel\Filesystem\Folders`,
  never through `@` or an unchecked `false`.
- Names say the business or technical role. A class, function, method, property, constant, enum case, parameter or
  variable whose name holds the word `data`, `item(s)`, `temp`, `tmp`, `helper`, `manager`, `util(s)`, `misc`,
  `stuff`, `thing`, `foo`, `bar` or `baz` is refused (`NamingRule`); a legacy function keeps its name and parameter
  names until the next major version, never its variables.
- Comments and PHPDoc say what the code cannot: a reason, a unit, a contract, a type PHP cannot express. No comment
  that repeats the code, no commented-out code.
- Critical paths (routing, parsing, the container, middleware, serialization) keep the best time and memory
  complexity: no quadratic loop, no allocation per request that a worker could make once. State the complexity of
  a change to them in the pull request.
- Every behaviour change has a test. Errors are `HttpException` and render as RFC 9457.
- The wire contract is shared and owned by neither core: statuses, headers, the problem+json and {data, meta} shapes
  and the security defaults follow the RFCs; a divergence there is a bug in whichever core breaks the standard.
- Everything else is native: API design, names, CLI, validation syntax, error handling, runtime model, `detail`
  wording and debug output follow this language's conventions. Never port from the other core or cite it as a
  reference: design each feature from the standard and this language's idioms, and test it against the standard.
- Code, comments, messages and documentation in English.

## Never

`orbel check` refuses these (`Bypasses`, `PhpstanSettings`), and no justification makes one acceptable:

- a comment `@phpstan-ignore`, `phpcs:`, `@codeCoverageIgnore`, `@infection-ignore`, `@psalm-suppress`,
  `@php-cs-fixer-ignore`, `jscpd:ignore`, `@requires`, `@coversNothing` or `@doesNotPerformAssertions`;
- `markTestSkipped`, `markTestIncomplete`, `expectNotToPerformAssertions`, or the PHPUnit attributes
  `CodeCoverageIgnore`, `CoversNothing`, `DoesNotPerformAssertions` and `Requires…` (a test that runs only under a
  condition);
- PHPStan settings, as PHPStan resolves them, includes and local `phpstan.neon` counted, with a level other than
  `max`, an ignored error or a baseline, an `excludePaths`, no strict rules, no Orbel rules, or a folder of code
  (`autoload` PSR-4 folders of composer.json, and `tests/`) left out of `paths`;
- an `<exclude>` in `phpunit.xml(.dist)`, an ignored mutant or a mutator turned off in `infection.json5`, a path
  left out of PHP-CS-Fixer, an `<issueHandlers>` or `<ignoreFiles>` in `psalm-taint.xml`, an ignored advisory of
  `composer audit`.

These need a human or AI review, as no tool sees them: never loosen a test or an assertion to make it pass, never
mock a real behaviour to hide a failure, never raise a limit or a legacy ceiling, never turn a rule of
PHP-CS-Fixer off, never split code into meaningless pieces to pass a limit, never invent a file, symbol, API,
command or result, never keep dead code or an unused abstraction. A file outside the analysed paths (fixtures,
stubs) holds no code that runs.

## Before you hand back

1. Read your own diff: over-engineering, dead code, useless comments, vague names, a limit worked around by
   splitting code into meaningless pieces.
2. Run `php bin/orbel check` and read its whole output.
3. Fix each failure at its root, without turning a rule off or changing a test to make it pass.
4. Report what you ran and its result, what failed, and what you could not verify and why.

## Git

- Conventional Commits. A pull request holds exactly one commit (`Single commit` check): squash before review.
- Fixes and features go to the default branch `1.x`; breaking changes of the public API to `main` (`RELEASES.md`).
