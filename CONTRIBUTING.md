# Contributing to Orbel

Thank you for helping. These rules keep the core small, predictable and easy for humans and AI agents to read.

## Your first contribution

You need no access to the organization: work on your own fork, and nothing you do can change the
official branches until a maintainer merges your pull request.

```bash
# 1. Fork orbelhq/php-framework on GitHub, then:
git clone https://github.com/<you>/php-framework.git && cd php-framework
git remote add upstream https://github.com/orbelhq/php-framework.git
git switch -c fix/route-slug upstream/1.x   # one branch per change, from the default branch

# 2. Work, then check
composer install
php bin/orbel check

# 3. One commit, then open the pull request against 1.x
git commit -s -m "fix(routing): accept dashes in slug parameters"
git push -u origin fix/route-slug
```

Keep your branch up to date with `git fetch upstream && git rebase upstream/1.x`, then
`git push --force-with-lease`. Never merge `1.x` into your branch.

## Before you code

- Read [ARCHITECTURE.md](ARCHITECTURE.md): it shows where each feature lives and how to extend it.
- Bug: open an issue with a failing example, or send a pull request with a failing test and its fix.
- New feature in the core: open an issue titled `RFC: ...` first. Describe the problem, the proposed API,
  and how it behaves in PHP, Go and Rust. Code comes after the RFC is accepted.

## Branches

- Send fixes and features to the default branch (`1.x`).
- Breaking changes go to `main`, which prepares the next major version.

See [RELEASES.md](RELEASES.md).

## Definition of done

```bash
composer install
php bin/orbel check   # style, static analysis and tests: must pass
```

- PHPStan at level max with strict rules, no baseline, no `@phpstan-ignore`.
- PER Coding Style 2.0, `declare(strict_types=1)` everywhere, `final` classes by default.
- No static mutable state, no global functions, no magic methods (except the read-only `Resource::__get()`): the core runs in worker mode.
- A module only depends on `Http`, `Container` and PSR interfaces.
- Functions under 30 lines, files under 300 lines, 4 parameters at most, a cyclomatic complexity of 10 at most,
  3 levels of nesting at most: PHPStan checks them in `src/`.
- Line coverage stays at 100 %, without excluding code, and `src/` has no duplicated block: the `Coverage` and
  `Duplication` jobs of the CI check them. What only the server does is behind an interface that a test replaces:
  `Orbel\Http\Sapi` sends the headers, `Orbel\Console\ProcessRunner` runs the commands. The FrankenPHP worker is
  the function of `tests/Fixtures/frankenphp-worker.php`, loaded by a test that runs in its own process.
- The `Mutation` job runs [Infection](https://infection.github.io) on the lines of `src/` that the pull request
  changes: the tests must kill 85 % of the mutants at least. Locally, with the phar of Infection:
  `php infection.phar --git-diff-lines --git-diff-base=origin/1.x --min-msi=85`. The `Mutation` workflow mutates
  the whole of `src/` every Monday; its log lists the mutants that survive.
- Every behaviour change comes with a test.
- A change to a module or an extension point updates [ARCHITECTURE.md](ARCHITECTURE.md).

## Commits

A pull request holds exactly one commit to be merged: squash your work before asking for review
(`git rebase -i 1.x`, then `git push --force-with-lease`). The `Single commit` check enforces it,
and pull requests are merged with "Squash and merge": no branch ever holds a merge commit.

Use [Conventional Commits](https://www.conventionalcommits.org): `feat(routing): add slug parameters`,
`fix(validation): ...`. Mark breaking changes with `!`. Sign off your commits (`git commit -s`):
contributions are accepted under the [Developer Certificate of Origin](https://developercertificate.org).

## Access and roles

- Contributors work from a fork and need no role in the organization.
- Regular contributors can be given the **Write** role on a repository: they push branches there and
  open pull requests, but the rulesets still apply to them (no direct push, no force push, CI and a
  single commit required on `1.x`, `main` and `N.x`).
- Only maintainers hold the **Admin** role, the one that can bypass the rulesets. They merge pull
  requests, publish releases and fast-forward `main`.
- A pull request is merged only after the approval of the maintainer named in `.github/CODEOWNERS`.
