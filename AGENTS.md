# Write the core of Orbel for PHP

This repository is the core: the difficult work that people who build an API never see. It is not the
[skeleton](https://github.com/orbelhq/php) that they receive. These rules have no exception. When one of them blocks
you, stop and say so: it changes for everyone, or not at all.

## Never invent
- The rules of Orbel 4.0 decide what the core does, and your task names those that it builds. What they do not say does
  not exist: ask. If you cannot read them, ask.
- Before you propose or write a name or a behavior that a project will see, follow the skill `challenge-api`
  (`.agents/skills/challenge-api/SKILL.md`), each time, even when nobody asks.
- Open the source or the official documentation before you use a function, an option, an RFC or a package. Never write
  one from memory.
- Say what you ran and what it answered. What you did not run is "not checked", never "it works".
- Do what was asked, and nothing more: no option, no hook, no file "for later".

## The limits
The CI refuses what goes over, in `src/` and in `tests/`. The way out is a better design: the tricks of the last column
are refused too, by the CI or by the reader.

| Limit | When you reach it | Never |
| --- | --- | --- |
| 3 parameters; 7 to create an object | Name the value that groups those that go together, or split the function by responsibility | An array of named fields, a variadic, a setter called before the real method |
| 20 lines in a function | Name one of its steps after what it does | `part1()` and `part2()`, two statements on one line |
| 2 levels of nesting | Send the abnormal case out first, or name the inner block | The same nesting hidden in closures |
| 10 paths, cognitive complexity of 15 | A `match`, an enum, or one function for each case | A long condition moved to a variable |
| 200 lines in a file | It has two reasons to change: the second gets its own class | A trait or a parent that only holds the rest |
| 120 characters in a line, comments and texts included; aim for 80 | Put each argument on its own line, name a part of it, or write a shorter sentence | A name cut short |

A class that only carries data has no limit of fields. Blank lines and comments do not count towards the length of a
function or a file.

No `@phpstan-ignore`, `phpcs:`, `@codeCoverageIgnore`, `@`, baseline, local configuration or skipped test. A `@var`
never changes a type that PHPStan found: check the value, and refuse it when it is wrong.

## Where things go
- `src/<Capability>/`: `Domain`, `Decimal`, `Application`, `Routing`, `Validation`, `Http/Message`, `Http/Server`,
  `Http/Client`, `Http/OpenApi`, `Http/Webhooks`, `Persistence`, `Cache`, `Redis`, `Lock`, `Clock`, `Jobs`, `Security`,
  `Security/ApiKeys`, `Observability`, `Files`, `Files/Filesystem`, `Notifications`, `Composition`,
  `Composition/Container`, `Composition/Discovery`, `Composition/Package`, `Config`, `Console`, `Testing`. A new folder
  is a decision: ask.
- Only `Orbel`, which a project starts, and `CompositionRoot`, which connects the folders, are outside of a folder.
- `Domain` and `Decimal` are what the business of a project uses. They know only PHP: no database, no HTTP, no clock, no
  chance, and nothing else of the core.
- Each folder has its own errors. Outside `Domain`, no class extends a refusal of the business, such as `Conflict`.
- Each folder is a package in the making: its `composer.json` names the folders and the packages that it uses, and the
  root one replaces it. A folder uses another one only when the list in `ComponentsTest` allows it, and two folders
  never need each other.
- One class per file, interfaces included. No file holds a bit of everything.
- The core knows no business, and never the skeleton.
- The standard library first, then a well-known package, then our code. A new package is a decision: ask.

## Design
| Principle | Here, it means |
| --- | --- |
| Single responsibility | You can say what a class does in one sentence, without "and" |
| Open/closed | A new database or provider is a new class behind the same interface, not one more `if` in five files |
| Liskov substitution | A class keeps every promise of its interface: no "not supported", no caller that asks which one it has |
| Interface segregation | A caller receives only the methods that it calls |
| Dependency inversion | The constructor receives what it needs. Nothing calls the container, a global or a static state |
| Don't repeat yourself, single source of truth | A rule, a number or a name is written once. The rest reads it |
| Rule of three | Two pieces that look alike may stay apart. The third time, name what they share |
| Keep it simple | You can follow a request from its route to the database by reading the code |
| You aren't gonna need it | An interface has two implementations today, or hides what is outside. Otherwise it is a class |
| Separation of concerns | SQL stays in `Persistence` and the stores, HTTP in `Http` |
| Law of Demeter | A method talks to what it holds, not to `$a->b()->c()` |
| Tell, don't ask | The object that has the data decides. Do not read its state to decide for it |
| Command-query separation | A method changes something or answers. Never both, unless atomicity needs it: say why |
| Composition over inheritance | One level of inheritance at most. Classes are `final`, or `abstract` |
| Least privilege | Everything is `private` until somebody needs it. What a project can call is small, and listed |
| Fail fast | A wrong setting stops the start. A wrong value is refused where it enters. No error is swallowed |
| Least astonishment | The name says everything that the method does, side effects included |
| Boy scout rule | Leave the code that you touch cleaner. The rest goes in another pull request |
| No premature optimization | Choose the right algorithm first. Any other speed-up comes with a measure, before and after |

## Cost
- Know the cost of what you write, in time and in memory, for `n` rows or `n` fields. Look up by key rather than search
  a list inside a loop: O(n), not O(n²).
- A number of queries never depends on a number of rows. Read together what is used together.
- Nothing grows without a limit: a list has a maximum, a large set is read in batches, a cache has a size and an end.
- What only depends on the code, such as routes and constructors, is computed once, at the start.
- A function that reads rows has a test that counts its queries with 10 and with 1,000 rows, and finds the same number.
  When a cost is not linear and cannot be, a comment gives it and says why.

## PHP
- [PER Coding Style](https://www.php-fig.org/per/coding-style/), [PSR-1](https://www.php-fig.org/psr/psr-1/),
  [PSR-4](https://www.php-fig.org/psr/psr-4/), `declare(strict_types=1)`.
- `final readonly class` when nothing changes, promoted properties, typed enums, exhaustive `match`, named constructors
  such as `Order::place()`, native attributes. No getter that only returns a property.
- No `mixed` that travels: read the unknown value at the edge, and give it a type there. No `float` for an amount.
- SQL is a fixed text, and each value a parameter. It runs on SQLite, MySQL and PostgreSQL.
- Methods of the same theme stay together. When a class has several families of them, each one is a trait in its own
  file, with one theme and a clear name. A trait never hides a class that is too big: that one becomes several classes.
- The process serves many requests: no static or shared property keeps something of one of them.

## Names and comments
- Plain English, whole words: `quantity`, not `qty`. A boolean reads as a question: `isPaid`. The same thing has the
  same name everywhere.
- No name is invented. Take the first word that fits: the one of a standard, then of the language, then of the business
  (here, the words of DDD), otherwise a common word that says what the thing does. Replace a name that nobody
  understands without opening the code. A name that a project writes or receives never changes without a decision: ask.
- Never Manager, Helper, Util, Common, Misc, Data, Impl, Base, even when a standard uses the word, nor a number that
  separates two versions.
- A number that means something is a constant with a name. A condition with several parts is a function with a name.
- No parameter that is true or false and chooses what a function does: write two functions, each with its name.
- A file reads from top to bottom: the most important first, then what it calls.
- The code explains itself: no comment by default, in the tests too. Before you write one, look for a better name. Keep
  it only for a reason that the code cannot show, and that a reader would get wrong without it. It is one short, precise
  sentence, in plain and correct English.
- What a project calls has one short sentence when its name does not say what it is for: the reader sees it in the
  editor, without opening the core. Any other docblock only gives a type that PHP cannot write, such as `list<Money>`.
  No documentation file that nobody asked for.

## Tests
- Write the test first, and see it fail for the right reason. A corrected bug keeps the test that shows it.
- A test names the behavior: `testRefusesAnExpiredToken`. It checks what the caller sees, not how it is done.
- A test has the same folder in `tests/` as its class in `src/`, and `OrderTest` checks `Order`. What concerns the whole
  core is in `tests/Architecture`.
- `vendor/bin/phpunit --testdox` reads as a description. A set of values has a name, or a `#[TestDox]` that shows them.
- Test both sides of a limit, and the failure: a lost connection, a duplicate, two calls at once.
- A test checks one thing, and needs no other test before it. Every line of the code is run by a test, and the CI
  refuses the others. A test that checks nothing only hides them.
- Never change a test to make it pass, unless the rule itself changed. Then say it.

## Check
With PHP 8.5, [PCOV](https://github.com/krakjoe/pcov) and Docker, and next to this repository the
[shared checks](https://github.com/orbelhq/.github) and the
[common tests](https://github.com/orbelhq/conformance):

```bash
git clone https://github.com/orbelhq/.github ../.github
git clone https://github.com/orbelhq/conformance ../conformance
composer install
../.github/checks/php/check --fix
../.github/checks/php/conformance/run ../conformance 6 . /tmp/coverage
../.github/checks/coverage php . /tmp/coverage
```

Correct the cause of the first refusal, then start again until `check: OK`. A tool cannot judge the rest, so follow the
skill `review-change` (`.agents/skills/review-change/SKILL.md`) before you give your change.

Then say what changed, what you ran, and what remains uncertain. Merging and publishing belong to a maintainer.
