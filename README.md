# school-messaging

Internal messaging between the school's direction, teachers and families; the
notification that follows a message; and the finance chat between the comptable
and the Direction, with its PIN gate, immutable report snapshots and dépense
cards.

- **solves:** `school.messaging`
- **namespace:** `Plugins\SchoolMessaging\`
- **exposes:** `Plugins\SchoolMessaging\API\Contracts\SchoolMessagingContract`
- **requires:** `database.management`, `school.people`
- **config:** none — no environment variable is read

Ported from the Elimu legacy system. `docs/PORT.md` is the full account of what
was ported, what was not, and why.

## What it does

**Internal messages** — a conversation is between two *addresses*: `A_<school>`
(the direction), `T_<teacher>`, `P_<family>`, `C_<staff>` (the comptable). A
message can be sent only to an address the directory says the sender may reach.
The unread count is a per-sender counter, cleared per conversation.

**Notification** — a push tells a reachable recipient that there is a message. The
push carries no text.

**Finance chat** — the comptable and the Direction exchange messages in
Firestore. The server holds everything that is a figure:

- a PIN gate, with the lock counted per participant in the database;
- an immutable report snapshot per period, with integer-cent totals;
- a dépense card posted to the chat, and stamped with the Direction's decision;
- a Firebase custom token, issued only to the same origin.

**Not in this module:** the realtime chat's message store (the browser writes it
to Firestore), the PDF renderer, the ledger figures, and the people directory. See
`docs/PORT.md` §5 and §7.

## Requires from the project

Five ports, each with an `Unwired*` default that **refuses with 503** (or, for
notifications, answers "not sent") until bound. Bind yours before the boot, or
the port's default holds the line. `docs/PORT.md` §7 has an adapter sketch for each.

| Port | Owner | Answers |
|---|---|---|
| `RecipientDirectory` | `school.people` | who may write to whom |
| `FinanceLedger` | `school.fees`, `school.payroll`, `school.expenses` | the period's figures in cents; one dépense |
| `ParticipantRoster` | `school.people` | which staff are active comptables |
| `PinVerifier` | `school.people` / admin PIN | whether a code is right |
| `FirebaseSigner` | the project's secret store | the project id, the client e-mail, a signature |
| `MessageNotifier` | the project's push channel | sends a notice to one address |

The module also needs `HttpClientPort` for the Firestore calls. The kernel
resolves it; a project without an HTTP adapter gets a 503 on the card and
decision routes. The token route needs only the signer.

## Usage

Every method acts as the signed-in participant. Nothing takes a sender from the
request.

```php
$messaging = $container->make(SchoolMessagingContract::class);

$sent = $messaging->send(new SendMessageCommand('A_5', 'Bonjour, la sortie est confirmée.'));
$conv = $messaging->conversation('A_5', limit: 50);   // latest 50, oldest first
$messaging->markRead('A_5');
$unread = $messaging->unreadTotal();
$people = $messaging->recipients();                   // name, unread, last time

$messaging->unlockFinance('54321');                    // opens the PIN gate
$report = $messaging->generateFinanceReport(new GenerateReportCommand(ReportMode::Weekly));
$totals = $messaging->financeReport($report->reportId);
```

A refusal is a `MessagingRefused` carrying its HTTP `status` and a `reasonCode`.
The message never names a value — only a length or a format.

## Routes

Fifteen JSON routes under `/api/messaging`, behind the `auth` filter, and four
Pageflow pages under `/messaging` (the admin and teacher inbox, list and thread):
`GET /threads`, `POST /messages`, `GET /conversations/{peer}/messages`,
`POST /conversations/{peer}/read`, `GET /unread`, `GET /recipients`,
`POST /notify/{receiver}`, `GET /data-quality`, `POST /finance/unlock`,
`POST /finance/reports`, `GET /finance/reports/{id}`,
`GET /finance/expenses/{id}`, `POST /finance/token`,
`POST /finance/expenses/{id}/card`, `POST /finance/expenses/{id}/decision`.

## Tables

| Table | Holds |
|---|---|
| `messages` | one row per message; `sender_id`, `receiver_id` are addresses |
| `mssg_meta` | one row per message sent, read as a counter of unread |
| `finance_chat_reports` | immutable snapshots, one row per report; no `school_id` |
| `finance_chat_unlocks` | the PIN gate's state, one row per participant |

Every table is per school, so every migration lives in `database/tenant-template/`
only, and `tenant:migrate` runs it in each school's database. `database/migrations/`
(central) is empty. A test pins that, and fails if one is copied into it.

## Installing

1. Add the plugin and declare it in the project's `withModules`.
2. Run the four migrations in each school's database with `tenant:migrate`, from
   `database/tenant-template/`. Without the Tenancy plugin nothing creates them.
3. Bind the six ports in the project, or accept the defaults as the answer for
   what is not yet wired (see the table above).
4. Set the Auth plugin's roles to `admin`, `teacher`, `family`, `comptable`. An
   identity with none of them is refused, not defaulted.

## Tests

```sh
/opt/homebrew/bin/php /Users/user/Documents/HKMCODE/PHP/vendor/bin/phpunit
```

`php` is not on the PATH of every shell, and `phpunit` reads its configuration from
the working directory, so run it from the plugin root.

- `tests/Unit` — the Domain, with no database. 68 tests.
- `tests/Integration` — the module over a real migrated SQLite database, with fakes
  only where another module owns the answer. Eight suites: the flows, the schema
  fidelity, the data-quality checks, the contract and container wiring, the
  controllers, the guardrail sweeps, and the legacy citations (which now also read
  the four documents).

The integration suite needs the kernel's autoloader and the `alfacode-team/ground`
fakes. Without the kernel beside it, the unit suite still runs.

The legacy tree is read by `LegacyClaimsTest`. Without it, that suite skips and
the rest run.
