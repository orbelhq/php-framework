# Contributing to Orbel

Thank you for helping. These rules keep the core small, predictable and easy for humans and AI agents to read.

## Before you code

- Bug: open an issue with a failing example, or send a pull request with a failing test and its fix.
- New feature in the core: open an issue titled `RFC: ...` first. Describe the problem, the proposed API,
  and how it behaves in PHP, Go and Rust. Code comes after the RFC is accepted.

## Branches

- Send fixes and features to the default branch (`0.x`).
- Breaking changes go to `main`, which prepares the next major version.

See [RELEASES.md](RELEASES.md).

## Definition of done

```bash
composer install
php bin/orbel check   # style, static analysis and tests: must pass
```

- PHPStan at level max with strict rules, no baseline, no `@phpstan-ignore`.
- PER Coding Style 2.0, `declare(strict_types=1)` everywhere, `final` classes by default.
- No static mutable state, no global functions, no magic methods: the core runs in worker mode.
- A module only depends on `Http`, `Container` and PSR interfaces.
- Functions under 30 lines, files under 300 lines, 4 parameters at most, 3 levels of nesting at most.
- Every behaviour change comes with a test.

## Commits

A pull request holds exactly one commit to be merged: squash your work before asking for review
(`git rebase -i 0.x`, then `git push --force-with-lease`). The `Single commit` check enforces it.
Merge-up pull requests between release branches (`0.x` into `main`) are the only exception.

Use [Conventional Commits](https://www.conventionalcommits.org): `feat(routing): add slug parameters`,
`fix(validation): ...`. Mark breaking changes with `!`. Sign off your commits (`git commit -s`):
contributions are accepted under the [Developer Certificate of Origin](https://developercertificate.org).
