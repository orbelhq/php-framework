<p align="center">
  <picture>
    <source media="(prefers-color-scheme: dark)" srcset="https://raw.githubusercontent.com/orbelhq/php-framework/3.x/.github/art/orbel-logotype-reverse.svg">
    <img src="https://raw.githubusercontent.com/orbelhq/php-framework/3.x/.github/art/orbel-logotype.svg" alt="Orbel" width="260">
  </picture>
</p>

<p align="center"><strong>Production APIs, domain by domain.</strong></p>

## About Orbel

> [!NOTE]
> This repository holds the core of Orbel for PHP. To build an API, go to the
> [skeleton](https://github.com/orbelhq/php/tree/4.x).

> [!IMPORTANT]
> Orbel 4 is in preparation: this branch holds no code yet. The current version is
> [Orbel 3](https://github.com/orbelhq/php-framework/tree/3.x).

Orbel is an open source framework for JSON APIs that run in production. You write the rules of your business in plain
language, one domain at a time, and the code follows them. The core carries the difficult part, so that a project stays
short and pleasant to read. Orbel 4 is designed to bring:

- Addresses declared in one line, with who may call them.
- Strict validation of every request, and errors in one standard format.
- One code for SQLite, MySQL and PostgreSQL, with transactions and migrations.
- Background work, after an event or at a fixed time.
- Sessions, passwords, roles and limits on requests.
- Files, and messages by email, SMS and push.
- Logs, metrics and traces.
- An OpenAPI document written from the code.
- One command that checks that the code and the rules say the same thing.

Orbel shares one design in PHP, [Go](https://github.com/orbelhq/go-framework/tree/4.x),
[Rust](https://github.com/orbelhq/rust-framework/tree/4.x), [Node.js](https://github.com/orbelhq/node-framework/tree/4.x)
and [Kotlin](https://github.com/orbelhq/kotlin-framework/tree/4.x), and follows the style of each language.

## Learning Orbel

The documentation of Orbel 4 will come with its first release. To build an API today, start with the
[installation guide of Orbel 3](https://orbelhq.com/php/3.x/installation).

## Contributing

Thank you for considering contributing to Orbel! The [contribution guide](CONTRIBUTING.md) says what helps today, and what
we ask of a change.

## Code of Conduct

To keep the Orbel community welcoming to all, please read and respect the
[Code of Conduct](https://github.com/orbelhq/.github/blob/main/CODE_OF_CONDUCT.md).

## Security Vulnerabilities

Please do not open a public issue for a security problem: follow the
[security policy](https://github.com/orbelhq/php-framework/security/policy).

## License

Orbel is open source software licensed under the [MIT license](https://github.com/orbelhq/php-framework/blob/3.x/LICENSE).
