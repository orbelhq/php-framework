# Upgrade guide

Each version that requires a change in your code has a section here, newest first.
Patch releases never need one.

## From 3.x to 4.0

- Require `orbel/framework` `^4.0` and `orbel/doctrine` `^1.0` in `composer.json` (and `orbel/capsule` `^4.0` if you use
  it), then run `composer update -W`. For a release candidate, write `^4.0@rc` and `^1.0@rc`.
- Orbel no longer stores the models: `Tables`, `Table`, `#[Unique]`, `Model::make()` and `ModelException` are gone.
  `orbel/doctrine` stores them with Doctrine ORM. The tables, the migrations, the routes and the JSON do not change.
  `orbel make resource` and `orbel make api` write a domain to compare with.

  A model is a class whose fields change, no longer `readonly`:

  ```php
  // 3.x
  #[Model]
  final readonly class User
  {
      public int $id;

      #[Unique]
      public string $email;
  }

  // 4.0
  #[Model]
  #[Entity]
  final class User
  {
      #[Id, GeneratedValue, Column]
      public private(set) int $id;

      #[Column]
      public private(set) string $email;
  }
  ```

  The service asks for `Orbel\Doctrine\Entities`, no longer for `Tables`:

  | 3.x, `$table` | 4.0, `$entities` |
  | --- | --- |
  | `paginate($page, $params)` | `page(User::class, $page, $params)` |
  | `find($id)` | `store()->find(User::class, $id) ?? throw new NotFoundException('...')` |
  | `first(['email' => $email])` | `store()->getRepository(User::class)->findOneBy(['email' => $email], ['id' => 'ASC'])` |
  | `findMany($ids)` | `store()->getRepository(User::class)->findBy(['id' => $ids])`, a list, no longer by id |
  | `create($values)` | In `transaction()`: `$store->persist($user)`, the user made by `fill(new User(), $values)` |
  | `update($id, $values, $check)` | In `transaction()`: read the row with `LockMode::PESSIMISTIC_WRITE`, call `$check`, then `fill($user, $values)` |
  | `change($id, $rule, $check)` | In `transaction()`: read the row and call `$check` as above, then the method of the model, which changes its own fields |
  | `delete($id, $check)` | In `transaction()`: read the row and call `$check` as above, then `$store->remove($user)` |
  | `$tables->replica()->of(User::class)` | `replica()` |

  A field that the table sets by `DEFAULT` has its value in the class: `public private(set) bool $active = true;`. A
  value taken by another row answers `409` by its `UNIQUE` constraint. To keep the `422` of `#[Unique]`, the service looks
  for the value first, and throws `new TakenException('email')` when another row than the one it changes has it.

  A transaction that adds a row to a parent, such as a line to an order, and changes that parent reads the parent first
  with `LockMode::PESSIMISTIC_WRITE`. On PostgreSQL, two requests that add their row first would wait for each other, and
  one of them would answer `503`.
- A text too long for its column, or a number out of its range, answers `409` for any statement of the project, as it did
  for a `Table`.
- `bootstrap/routes.php` is no longer read: delete it, and Orbel serves each folder of `src/` that has its routes. What it
  held beside the domains goes to `bootstrap/app.php`, with the number of versions when there is more than one:

  ```php
  // 3.x, bootstrap/routes.php
  return static fn(Application $app): Application => OrderModule::register($app)
      ->version(1, UserRoutes::all())
      ->version(2, UserV2Routes::all())
      ->deprecate(1, '2027-01-01');

  // 4.0, bootstrap/app.php
  return static fn(Application $app): Application => $app
      ->versions(2)
      ->deprecate(1, '2027-01-01');
  ```

  The routes of a domain are at the root of its folder: `src/Users/UserRoutes.php`, and `src/Users/UserV2Routes.php` for
  what version 2 changes. A domain that changes nothing answers in version 2 as in version 1.
- The module of a domain in layers, `src/Orders/OrderModule.php`, gives its routes instead of serving them:

  ```php
  // 3.x
  public static function register(Application $app): Application
  {
      $app->services([OrderRepository::class => SqlOrderRepository::class]);

      return $app->version(1, OrderRoutes::all());
  }

  // 4.0
  public static function routes(Application $app): array
  {
      $app->services([OrderRepository::class => SqlOrderRepository::class]);

      return OrderRoutes::all();
  }
  ```

- In a domain in layers, the folder `Http/` becomes `Interfaces/`. For each one, here `Orders`: move
  `src/Orders/Http` to `src/Orders/Interfaces`, then write `App\Orders\Interfaces` for `App\Orders\Http` in the lines
  `namespace` and `use`. `orbel check` names the folder that is left. `Infrastructure/Http/`, for the client of another
  API, keeps its name.
- A project on PostgreSQL installs the extensions `pgsql` and `sockets` of PHP. `pdo_pgsql` serves only a connection that
  the project opens itself, `new Database(new PDO('pgsql:...'))`, which has no limit on a server that is frozen.
- A `bytea` column of PostgreSQL gives a string: remove the `stream_get_contents()` around it.
- On PostgreSQL, a value of a statement is a text, a number, a boolean, `null` or a `Stringable`: an array is refused, where
  PDO sent the text `Array`.
- On PostgreSQL, a statement whose values are named leaves each `?` as it is, the operator of `jsonb`, and `COPY` is
  refused. An error is still a `PDOException` with the same state in `errorInfo`; the name of the state is no longer in
  its message.
- `$app->container` is private. `bootstrap/` and the module of a domain set their services with `services()`, and a
  command or a test reads one with `service()`:

  ```php
  // 3.x
  $orders = static fn(Container $container): OrderRepository => $container->make(SqlOrderRepository::class);
  $app->container->factory(OrderRepository::class, $orders);
  $app->container->instance(LoggerInterface::class, new JsonLogger());
  $app->container->instance(SessionStore::class, new DatabaseSessions($app->container->make(Database::class)));
  $app->container->make(UserService::class);

  // 4.0
  $app->services([
      OrderRepository::class => SqlOrderRepository::class,
      LoggerInterface::class => new JsonLogger(),
      SessionStore::class => static fn(Database $database): SessionStore => new DatabaseSessions($database),
  ]);
  $app->service(UserService::class);
  ```

- A constructor or an action that takes the `Container` or the `Application` names the services that it uses instead:
  a worker does not start while a class behind a route still names either one, and says which. Under PHP-FPM and in a
  test, that route answers `500`, and the log says so.
- A service is set before anything uses it: `services()` refuses one in use, such as the `Counter` after `throttle()`, or
  the logger after a request. With `$app->container`, what had it kept it without a word.
- `Orbel\Container\Container` is internal. A function that builds a service names those that it uses by their type.
- `Orbel\Http\RequestId` is `Orbel\Log\RequestId`, and `Orbel\Http\RequestLog` is `Orbel\Log\RequestLog`: change the
  `use` of a controller that asks for the id of its request.
- `->headers([...])` and `->extensions([...])` of an `HttpException` become `->withHeaders([...])` and
  `->withExtensions([...])`. They give a copy, so throw or keep what they return. Called twice, they add up: the second
  call no longer drops what the first one gave.
- `->causedBy($error)` is gone: give the error to the constructor, `new HttpException(503, 'Closed.', $error)`.
- A class that extends `HttpException` becomes an error of its domain, which `$app->problems()` gives its status.
- A call to `Logger::request()` is removed: Orbel gives the ids of the request to any PSR-3 logger.
- Composer does not change the files of the project. Copy `AGENTS.md`, `.ai/skills/` and `.github/workflows/ci.yml` of a new
  project, and keep what you added to yours: those of 3.x name `Tables`, `bootstrap/routes.php` and `pdo_pgsql`.

## From 3.7 to 3.8

The API runs as before; `orbel check` refuses more code. Where it now says no:

- A controller, a job or a class of `Http` that uses a query of its domain, such as `UserSearch`, or a table that the
  service gives: write a method of the service that answers the model.
- A class that uses the query of another domain, or its repository: call the service of that domain.
- `Tables`, `Database` or `PDO` in a trait, an enum or an interface of `Domain` or `Application`: move this code to
  `Infrastructure`, behind a port.
- A port of `Domain` that `Http` calls: write the use case between them.
- `$app->service(Tables::class)->of(...)` in a module, `bootstrap/` or `public/`: move the query to a service or to an
  adapter that receives `Tables`. A factory still gives it: `static fn(Tables $tables) => new SqlOrders($tables, 50)`.
- `new PDO(...)` or the connection of a library in a module or in `bootstrap/`: open it in the adapter that uses it.
- The service, the controller, the params, a use case or an adapter of a domain in `bootstrap/app.php`: bind the port in
  the module of the domain.
- A class of Orbel or of a library in a layer `Domain` that `orbel.pure` did not list: ask a port for it.

## From 3.6 to 3.7

No signature breaks. A project may have to change:

- Copy the `Caddyfile` of the `Dockerfile` of a new project: the socket between its two sites has no limit of time of its
  own, so a long request leaves those that wait behind it whole. `composer update` does not change that file.
- A test that expects a `PDOException` from a write hidden in a `select()` of the replica expects a `DatabaseException`.

## From 3.4 to 3.5

No signature breaks. A project may have to change:

- A worker does not start when a class behind a route names an interface that has no service. That route answered `500`:
  set the service in `bootstrap/`, with `$app->services([Mailer::class => SmtpMailer::class])`.

## From 3.3 to 3.4

No signature breaks. A project may have to change:

- A route whose SQL runs for more than 30 seconds sets `DATABASE_TIMEOUT`, in seconds. Behind a PgBouncer that shares a
  connection between transactions, set it to 0 and give the limit to the user of the database, with
  `ALTER ROLE app SET statement_timeout = '30s'`.
- `max_execution_time` of PHP stays above `DATABASE_TIMEOUT` and 10 seconds under FrankenPHP, where it counts the time of a
  statement: at 30, its own default, it stops the worker before the database answers. The image of the skeleton sets 60.
- A migration that waits for a table for more than 5 seconds fails: the deployment runs `orbel migrate` again.
- Under PHP-FPM, run `orbel cache prune` every 5 minutes. A command of the project that calls `deleteExpired()` of
  `DatabaseSessions` is no longer needed. In 3.4 and 3.5.0, run `orbel cache prune` once before the workers when the table
  has millions of expired rows: a command has no limit of time.
- `maxBody()` now counts for a handler that takes the request itself: raise it where a larger body was read.
- A handler that calls `exit()` returns a response instead: it now answers `500`.
- On MySQL, `select()` and `run()` take one statement, and `runScript()` several.
- Copy the `Caddyfile` of the `Dockerfile` of a new project: Caddy reads the body of a request before it takes a worker.

## From 3.2 to 3.3

No signature breaks. A project may have to change:

- `->causedBy($error)` becomes the third argument, `new HttpException(503, 'Closed.', $error)`. The old call works until
  4.0 and reports a deprecation, which fails `orbel check` when a test reaches it.
- A call to `Logger::request()` is removed: Orbel gives the ids of the request to any PSR-3 logger. It works until 4.0
  and reports a deprecation too.
- A middleware that receives a `Logger` built by the project takes `LoggerInterface` in its constructor instead,
  `$app->use(Audit::class)`: its lines have the ids of the request.
- A logger or a database is set in `bootstrap/`, or before the first request of a test: after it, Orbel keeps the one
  that it has.
- A `Table` works on SQLite, PostgreSQL and MySQL only. Another database takes the SQL of the project.

## From 3.1 to 3.2

Nothing changes in the API of the framework. A client may have to change:

- A client that sends `?tags[]=a&tags[]=b` sends `?tags=a&tags=b`. A form with a file keeps `tags[]`, which PHP reads
  itself.
- `Params::of(['home' => []])` in your code names the fields of an object, or gives `(object) []`: `[]` is a list.
- A page beyond 1000000000 answers `400`.
- An email address such as `ada@[127.0.0.1]`, and a number written `+1.5` or `.5` in a query, answer `422`.

## From 3.0 to 3.1

Nothing changes in the API of the framework. `orbel check` and some answers are stricter:

- A PHP file out of the folders of the project, such as `config/api.php` or `worker.php`, moves to `src/`, `bootstrap/`
  or `public/`.
- A middleware of `bootstrap/middleware/` that reads the storage or calls a service moves to the folder of its domain.
- A use case of a layer `Application` that calls `getenv()`, `file_get_contents()` or `curl_init()` asks a port, which a
  class of `Infrastructure` implements.
- A handler that takes a `Precondition` compares it: `on()`, `version()`, `expectedInt()` or `expectedString()`.
- A write that reads `If-None-Match` from the request takes a `Precondition` instead.
- The line of each request in the log needs `LOG_LEVEL=debug`, as in the skeleton: `APP_DEBUG` no longer turns it on. On
  a server, `ACCESS_LOG_LEVEL=info` writes it.
- A client that sends its JSON in another charset than UTF-8 converts it first.
- An error listed twice in `$app->problems()` stops the start: keep one.
- A test that compares a whole problem document finds its `instance` too.

## From 2.x to 3.0

Orbel 3 changes how an application is written. The classes of 2.x have no alias: start from the skeleton of 3.0, then
move your domains into it one by one. `orbel make resource` writes a domain to compare with, and `orbel check` names
what is left behind. The JSON that your clients read keeps its shape, `{"data": ...}` and `{"data": [...], "meta":
{...}}`, but two statuses change: a creation answers `201` only through `Created`, and a taken value answers `422` with
its field instead of `409`.

### A domain is flat

`src/Users/{Interface,Application,Domain,Infrastructure}` and the façade become one folder with a file per role:

| 2.x | 3.0 |
| --- | --- |
| `Users::routes()`, `Interface/UserRoutes.php` | `UserRoutes::all()`, a list of routes |
| `Interface/UserController.php` | `UserController.php` |
| `Interface/UserResource.php`, `Orbel\Http\Resource` | `UserResponse.php`, `Orbel\Http\Response`: one public property per field |
| The rules of the route, `Orbel\Http\Input` | `CreateUserParams.php`, `UpdateUserParams.php`, `ListUsersParams.php`, `Orbel\Validation\Params` |
| `Application/UserService.php` and the façade | `UserService.php`, which other domains call |
| `Infrastructure/UserRepository.php`, `Orbel\Data\Repository` | A `Table<User>` in the service, `$tables->of(User::class)` |
| `Domain/User.php` | `User.php` |

### Routes

`bootstrap/app.php` and `bootstrap/routes.php` each return a function that receives the `Application`: the first sets what
every domain shares, the second lists the domains. A route is a value, not a call on a router:

```php
// 2.x
$router->post('/users', [UserController::class, 'store'])
    ->summary('Create a user')
    ->rules(['email' => 'required|email|unique:users', 'name' => 'required|string|max:80']);

// 3.0
Route::post('/users', [UserController::class, 'create'])
    ->summary('Create a user')
    ->returns(UserResponse::class),
```

- An integer parameter says so, `{id:int}`; `{id}` is a text. `{key:uuid}` is the third kind.
- `->middleware()` and `$app->middleware()` are `use()`.
- `$router->resource()` is gone: `orbel make resource` writes the domain.
- `routes/v{n}.php`, `routes/v{n}/`, `config/*.php` and `bootstrap/app.php` are no longer read as before:
  `bootstrap/app.php` sets the middlewares and the limit of each client, `bootstrap/routes.php` the versions.

### Input

Each rule of a string becomes the type of a property or an attribute:

| 2.x | 3.0 |
| --- | --- |
| `required` | A property without a default value |
| `nullable`, or a field that may be left out | `?string $phone = null` |
| The rules of a `PATCH` | `#[Partial]` on the class of a change |
| `string`, `integer`, `numeric`, `boolean`, `datetime` | `string`, `int`, `float`, `bool`, `DateTimeImmutable` |
| `email`, `url`, `uuid`, `date`, `lowercase` | `#[Email]`, `#[Url]`, `#[Uuid]`, `#[Date]`, `#[Lowercase]` |
| `min:1`, `max:80` | `#[Min(1)]`, `#[Max(80)]` |
| `in:a,b` | A backed enum, or `#[OneOf('a', 'b')]` |
| `array`, `lines.*.quantity` | `#[ListOf(OrderLine::class), Max(50)]` on an `array` |
| `file`, `image` | `UploadedFileInterface`, with `#[Image]` |
| `unique:users` | `#[Unique]` on the field of the model |
| `exists:products` | The service reads it, `$products->find($id)`, and names the refusal |

### Storage

JSON files are no longer a storage: SQLite is the default, in `storage/database.sqlite`. `STORAGE_DRIVER` and the `DB_*`
variables become one, `DATABASE_URL`: `sqlite:storage/database.sqlite`, `postgres://user:password@host:5432/name` or
`mysql://user:password@host:3306/name`. Write a migration for each table that lived in a JSON file.

`find($id)` throws `NotFoundException` where `get($id)` did, and `first(['id' => $id])` answers null. `change($id, $rule)`
applies a rule of the model to the row that it holds.

`Page` and `Paginated` become `Orbel\Data\PageRequest` and `Page`, and `Orbel\Http\Json` becomes `Orbel\Codec\Json` to
encode and decode, `Orbel\Http\JsonResponse` to answer.

### Requests and responses

- A client that sends `If-Match` to a write that does not check it now gets `412`: take a `Precondition` in the handler,
  and give it to the table or to `version()`, or have the client leave the header out.
- A client that reads what is left of its limit finds it in `RateLimit: "60-per-60s";a=59;w=42`, where `a` was
  `RateLimit-Remaining` and `w` `RateLimit-Reset`; `RateLimit-Policy` has the limit, `q`. `Retry-After` did not change.
- A client that sent a `PATCH` as `application/merge-patch+json` sends `application/json`: a field set to `null` is
  written, as before, where a merge patch would remove it.
- `new HttpException(405)` needs `->headers(['Allow' => 'GET'])`.

### Sessions

`$session->int('user_id')` and `$session->string('role')` read a value with its type, and answer `401` when the session
does not hold it. They replace `$session->get()`; `$session->values` still holds every value.

A session belongs to an account: `$sessions->start(['user_id' => 7])` becomes `$sessions->start('7', ['user_id' => 7])`,
and `$sessions->endAll('7')` ends all of them. The sessions of 2.x are not read: each client signs in again once.

`Sessions` keeps them in a `SessionStore`, by default the cache of the machine. For several servers, share them through
the database, with the migration that `DatabaseSessions` documents, in `bootstrap/routes.php`:

```php
$app->container->instance(SessionStore::class, new DatabaseSessions($app->container->make(Database::class)));
```

A project that bound its own `CacheInterface` for the sessions, or gave a `Counter` to `Sessions`, binds a `SessionStore`.

### Uploads

`$uploads->store($file, 'avatars')` gives `uploads/avatars/<name>`, no longer `avatars/<name>`. Add `uploads/` before the
paths that you stored, for `$uploads->locate($path)` and `$uploads->delete($path)` to take them.

### Settings, commands and tests

- `CACHE_PATH`, `UPLOAD_PATH`, `APP_NAME` and `APP_VERSION` replace the files of `config/`.
- The commands are words: `orbel make resource`, `orbel migrate status`, `orbel cache clear`, `orbel version new`. They
  were `make:resource`, `migrate:status`, `cache:clear` and `version:new`. `make:controller` and the others that wrote
  one class, and `cache:prune`, are gone: a worker prunes the cache itself.
- A script that runs a command reads the exit code `2` for a line that is not written well, and `1` for a failure.
- `TestCase::environment()` is `settings()`. Each test starts with tables that the migrations just created, in
  memory with SQLite. On PostgreSQL or MySQL, create once the database of the tests, `app_test` for the `app` of
  `DATABASE_URL`: `CREATE DATABASE app_test OWNER app` on PostgreSQL, `CREATE DATABASE app_test` then
  `GRANT ALL ON app_test.* TO app` on MySQL. The tests erase it.
- The limits of `orbel check` are 5 paths, 12 statements, 20 lines, 2 levels of nesting and 3 parameters, constructors
  included.

## From 2.2 to 2.3

`Orbel\Testing\TestCase` now sets `APP_ENV=testing`, `APP_DEBUG=true` and `THROTTLE_REQUESTS=1000000` over an
`<env>` of `phpunit.xml`. A test that needs another value, such as a low `THROTTLE_REQUESTS` to see a 429, overrides
`environment()`: `return ['THROTTLE_REQUESTS' => '3'] + parent::environment();`.

`orbel check` now reads the PHP files of `build/` and of any folder but `.git`, `node_modules`, `storage` and
`vendor` at the root, those a tool writes in an ignored folder included, and the commands of the `bin` section of
`composer.json`. A link to a folder anywhere else fails the check: replace it with the files of the folder.

A PHP warning or notice in a route or a middleware now answers `500`, in the tests of `Orbel\Testing\TestCase` as in
production: code that read a missing key as `null`, or ignored a warning, must check first (`$row['name'] ?? null`,
`is_file()`). The log names each one. A deprecation only logs a line. A warning of a command makes it exit `1`.

`orbel check` now runs PHPUnit without `phpunit.xml(.dist)`, over the files of `tests/` whose name ends with
`Test.php` or `.phpt`: require `phpunit/phpunit` `^11.5.19`, and

- move a test that needs a server out of `tests/`, and rename a test file whose name ends otherwise: it is not run;
- set the variables of the tests in `environment()` of `TestCase`: the `<env>`, `<server>`, `<ini>` and `<const>` of
  `phpunit.xml` no longer apply, nor does its `bootstrap` or an `<extensions>`;
- fix a test that warns, is risky, skipped or incomplete, or raises a deprecation: with no `<source>`, a deprecation
  raised in `vendor/` fails the run too.

`orbel check` now styles and analyses the code with the settings of the core, on every PHP file of the project (the
folders of the root but `.git`, `node_modules`, `storage` and `vendor`, and the commands of the `bin` section of
`composer.json`):

- require `friendsofphp/php-cs-fixer` `^3.90`, the first version with the rule set `@PHP8x4Migration:risky`;
- `.php-cs-fixer.dist.php` becomes `return require __DIR__ . '/vendor/orbel/framework/php-cs-fixer.php';`, so that
  `php-cs-fixer fix` and the editor style as the check does; a rule or a finder of the project no longer applies;
- `phpstan.neon.dist` only gives `orbel.modules` to the check, which reads it with `--configuration`, so a local
  `phpstan.neon` is left out too: an ignored error, a baseline, an excluded path or a lower level no longer hide an
  error;
- remove the extensions of PHPStan that `phpstan/extension-installer` loads: the analysis fails while there is one;
- fix what the analysis now finds in the files it did not read, such as `.php-cs-fixer.dist.php` or a script of the
  root.

## From 2.1 to 2.2

The files of routes that you have, `routes/v{n}.php` and those of `routes/v{n}/`, are still loaded, under the same paths.

`routes/api.php` is now a routes file too, loaded after them: if your project has a file of that name, move it elsewhere.
`make:resource` and `make:api` list each new domain there, and write its routes in the domain. To move a domain that you
have, give its façade a `routes()` function that holds the function of `routes/v1/users.php`, delete that file, and list it:

```php
// routes/api.php
$v1 = [
    Users::routes(...),
];

return static function (Router $router) use ($v1): void {
    $router->version(1, ...$v1);
};
```

`make:resource` and `make:api` write the test of a new domain in `tests/Feature/` too: a project
that has `tests/Feature/ProductsTest.php` already is refused `make:resource Product`, so rename that test first.

`orbel check` now sees every name that the code writes, such as `new Invoice()`, `Invoice::of()` or `catch (Invoice)`:
in the modules of `orbel.modules`, go through the façade of the other module.

It also refuses the code that breaks the layers of a domain, in every domain, even one that
`parameters.orbel.modules` does not list. Each error names the class and where to move the code:

- SQL, PDO and a repository go in `Infrastructure\`: a service or a controller that asks for `Orbel\Database\Database`
  calls a class of `Infrastructure\` instead, which also holds a transaction over several tables. A
  controller gives the file of `$input->file()` to its service, and `Storage::upload()` is called in `Infrastructure\`.
- A request, a response, a middleware, a resource and the router stay in `Interface\`; the façade uses the router too, to
  give its routes. A class of `Infrastructure\` may send a request to another API and read its response.
- The façade calls its service and gives its routes, never the repository nor another folder; a layer never calls the
  façade of its own domain.
- A folder of a domain other than the four layers uses none of them.
- A route calls a controller, never a service or a repository in a closure.
- With an empty or missing `parameters.orbel.modules`, each namespace right under `App\` is now a module that uses no
  other one: list the modules that use another, and move the code of `App\` itself into a module.

A rule of a route that is unknown or that has other arguments than its own, such as `min:abc`, `string:80` or
`unique:users,email`, now stops the start with a message that shows how to write it. A number is written in digits,
`min:0.5`, not `min:.5` nor `min:1e3`.

A path is matched as it is written, outside its parameters: a path that held a regular expression, such as
`/files/{name}(json|xml)` or `/users/{id}/?`, is declared once for each path that it stands for.

`orbel db:seed` and `Seeder::table()` now leave a table that holds rows as it is: to seed a table again, empty it
first.

## From 2.0 to 2.1

- A PHP file in a `routes/v{n}/` folder is now a routes file of version `n`, loaded after `routes/v{n}.php`. If your
  project keeps other PHP files there, such as parts that `routes/v1.php` requires, move them out of that folder:
  otherwise their routes are declared twice, or the file is refused because it returns no function of the router.
- A relative path of `.env` or of the process environment, such as `STORAGE_PATH=storage` or
  `DB_DATABASE=database.sqlite`, now starts at the folder of the project, not at the folder the server runs in: check
  that it names the folder or the file you use. An empty path now takes its default: `STORAGE_PATH=` is `storage` of
  the project, and an empty `DB_DATABASE` with SQLite, a temporary database before, is the file `database.sqlite` of
  the folder of `STORAGE_PATH`, which Orbel creates: ignore `/storage/database.sqlite*` in `.gitignore` and
  `.dockerignore`. Your own calls of `Env::path()` read a relative default from the project too.
- `Migrator::migrate()` and `orbel migrate` throw a `DatabaseException` that names the failed file, no longer a
  `PDOException`: catch `DatabaseException`, whose `getPrevious()` gives the `PDOException`.
- `new HttpException($status)` takes 400 to 599: return a response for any other status, such as a redirect.
- A field of the wrong type has no `min` or `max` message any more, and the problem title of 418, 423, 424, 425, 451,
  506, 508 and 510 is its reason phrase: update a test that asserts the old ones.
- `make:resource` no longer prints routes to paste, and its `--json` has no `routes` key: it writes them, like
  `make:api`, in `routes/v{n}/{plural}.php`, such as `routes/v1/order-lines.php`, listed in `files`. `make:api` no
  longer changes `routes/v{n}.php`, whose routes stay and keep working.
- `make:resource --eject` of a domain that has a routes file already, such as `routes/v1/tasks.php`, asks to move
  its routes to `routes/v1.php` and to delete it first.
- `make:api` no longer adds the list, the reading, the change and the deletion to a document that declares only the
  POST of a collection: declare them in the document, or use `make:resource`.
- `make:api` no longer writes a domain for a POST body without `properties`, such as an `allOf`: declare the
  properties, or use `make:resource`.
- `Output::json()` and `Output::result()` write every character outside ASCII as `\uXXXX`: a test of your own
  command that compares the printed JSON as text must decode it, or expect the escapes.
- `make:api` stops with an error, and writes nothing, on a `$ref` to another file, or one that names nothing or
  loops: bundle the document into one file first, or fix the reference.
- `APP_DEBUG=true` counts only when `APP_ENV` is `local`, `development` or `testing`.
- In debug, list in `APP_HOSTS` each name or address other than localhost that you call the API by:
  `APP_HOSTS=192.168.1.20,api.test`.
- An API whose own pages call `/mcp` from a browser needs its host in `APP_HOSTS`.
- Give `->maxBody(1_048_576)` to each route that takes a JSON body of more than 128 KiB.
- Put quotes around a value of `.env` that holds a space then a `#`: `DB_PASSWORD="a # b"`, with nothing but a comment
  after them.
- Write each boolean of `.env` as `true` or `false` (`1`, `yes`, `on`, `0`, `no` and `off` count too) and each integer
  in digits without a leading zero: any other value stops the start.
- Move a table whose file in `storage/data` nears 8 MiB to a database, with a migration and `STORAGE_DRIVER=database`:
  a create or an update beyond answers `507`.
- A test that puts its own `new Storage($path)` in the container adds `->unique($app->router->unique(...))` to get the
  `409` of a unique column.
- List the proxy that ends the TLS of your API in `TRUSTED_PROXIES`: the scheme of a request is read from
  `X-Forwarded-Proto` behind such a proxy only.
- `$router->resource()` answers the types of its rules, whatever the column or the JSON file holds: a `boolean` field is
  `true`, not `1`, a `numeric` or an `integer` one a number, `12.5`, not `"12.50"`, and an `array` one a list, not its
  JSON text. Update a client or a test that expects the stored value.
- A filter on `null` of your own code, such as `$this->first(['deleted_at' => null])`, finds the rows without a value
  in SQL too, where it found none. Refuse `null` before a lookup by a secret or an identifier that may be null: with a
  null `$token`, `$this->first(['reset_token' => $token])` finds the first user who has no token.
- `orbel cache:clear` exits with `1` when the cache could not delete every entry.
- `Resource` has a final method `only()`: a resource of yours that declares its own `only()` renames it.
- Install Orbel on a 64-bit PHP build with `ext-mbstring`: Composer now requires both. The `string` rule refuses text
  that is not valid UTF-8 and a NUL character: send a field that carries binary data in base64.
- A client that rotates a session sends one rotation at a time: of two `Sessions::rotate()` of the same token at the
  same time, the second now answers `401`. A `Sessions` that your project builds itself gets the same with
  `->counting($counter)`, given the `Orbel\Cache\Counter` of the container; without it, it keeps the 2.0 behaviour.
- Update a log parser or an alert that reads an unexpected error: its text now starts with `Request failed:`, and its
  place moves from `at` to `exception.at`. The line of each request gives its id as `request_id`, no longer at the
  end of its text. Every other line logged during a request, yours included, ends with `request_id`, and an exception
  of a context, `['exception' => $error]`, is an object (`exception.class`, `exception.message`, `exception.at`), no
  longer the text `Class: message`.
- `orbel check` refuses a use of the `Infrastructure\` layer of another module, and the new `orbel.layerDependency`
  checks the order of the layers in each module of `orbel.modules`: go through the façade of the other module, and
  move the code that breaks the order to its layer.
- A `Resource` reads its model when it is made: `$this->name` gives the value of that moment. A resource that changes
  a mutable model afterwards reads `$this->model->name`.
- `make:controller Order` writes `src/Orders/Interface/OrderController.php`, not `src/Orders/OrderController.php`, and
  `make:controller`, `make:middleware`, `make:command`, `make:test`, `make:resource` and `make:api` refuse a vague name
  and a name over 40 characters: update a script that calls them.
- A `POST` answers a `Location` only when a `GET` route answers it: a client that followed it on an action that
  creates nothing reads the body instead. Return `Json::ok($result)` from such an action to answer `200`, not `201`.
- A `Storage` that `bootstrap/app.php` registers itself is now kept in the tests of `Orbel\Testing\TestCase`: build it
  from `STORAGE_PATH` so that each test keeps its own rows. Code of yours that uses `Database` connects with the
  `DB_*` values: set them in `phpunit.xml`.
- The storage folder must be writable for a write with `If-Match` or `If-None-Match`: a lock that cannot be taken
  fails the write. Otherwise register a lock of your own under `Orbel\Cache\Lock` in `bootstrap/app.php`.
- Pass `static fn(): PDO => ...` to `new Database()` instead of a `PDO` of your own, so that a worker can open the
  connection again after the server closed it.
- `Database::fromEnv()` connects at the first statement: a start-up check that calls it in a `try` to catch a failed
  connection runs a statement there, such as `SELECT 1`.
- A JSON body nests 32 arrays and objects at most, 511 before: `400` beyond, `-32700` on `/mcp`. Flatten a body that
  nests more.
- `orbel cache:clear` also clears a `CacheInterface` that `bootstrap/app.php` registers: with a shared store that holds
  the sessions, it ends every session.

## From 1.x to 2.0

Require `orbel/framework` `^2.0` (and `orbel/capsule` `^1.3` if you use it), then go through each section below.
`orbel check` points at most of what is left to change.

### Renamed parameters and properties

Positional calls keep working; named arguments and property reads change:

| 1.x | 2.0 |
| --- | --- |
| `Json::ok(data: ...)`, `Json::created(data: ...)` | `body:` |
| `Output::json(data: ...)`, `Output::result(data: ...)` | `value:` |
| `Validator::validate(data: ...)` | `input:` |
| `Sessions::start(data: ...)` | `values:` |
| `$session->data` | `$session->values` |
| `$paginated->items` | `$paginated->records` |

### Paginated

`Paginated` takes its records and a `Pages`; `total`, `page` and `meta()` moved to `Pages`:

```php
// 1.x
return new Paginated($users, $total, $page);
$paginated->total;

// 2.0
return new Paginated($users, new Pages($page, $total));
$paginated->pages->total;
```

A cache file written by 1.x is read as damaged and dropped once: no change on your side.

### Application and WorkerRunner

`Application::create()` and `new WorkerRunner($app)` do not change. If you build an application by hand, drop the
router and the version policy, and set the deprecated versions on `$app->versions`:

```php
// 1.x
new Application($container, new Router(), new VersionPolicy(), $debug);

// 2.0
new Application($container, $debug);
```

`WorkerRunner` no longer takes a maximum of requests: set `MAX_REQUESTS` in `.env` or in the `env` of the FrankenPHP
worker directive.

### Cors, Throttle and sessions

```php
// 1.x
new Cors(['https://app.example.com'], 3600, true);
new Throttle($counter, requests: 120, seconds: 60);

// 2.0
new Cors(['https://app.example.com'], true)->withMaxAge(3600);
new Throttle($counter)->allowing(120, 60);
```

`Sessions` no longer reads `SESSION_COOKIE`: `RequireSession` does, as `$requireSession->cookies`. With
`Application::create()` nothing changes; a hand-built container binds `new RequireSession($sessions, true)`.

### HttpException

`throw new HttpException(404, 'No such user.')` does not change. Headers, extra members and the cause move to
chained calls:

```php
// 1.x
throw new HttpException(401, 'Sign in.', headers: ['WWW-Authenticate' => 'Bearer'], previous: $error);

// 2.0
throw new HttpException(401, 'Sign in.')->headers(['WWW-Authenticate' => 'Bearer'])->causedBy($error);
```

### Models

A model declares its fields as public properties, marked `#[Model]`, with no constructor:

```php
// 1.x
final readonly class User
{
    public function __construct(public int $id, public string $email, public ?string $site = null) {}
}

// 2.0
use Orbel\Data\Model;

#[Model]
final readonly class User
{
    public int $id;

    public string $email;

    public ?string $site;
}
```

A field that allows null may be missing from a row and is then null; any other missing field is an error, and
default values are gone. Replace `new User(...)` in your code with `Model::make(User::class, ['id' => 1, ...])`.
Include `vendor/orbel/framework/extension.neon` in PHPStan (already required by `orbel check`) so that it knows
the properties are initialized.

### Database rows

`Database::select()`, `first()`, `find()`, `all()` and `paginate()` take no class: they return rows, and the model
is built where it is needed.

```php
// 1.x
$user = $db->find('users', 1, User::class);

// 2.0
$row = $db->find('users', 1);
$user = $row === null ? null : Model::make(User::class, $row);
$users = $db->paginate($sql, $params, $page)->map(fn(array $row): User => Model::make(User::class, $row));
```

### Legacy list

`parameters.orbel.legacy` and `parameters.orbel.legacyModules` are gone: PHPStan refuses them as unknown
parameters. Bring every function they listed to the limits and remove each use they allowed between modules, then
delete both keys from `phpstan.neon`. If your CI requires a `Legacy` status check, drop it.

## From 1.2 to 1.3

`orbel check` now fails on what turns a check off, and on PHPStan settings below those it requires:

1. Include the Orbel rules and the strict rules, at level max, on every folder of code:

   ```neon
   includes:
       - vendor/phpstan/phpstan-strict-rules/rules.neon
       - vendor/orbel/framework/extension.neon

   parameters:
       level: max
       paths: [src, tests]   # with every other folder of PHP code, such as config and routes
   ```

2. Remove `ignoreErrors`, a baseline and `excludePaths`, fix what they hid, and list in `parameters.orbel.modules`
   the modules of your code with those each one may use.
3. Run `vendor/bin/phpstan analyse`. Bring each reported function to the limits, or list it, as `Class::method` or
   `function`, under `parameters.orbel.legacy`: it then keeps the legacy ceilings until you refactor it, and the
   list only shrinks.
4. Replace each skipped, incomplete or conditional test (`markTestSkipped()`, `#[RequiresPhpExtension]`...) by a
   test that runs, and each `@phpstan-ignore` or `@codeCoverageIgnore` comment by a fix.

## From 1.1 to 1.2

Run PHP 8.4 or later with the zlib extension, then update `orbel/framework` to `^1.2`. A model whose plural changed
reads another table: rename the file of `storage/data/` or the SQL table
(`ALTER TABLE categorys RENAME TO categories;`).

| Model ends with | 1.1 table | 1.2 table |
| --- | --- | --- |
| a consonant and `y` (`Category`) | `categorys` | `categories` |
| `s`, `x`, `z`, `ch`, `sh` (`Status`, `Box`, `Batch`, `Address`) | `statuss`, `boxs` | `statuses`, `boxes` |
| two words or more (`OrderItem`, `APIKey`) | `orderitems`, `apikeys` | `order_items`, `api_keys` |

The routes that `orbel make:resource` writes change the same way (`/categories`, `/order-items`).

Each routes, config and seed file now returns a function that receives what it works on, instead of using a
variable with a `@var` docblock:

```php
// routes/v1.php
return static function (Router $router): void {
    $router->get('/users', [UserController::class, 'index']);
};

// config/app.php
return static fn(Env $env): array => ['name' => $env->get('APP_NAME', 'Orbel API')];

// database/seeds/users.php
return static function (Seeder $seed): void {
    $seed->table('users', 10, static fn(Fake $fake): array => ['name' => $fake->name()]);
};
```

A file that returns something else stops the application, or the command, with the shape to write. Then check
these changes:

- The session cookie is now `__Host-orbel_session`, and the `orbel_session` cookie of 1.1 is no longer read: a
  browser signed in with it signs in again. A client that reads or sets the cookie by name takes the new one.
- Sessions are stored in the `Psr\SimpleCache\CacheInterface` of the container: a project that binds its own
  cache keeps its sessions there.
- Cache entries written by 1.1 are read as misses, then deleted: values are computed again once.
- An upload under a name outside the list of known types loses its extension, and an image takes the extension
  of its content.
- `orbel make:api` refuses an `openapi.json` with a property named `id`, or not `[a-z_][a-z0-9_]*`.
- A client that sends a body with a `Content-Type` other than JSON gets `415`, even with an empty body: send
  `application/json`, or no `Content-Type` at all with no body.
- An MCP client that sends an `Origin` must send the one of the API's `Host`, or gets `403`. A global `Throttle`
  counts each tool call twice: once for `/mcp` and once for the route (once since 2.0.1). Session tools are listed only with a session.
- In debug, open the API on `localhost` or a loopback address, not on a name that resolves to it: other `Host`
  values answer `421` to a client of the same computer.
- `SESSION_LIFETIME` must be 1 or more: the application no longer starts with 0 or a negative value.
- `Throttle` counts with an `Orbel\Cache\Counter` instead of a PSR-16 cache: `Orbel\Cache\Cache` is one, and the
  container gives it. A counter of your own implements `increment(string $key, int $seconds): int` exactly across
  workers.
- `Application` exposes `container`, `router` and `versions` as read-only properties: write `$app->container`,
  `$app->router` and `$app->versions` in place of `$app->container()`, `$app->router()` and `$app->versions()`.
- `HttpException` exposes `status`, `extensions` and `headers`, and `ValidationException` its `errors`, as
  read-only properties: write `$error->status` and `$error->errors` in place of `status()`, `extensions()`, `headers()` and `errors()`.
- `Route` exposes `path`, `summary`, `rules`, `middleware`, `version`, `mcp`, `responseSchema`, `toolName` and
  `handlerName` as read-only properties, and `Router::$routes` lists the routes, in place of their getters.
- `Json::decode()` decodes any JSON object or array and throws `JsonException` otherwise; read a request body
  with `Json::decodeBody()`, which answers `400`.
- `Seeder::$counts` lists the rows inserted per table: write `$seed->counts` in place of `$seed->counts()`.
- A repository declares its model as a property, `protected string $model = User::class;`, as `make:resource`
  writes it: one that only assigns it in a constructor no longer loads.
- `new Validator()` takes the tables that `unique` and `exists` read: `new Validator(fn(string $name): Table
  => $storage->table($name))`.
- A middleware that returns HTML or XML must send a `Content-Security-Policy` whose scripts are only its own
  (`'none'`, `'self'`, a nonce or a hash), and every body `X-Content-Type-Options: nosniff`; Orbel adds both
  unless the response sets them. Such a response is otherwise answered `500`, and logged.
- `STORAGE_PATH`, `DB_DATABASE` (SQLite) and `DB_SSL_CA` take a path of this machine, without a URL or stream
  (`data:`, `php://`...), a NUL byte or `..`; `DB_HOST` takes a host name or an IP address, not a socket folder.
  The application stops at startup otherwise, as it does for a `;` or whitespace in `DB_DATABASE` (MySQL,
  PostgreSQL), `DB_SSL_MODE` or `DB_SSL_CA` (PostgreSQL).
- The cache no longer prunes on a write. A FrankenPHP worker, the default, prunes after a response once every
  15 minutes for all the workers. Under another server, add `*/15 * * * * cd /path/to/app && php orbel cache:prune`
  to the crontab of the user that runs the application (the cache folder is readable by that user only), or
  `docker compose exec -T api php orbel cache:prune` from the host: otherwise the entries of keys never read again,
  such as rate limits and sessions of clients gone, stay on disk.
- `Cache::remember()` returns `mixed`: check the type of the value before using it, such as
  `is_array($totals) ? $totals : []`.
- A row of `Database` and of a `Table` is typed `array<array-key, mixed>`: a column named by a number, such as
  `SELECT 1`, has an integer key. Name each column, `SELECT 1 AS one`, to read it by name.
- A cache read raises `Orbel\Cache\CacheException` when an entry cannot be read, and a file operation of the core
  raises `Orbel\Filesystem\FilesystemException`: catch those in place of a warning. `Cache::prune()` answers
  whether it deleted every entry it had to.
- A class that implements `Orbel\Data\Table` adds `insertMany(array $rows): void`, which `db:seed` calls once per
  table. `Database::transaction()` inside an open transaction now joins it.

## From 0.7 to 1.0

Update `orbel/framework`, `orbel/php` and `orbel/capsule` to `^1.0` together. Nothing else changes: 1.0 is
0.7 made stable. From now on, a minor release adds features without breaking your code, and a deprecated
feature keeps working until the next major version.

## From 0.6 to 0.7

Update `orbel/framework`, `orbel/php` and `orbel/capsule` to `^0.7` together. Only a custom storage table
needs a change:

- A class that implements `Orbel\Data\Table` adds `findMany(array $ids): array` (rows keyed by id) and takes
  the query in `paginate(Page $page, array $query = [])`: equality filters on fields, and `sort` (`-id` for
  descending). `JsonTable` and `SqlTable` already do.

Everything else is new and optional: filters and `sort` on lists, the `url`, `date`, `uuid`, `unique`,
`file` and `image` rules, `/docs`, response schemas in OpenAPI, file uploads and `orbel make:api`.

## From 0.5 to 0.6

Update `orbel/framework`, `orbel/php` and `orbel/capsule` to `^0.6` together, then:

- A resource that implements `Orbel\Http\JsonResource` extends `Orbel\Http\Resource` instead: drop its
  constructor, read the fields as `$this->email`, and build it with `UserResource::make($user)`.
- `Orbel\Database\Hydrator` is now `Orbel\Data\Hydrator`, and raises `ModelException`.
- `config/app.php` must give `'env' => $env->get('APP_ENV', 'production')`, as the skeleton does: debug is
  only allowed when it is not `production`.
- `public/index.php` can drop its `MAX_REQUESTS` lines: `(new WorkerRunner($app))->run();`.
- Create projects with the global `orbel new`, not with `./orbel new`.
- `Repository::update()` and `delete()` throw a `404` `HttpException` when the id does not exist, instead of
  returning `null` and `false`: drop the `?? throw` and `if (!...)` checks of your controllers, and use
  `$repository->get($id)` where you wrote `find($id) ?? throw ...`. A `destroy()` action can return `void`.
- In `.env`, rename `ORBEL_STORAGE` to `STORAGE_DRIVER` and `ORBEL_STORAGE_PATH` to `STORAGE_PATH`.
- `Orbel\Cache\InvalidKey` is `InvalidKeyException`; a custom `Table` implements `paginate()` instead of
  `page()`; `Route::path()`, `version()`, `handlerName()` and `toolName()` are `getPath()`, `getVersion()`,
  `getHandlerName()` and `getToolName()`; the MCP tools `list-routes` and `run-check` are `routes` and `check`.

## From 0.4 to 0.5

Update `orbel/framework`, `orbel/php` and `orbel/capsule` to `^0.5` together. Nothing breaks; these changes
are optional:

- `UpCommand` is gone: `orbel up`, `down` and `logs` share `ComposeCommand`.
- A resource can extend `Orbel\Http\Resource` instead of `JsonResource`: drop its constructor, read the
  fields as `$this->email`, and build it with `UserResource::make($user)` or `UserResource::collection($page)`.
- `tests/TestCase.php` can extend `Orbel\Testing\TestCase`, which creates the application and the storage
  of each test and gives `$this->get('/v1/users')->assertOk()`.
- Every response now carries `X-Request-Id`, and `GET /health` answers `200` before the middleware.

## From 0.3 to 0.4

Nothing to change. Update `orbel/framework`, `orbel/php` and `orbel/capsule` to `^0.4` together.

## From 0.2 to 0.3

Nothing to change. Update `orbel/framework` and `orbel/php` to `^0.3` together. `Router::resource()`
now returns `ResourceRoutes` instead of nothing, so that `->mcp()` can follow it.

## From 0.1 to 0.2

Nothing to change. Update `orbel/framework` and `orbel/php` to `^0.2` together.

## From nothing to 0.1

0.1 is the first release: there is nothing to upgrade.
