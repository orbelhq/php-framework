# AGENTS.md — Orbel PHP core

The single source of rules for this repository, for every person and every AI agent. `CLAUDE.md`,
`.github/copilot-instructions.md` and `.cursor/rules/project.mdc` only point here: never copy a rule into them.

This is the core of the Orbel framework (`orbel/framework`, namespace `Orbel\`, code in `src/`). Application code
never lives here: it lives in a project created from the skeleton `orbel/php`, which applies the same limits through
`extension.neon`.

## Verify

```bash
composer install       # also enables the hooks of .githooks
composer check         # orbel check, then composer audit: everything, before declaring a task done
php bin/orbel check    # bypasses, style, PHPStan max with the Orbel rules, PHPUnit; --json for machines
```

A task is finished only when `composer check` passes. The pre-commit hook runs `orbel check`; the pre-push hook and
the `PHP` jobs of the CI run `composer check`. The CI also blocks on: 100 % line coverage, 85 % of the mutants of the
changed lines killed (Infection), no duplicated block (jscpd), Psalm taint analysis, lowest dependencies, PostgreSQL and MySQL,
and one commit per pull request. Run the tests as a user other than root.

## Limits

`src/PHPStan` checks them on every analysed file, `bin/orbel` and the tests included (`extension.neon`); the numbers
are in `FunctionSizeRule::STRICT`.

| Measure | Limit |
| --- | --- |
| Cyclomatic complexity of a function | 5 |
| Statements in a function | 12 |
| Lines of a function | 20 |
| Nesting of blocks | 2 |
| Parameters of a function or a constructor | 3 |
| Lines of a file / characters of a line | 300 / 120 |

- Complexity: 1, plus 1 for each `if`, `elseif`, loop, `case` and `match` arm other than the default, `catch`,
  ternary, `&&`, `||`, `and`, `or`, `??` and `??=`. Statements: every statement of the body, closures included,
  except the `else`, `elseif`, `case`, `catch` and `finally` clauses. Nesting: `if`, loops, `switch`, `try` and a
  closure each open a level. A closure counts in its function and is also checked alone.
- Not counted, as they say what there is and not what to follow: the parameters of a value, which are the public
  promoted properties of a `readonly` class whose constructor is empty; the lines of a function that only returns a list
  of routes and groups, without a closure; the parameters of the closure given to `set_error_handler()`, which PHP sets.
- A variadic parameter is never read by position, `$place[0]`: it would hide parameters (`VariadicRule`).
- No other function is exempt: there is no list of functions that keep higher ceilings.

## Parity

The cores of all languages share one design: the same responsibilities, modules and boundaries, the same names for
the same concepts, the same behaviour, a public API in the same spirit. [The table of the cores](https://github.com/orbelhq/.github/blob/main/parity/cores.md)
says where each one keeps each concept.

- A version differs only where an idiom, the official tools or the style guide of its language require it; the table
  names that reason (`idiom:`). Any other difference is a drift to fix (`gap:`), never a choice.
- A new module, or a new role for one, enters the table first. Blocking, in CI (`Parity`): a file that no concept
  holds, or a file of the table that is missing. In review: behaviour, names and public API, which no tool compares.
- Share the concept, write native PHP: never translate the code of another core.

## Architecture

- [ARCHITECTURE.md](ARCHITECTURE.md) describes the request flow and each module; read it before a change and
  update it when a module or an extension point changes.
- Each folder of `src/` is a module. `orbel.modules` in `phpstan.neon.dist` lists the modules each one uses;
  `orbel check` refuses a cycle in that map, the rules any other use, and `LayoutTest` a line that no code needs any
  more. A folder the map does not list uses no other module. `Foundation` wires the modules together. `Codec` uses none, and `Http` never the database.
- In an application, a domain is a flat folder with a file per role: routes, controller, params, service, model and
  response. `make resource` writes this layout. `RoleRule` holds each class to its role, and `TablesRule` follows the
  types through the project: only the service uses the storage or what leads to it, only the controller HTTP,
  and another domain or a seed goes through the service, with its params and its model. A rich domain may use the layers `Domain`, `Application`, `Infrastructure` and `Interfaces`;
  `PureRule` keeps its `Domain`, and what `orbel.pure` lists, free of Orbel.
- No speculative abstraction, factory, empty layer or pass-through class: a file or an abstraction that brings no
  real value is deleted.

## Code

- `declare(strict_types=1)` in every file, PER Coding Style 3.0, `final` classes, `readonly` when possible.
- No static mutable state, no `$GLOBALS`, no magic methods, no static facades: the app runs in FrankenPHP
  worker mode.
- A file operation goes through `Orbel\Filesystem\Files`, a folder operation through `Orbel\Filesystem\Folders`,
  never through `@` or an unchecked `false`.
- Names say the business or technical role. A class, function, method, property, constant, enum case, parameter or
  variable whose name holds the word `data`, `item(s)`, `temp`, `tmp`, `helper`, `manager`, `util(s)`, `misc`,
  `stuff`, `thing`, `foo`, `bar` or `baz` is refused (`NamingRule`).
- Comments and PHPDoc say what the code cannot: a reason, a unit, a contract, a type PHP cannot express. No comment
  that repeats the code, no commented-out code.
- Critical paths (routing, parsing, the container, middleware, serialization) keep the best time and memory
  complexity: no quadratic loop, no allocation per request that a worker could make once. State the complexity of
  a change to them in the pull request.
- Every behaviour change has a test. An error of a request is an `HttpException`, a refusal of a business rule an
  error of `Orbel\Domain`; both render as RFC 9457.
- The wire contract is shared and owned by neither core: statuses, headers, the problem+json and {data, meta} shapes
  and the security defaults follow the RFCs; a divergence there is a bug in whichever core breaks the standard.
- The code is native: the style of the API, the spelling of names, CLI and validation syntax, error handling and
  runtime model follow PHP's conventions. The reference of a behaviour is the standard, never another core: test it
  against the standard.
- Code, comments, messages and documentation in English.

## Never

`orbel check` runs PHP-CS-Fixer with `php-cs-fixer.php` and PHPStan at `max` with the strict and the Orbel rules,
both on every file of the code of the project, whatever its own settings say; `orbel.modules` and `orbel.pure` are the only
settings of PHPStan it reads. It refuses these (`Bypasses`, `ProjectSettings`), and no justification makes one acceptable:

- a PHP file of a project out of `bootstrap/`, `bootstrap/middleware/`, `database/`, `examples/`, `public/`, `src/` and
  `tests/`, but for the commands of `composer.json` and the settings of a tool, whose name starts with a dot;
- a folder `Http/` of a domain, the former name of its layer `Interfaces/`;
- a comment `@phpstan-ignore`, `phpcs:`, `@codeCoverageIgnore`, `@infection-ignore`, `@psalm-suppress`,
  `@php-cs-fixer-ignore`, `jscpd:ignore`, `@requires`, `@coversNothing` or `@doesNotPerformAssertions`;
- `markTestSkipped`, `markTestIncomplete`, `expectNotToPerformAssertions`, `addToAssertionCount`, or the PHPUnit
  attributes `CodeCoverageIgnore`, `CoversNothing`, `DoesNotPerformAssertions`, `IgnoreDeprecations`,
  `IgnorePhpunitDeprecations`, `WithoutErrorHandler` and `Requires…` (a test that runs only under a condition);
- a test that fails, warns, is risky, skipped or incomplete, raises a deprecation or a notice, or ends PHP early
  with `exit(0)`: `orbel check` runs every `*Test.php` and `*.phpt` of `tests/` without
  `phpunit.xml(.dist)`;
- a map `orbel.modules` that cannot be read from `phpstan.neon.dist`, or that has another shape or a cycle;
- a file name that is not UTF-8 or holds a `\`;
- an extension of PHPStan that `phpstan/extension-installer` loads: the analysis does not run (`PhpstanExtensions`);
- an `<exclude>` in `phpunit.xml(.dist)`, which the coverage reads, an ignored mutant or a mutator turned off in
  `infection.json5`, an `<issueHandlers>` or `<ignoreFiles>` in `psalm-taint.xml`, an ignored advisory of
  `composer audit`;
- a link to a folder in the code of the project: every PHP file but those of `.git`, `node_modules`, `storage` and
  `vendor` at its root, and the commands of the `bin` section of `composer.json`, is read.

These need a human or AI review, as no tool sees them: never loosen a test or an assertion to make it pass, never
mock a real behaviour to hide a failure, never raise a limit, never turn a rule of
PHP-CS-Fixer off, never split code into meaningless pieces to pass a limit, never invent a file, symbol, API,
command or result, never forge the result of a tool, never hide an error with `error_reporting()`, `@` or an error
handler of a test, never keep dead code or an unused abstraction. A file that is not analysed (a `.phps`
fixture, a stub) holds no code that runs.

## Before you hand back

1. Read your own diff: over-engineering, dead code, useless comments, vague names, a limit worked around by
   splitting code into meaningless pieces.
2. Check the parity: a change of a module, a concept or a behaviour matches the other cores and their table, or a
   named idiom explains the difference.
3. Run `composer check` and read its whole output.
4. Fix each failure at its root, without turning a rule off or changing a test to make it pass.
5. Report what you ran and its result, what failed, and what you could not verify and why.

## Git

- Conventional Commits. A pull request holds exactly one commit (`Single commit` check): squash before review.
- Fixes and features go to the default branch `3.x`; breaking changes of the public API to `main` (`RELEASES.md`).
