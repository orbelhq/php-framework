---
name: choose-authentication
description: "Changes how people sign in: password, code by e-mail or SMS, PIN, passkey, Google, Apple, two steps. Also lets a program in, with an API key or a signed request. Use it when the person talks about sign in, sign up, login, accounts, OTP, MFA, passwordless, API key or partner."
---

# Choose how people sign in

The core keeps the session. The project keeps the people, in `src/Users/`: their e-mail, their password, their roles. The package `auth` holds the proofs that are hard to write: codes, PIN, passkey, Google, Apple, MFA. Never write one of them yourself.

1. Ask what the person wants, in plain words: "a code by SMS", "a fingerprint", "a password, then a code".
2. `orbel add auth` writes the domain `src/Users/`, with its table and its tests: sign in with an e-mail and a password, create a user, suspend one, the roles `member`, `team` and `admin`, the guards `TeamOnly` and `AdminOnly`. `--domain Iam` gives it another name. A project without it has no accounts, and every route says `->public()`. The first admin comes from the terminal: `orbel run CreateUser email=ada@example.com role=admin`.
3. For anything else, one line per way in `src/Users/EntryPoints/SignInMethods.php`. `orbel add auth --with sms-otp --countries CI,FR` writes the line and its tables. Never write these tables yourself:

| The person says | Write | It needs |
| --- | --- | --- |
| A code by e-mail | `SignInMethod::emailOtp();` | `EMAIL_URL`, `EMAIL_FROM` |
| A code by SMS | `SignInMethod::smsOtp('CI', 'FR');` | the countries, two letters each, and a company: the skill `write-to-person` |
| A PIN, on a phone that signed in once | `SignInMethod::pin();` | another way beside it |
| Fingerprint, face: a passkey | `SignInMethod::passkey();` | another way beside it, and `PASSKEY_DOMAIN`, that never changes afterwards |
| Google, Apple | `SignInMethod::google();`, `SignInMethod::apple();` | `GOOGLE_CLIENT_IDS`, `APPLE_CLIENT_IDS`, and on a server the three other settings of Apple |
| A second proof for everybody: MFA | `SignInMethod::mfa();` | nothing: people use an application of codes |
| No second code after a PIN | `SignInMethod::mfa()->exceptAfter(SignInWithPin::class);` | the word of the person |
| Anybody can open an account | `->createsAccount()` on the line | the word of the person, and a class of `src/Users/Infrastructure/` that implements `UserCreator`: its method `create(?string $email): string` saves the person and gives their identifier |

4. Unless a line has `->createsAccount()`, no address creates an account: `orbel run CreateUser` does, and shows a temporary password once. When the person wants an address for it, it always has a guard and never `->public()`, because the answer holds the password. `CreateUser` accepts any role, `admin` included: `->guard(AdminOnly::class)`. For another guard, such as `TeamOnly`, write another action whose `Input` has no role. People who register alone need `->createsAccount()`.
5. `AUTH_KEY` is a secret of 32 characters or more, only in the environment of the server.
6. `orbel check`, then `orbel start`. A choice that cannot work stops the start, with a sentence that says what to write.

## A proof of the project

A badge that the project gives: it is an ordinary action. It finds the person, then `Sessions` opens the session. The address is public, and names the field that says who tries, so that the core counts the tries:

```php
Route::post('/v1/badge-sessions', SignInWithBadge::class, 201)->public()->limitSignInAttempts('badge');
```

```php
final readonly class SignInWithBadge
{
    public function __construct(
        private BadgeQueries $badges,
        private UserGateway $users,
        private Sessions $sessions,
    ) {}

    public function run(Caller $caller, SignInWithBadgeInput $input): NewSession|NextStep
    {
        $owners = $this->badges->listOwners($caller, hash('sha256', $input->badge));

        if ($owners === [] || !$this->users->canSignIn($owners[0]->userId)) {
            throw new WrongCredentials();
        }

        return $this->sessions->start($caller, new SessionStart($owners[0]->userId, $input->deviceName));
    }
}
```

With MFA, the second code is asked after this proof too: `start` gives a `NextStep` in the place of the `NewSession`. When the person says that the proof is enough alone, its route ends with `->withoutMfa()`. `SignInMethods.php` never names an action of the project.

The badge is a secret: the table keeps `hash('sha256', $badge)`, never the badge itself, and `Password::generate()` makes a new one. The refusal is the same whatever is wrong. `Sessions` does not know who is suspended: the action asks it to its own interface, `UserGateway`, in `src/Badges/Application/`. Its class `SqlUserGateway` has one method:

```php
public function canSignIn(string $userId): bool
{
    return $this->reads->rows('SELECT id FROM users WHERE id = ? AND is_suspended = ?', $userId, false) !== [];
}
```

A test proves that a suspended person no longer enters.

## The accounts of a company

The users already have an account at Microsoft Entra, Keycloak or Auth0, and must not get another one: `orbel add jwt`, in the place of `orbel add auth`. The API receives the token of this service, and opens no session: it does not go with the ways above.

## A program, not a person

The server of a customer or of a partner has no password. `orbel add api-keys` writes the tables, once, and the line `API_KEY_PREFIX` in `.env.example`: the first letters of each key, such as `acme`. Without it, the start is refused. Then say it on each route that a program can call, and only there:

| The person says | Write |
| --- | --- |
| A program reads our products | `Route::get('/v1/products', ProductQueries::class, 'listProducts')->accepts(ApiKeys::class);` |
| A partner moves money: nobody can change or repeat what it asks | `Route::post('/v1/transfers', CreateTransfer::class, 201)->accepts(SignedRequests::class);` |

- A key belongs to a person, and has the rights of this person on these routes only. The action does not change: it receives the same `Caller`, and the guards stay.
- With one such route, the core opens `/v1/api-keys`: create a key, see them, cut one, cut them all. Never write these addresses, nor a table of keys.
- A route with `SignedRequests` refuses a simple key. A key that signs is asked with `"mustSign": true`, and needs the setting `ENCRYPTION_KEY`. A web site or a mobile application never signs: everybody could read its secret.
- People who are signed in still enter by these routes. A route for programs only does not exist: tell the person.
- A service that only tells us something sends a webhook: the skill `add-reaction`.

## Ask, never guess

- The countries of an SMS: each SMS is paid, and the other countries receive nothing, without an error.
- `->createsAccount()`: it opens the API to everybody.
- `SignInMethod::mfa()` on a project that is already used: everybody is signed out at once.

In an action, the person who calls is `Caller $caller`, whatever the way.

## The people are a domain like another

- Add a field, a role or a rule as in any domain: the skills `add-rule` and `add-action`. The name of a role is a word of the person.
- Whoever loses their access loses it at once: `$this->sessions->endAll($userId->value)`, in the action that suspends somebody. After a new password, `$this->sessions->endAllForNewPassword($userId->value)`: a thief may have added a passkey. When the project has API keys, `$this->apiKeys->revokeAll($userId->value)` beside it when somebody is suspended: a key does not end with a session.
- The action that erases somebody calls `$this->credentials->removeAll($userId->value)`, from `Orbel\SignIn\Credentials`: in the same transaction, the package erases what it keeps of them.
- A password is only seen by `Password::hash` and `Password::verify`. A secret to read again, such as the key of a partner, goes through `Crypt::encrypt`.
- An unknown e-mail and a wrong password give the same answer: `throw new WrongCredentials()`.
- The other domains keep the identifier only, with their own word, such as `CustomerId`. They never read the role: the guard on their route does.
