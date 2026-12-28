<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/orbelhq/php-framework/3.x/.github/art/orbel-logotype-reverse.svg">
    <img src="https://raw.githubusercontent.com/orbelhq/php-framework/3.x/.github/art/orbel-logotype.svg" alt="Orbel" width="260">
  </picture>
</p>

<p align="center"><strong>Production APIs, domain by domain.</strong></p>

> [!IMPORTANT]
> **Orbel 4 is in preparation.** This branch holds no code yet, and nothing on this page can be installed. What
> follows is the plan, and it can still change. To build an API today, use [Orbel
> 3](https://github.com/orbelhq/php-framework/tree/3.x).

## About Orbel

Orbel is an open source framework for JSON APIs that run in production. An API is cut by business domain: orders,
products, receipts. Each domain has a page of rules in plain language, `RULES.md`, and code that does what the page
says. A person writes the rules, a developer or an AI agent writes the code, and a tool refuses any gap between the
two.

Orbel exists in PHP, Go, Rust, Node.js and Kotlin. An API answers the same way in the five languages, and its code
follows the official style of each one.

## Core or Skeleton?

| | The core | The skeleton |
| --- | --- | --- |
| Repository | `php-framework`, this one | [`php`](https://github.com/orbelhq/php/tree/4.x) |
| What it is | What runs the API, behind the scenes | The project that you receive and fill |
| Who opens it | The people who build Orbel | The people who build an API with Orbel |
| What we ask of it | To carry all the difficulty | To be simple, short and pleasant |

This page is for the people who build Orbel. To create an API, go to the
[skeleton](https://github.com/orbelhq/php/tree/4.x).

## What the Core Will Carry

One folder of `src/` for each capability, with the same capabilities in the five languages:

| Folder | Its job |
| --- | --- |
| `Primitives` | The pure bricks of a business: entities, identifiers, money, dates, refusals. No database, no HTTP |
| `Action` | What an action receives and returns: the caller, a view, a page of a list |
| `Routing`, `Validation`, `Http` | The way of a request: address, strict reading of the JSON, response, RFC 9457 errors, OpenAPI |
| `Persistence` | SQLite, MySQL and PostgreSQL behind the same code: transactions, locks, versions. Redis if you want it |
| `Jobs` | What happens after an event, later, or at a fixed time |
| `Security` | Sessions, passwords, roles, limits on requests |
| `Observability` | Logs, metrics and traces |
| `Files`, `Notifications` | Files received and sent back, messages by email, SMS and push |
| `Container`, `Config` | The assembly of the classes and the settings, both checked at the start |
| `Console`, `Testing`, `Check` | The commands of a project, its tests, and the tool that refuses what breaks a rule |

What only some projects need, such as webhooks, will live in official packages. What depends on a product stays in the
project.

## Principles

When two of them pull apart, the higher one wins.

1. **Safe and correct from the first day.** No lost data, no route left open by mistake.
2. **A pure business.** The rules of a company depend on no technique.
3. **Code that explains itself.** Business names and strict types come before comments.
4. **Quick to write.** An action reads like a short script, and the core carries the plumbing.
5. **Fast.** Reads and writes are apart, and speed is measured, never assumed.

## Roadmap

| Step | What it delivers | Status |
| --- | --- | --- |
| 1. The rules | How a project is written, how an API answers, what the core promises | In progress |
| 2. The conformance suite | One set of tests that calls a running server, whatever its language | To do |
| 3. The first core and its skeleton | PHP opens the way for the four other languages | To do |
| 4. The official packages | What only some projects need | To do |
| 5. Go, Rust, Node.js and Kotlin | The same capabilities, judged by the same suite | To do |
| 6. Orbel 4.0 | The five languages, released together | To do |

## Contributing

Thank you for considering contributing to Orbel! The design comes first, so this branch takes no code until step 1 is
done. Here is what helps today:

- **Share a need or an idea for Orbel 4.** Open an [issue](https://github.com/orbelhq/php-framework/issues) titled
  `RFC: ...` and say that it is about 4.x. Start from the problem and give an example of an API that meets it.
- **Tell us what slows you down in Orbel 3.** It is the best guide for what comes next.
- **Fix a bug of the current version.** Orbel 3 is maintained: follow its
  [contribution guide](https://github.com/orbelhq/php-framework/blob/3.x/CONTRIBUTING.md) and send your pull request to
  `3.x`.

Questions, bugs and ideas all go to the [issues of php-framework](https://github.com/orbelhq/php-framework/issues),
whatever the language.

### Does It Belong in the Core?

Three questions decide where a feature goes:

1. Does almost every API need it, whatever its business?
2. Is it independent of the choices of a product?
3. Is it dangerous or hard to write yourself?

Three times yes, it goes in the core, asleep until a project asks for it. Hard, but useful to some projects only: an
official package. If it depends on the product, it stays in the project.

### What We Will Ask of the Code

- **PHP decides the style.** [PER Coding Style](https://www.php-fig.org/per/coding-style/), PSR-1 and PSR-4, with
  PHP-CS-Fixer, PHPStan at its highest level and `composer audit`. No warning is silenced.
- **The simplest form wins.** Three parameters at most, short functions, and no layer that brings nothing.
- **No magic.** You can follow a request from its route to the database by reading the code.
- **The standard library first,** then a recognized library, then our own code.
- **The test comes before the code,** and it fails first.
- **No local exception.** A rule that gets in the way is changed for everyone, never bypassed.

The setup of the project and its commands will be written here with the first lines of code.

## Orbel in Other Languages

[Go](https://github.com/orbelhq/go-framework/tree/4.x) ·
[Rust](https://github.com/orbelhq/rust-framework/tree/4.x) ·
[Node.js](https://github.com/orbelhq/node-framework/tree/4.x) ·
[Kotlin](https://github.com/orbelhq/kotlin-framework/tree/4.x)

## Code of Conduct

To keep the Orbel community welcoming to all, please read and respect the
[Code of Conduct](https://github.com/orbelhq/.github/blob/main/CODE_OF_CONDUCT.md).

## Security Vulnerabilities

Please do not open a public issue for a security problem: follow the
[security policy](https://github.com/orbelhq/php-framework/security/policy).

## License

Orbel is open source software licensed under the
[MIT license](https://github.com/orbelhq/php-framework/blob/3.x/LICENSE).
