---
name: write-to-person
description: "Sends an e-mail, an SMS or a push notification to a person after something happened. Use it when the person says notify, warn, confirm, remind, e-mail, SMS, message."
---

# Write to a person

Code to follow: [example.md](example.md). It is in this skill, not in the project.

1. The entity records the event, `PickupPrepared`. See the skill `add-reaction`, step 2.
2. The message is one class of `Application/`, in the domain that knows the thing: `PickupPreparedNotification extends Notification`. One public method per channel, `toEmail`, `toSms`, `toPush`. Each one reads with the queries and returns its message. No `run`.
3. `to: null` when the person has no address, wants no message, or when it is no longer true. It is read again at each try.
4. One line in `EntryPoints/PickupListeners.php` sends every channel: `Listen::to('PickupPrepared', PickupPreparedNotification::class);`. A company that is stopped blocks neither the request nor the other channels.
5. Who carries it:

| Channel | What to write |
| --- | --- |
| E-mail | Nothing: the settings `EMAIL_URL` and `EMAIL_FROM` |
| SMS, push | One class per company in `src/Notifications/Infrastructure/`, and one line beside them, in `Channels.php`. For a push, first `orbel add push`, which writes the table of the phones |

6. In `Channels.php`, `Channel::sms(OrangeSms::class, MtnSms::class);` gives each its turn, and one that is stopped gives its message to the other. `->failover()` always begins with the first. `->forPrefix('+33')` keeps a line for the numbers that begin so; the last line has no `forPrefix`.
7. Each new setting has a line in `.env.example`, and its value for the tests in `phpunit.xml`, except `EMAIL_URL` and `EMAIL_FROM`. On your machine, a channel without a company is shown in the terminal, and nothing leaves. On a server, it stops the start.

Test what leaves with `Http::fake()` and `Http::sent()`, at the end of [example.md](example.md). The e-mail of `EMAIL_URL` does not go through `Http`: do not put `EMAIL_URL` in `phpunit.xml`, and the test finds the e-mail in what `runJobs()` prints. The e-mail of a class of the project, `Channel::email(…)`, is in `Http::sent()`. Then `orbel check` until `check: OK`.

## Traps

- No name of a company in the notification: only `Channels.php` knows it.
- Ask the person for the words of the message, or write them and show them: they are what the customer reads.
- No secret, code or private detail in a push: it is shown on a locked screen.
