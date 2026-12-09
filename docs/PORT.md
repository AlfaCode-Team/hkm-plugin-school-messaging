# school.messaging — the port, in full

This is the account a future engineer needs before touching this plugin: what
the legacy did, what this port does instead, what it deliberately does not do,
what the project must supply, and what has not been verified. `CLAUDE.md` holds
the rules; this file holds the reasons.

The legacy cannot be run. The Elimu database was built by hand on production
and most tables have no DDL anywhere. Every behaviour below is read from source,
and every `file.php:NN` citation is asserted by `LegacyClaimsTest`, which reads
the cited line and checks the words the text attributes to it.

## 1. What was ported, and what was not

The legacy messaging is **three systems**, not one:

| Legacy system | Where | Ported? |
|---|---|---|
| Internal messages, MySQL (`messages`, `mssg_meta`) | `public/messaging/*.php` | **Yes**, all endpoints except the debug file |
| Realtime chat, Firestore (`conversations`, `groups`, `users`) | `public/firebase/chat.php`, `message_popup.php` | **No** — the browser writes it directly; see §6.1 |
| Push hook after a chat message | `public/firebase/notify_message.php` | **Yes**, as `notifyDirect` — without the preview text |
| Directory of who may chat (`chat_users`) | `public/firebase/chat_users.php` | **Reachability only** — the directory is `school.people`'s port (§7.1) |
| Finance chat — Firestore side and server side | `public/finance_chat/*`, `public/finance_chat_widget.php` | **Yes**, except the PDF renderer and the expense ledger reads |

Nothing in `public/messaging/test.php` is ported. It is a debugging script with a
hard-coded family id (`test.php:4`) and a query copied from `get_recipients.php`.

## 2. The tables — what they actually are

The scaffold named `messages`, `mssg_meta` and `finance_chat_reports` and said
the source was `messaging/, firebase/ chat, finance_chat/`. A sweep of the
legacy for `FROM|INTO|UPDATE|JOIN|TABLE <name>` gives:

| Scaffold name | Verdict | Evidence |
|---|---|---|
| `messages` | **Table** | `send_message.php:29` INSERT, `get_messages.php:20` SELECT |
| `mssg_meta` | **Table** — a counter, one row per message sent | `send_message.php:33` INSERT, `clear_unread.php:19` DELETE, `get_total_unread.php:15` COUNT |
| `finance_chat_reports` | **Table** — created by PHP at first use, never by a migration | `_common.php:144` `CREATE TABLE IF NOT EXISTS` |
| `firebase/` | **Not a table** — a directory holding a Firestore security ruleset and PHP endpoints | `firebase/firestore.rules` |
| `chat` (in "firebase/ chat") | **Not a table** — a Firestore collection tree written from the browser | `chat.php:696` `sendMessage` |
| `chat_users` | **Not a table** — a PHP file name; the word appears in one SQL comment | `firebase/chat_users.php` |
| `finance_chat/` | **Not a table** — a directory | — |

The legacy also reads four tables this module does **not** own: `teachers`,
`families`, `schools`, `students` (`get_recipients.php`, `chat_users.php`),
plus `approvals`, `staff`, `salaries`, `expenses`, `payments`,
`expense_returns` (`finance_chat/*`). Those are `school.people`, `school.payroll`,
`school.expenses` and `school.fees` territory and are reached only through ports
(§7). A sixth: `app_secrets` (`tools/store_firebase_key.php`, `api/services/firebase_credentials.php`) holds the
Firebase service account. It is a credential store, not messaging data; it was
not opened (§9).

### 2.1 Reconstructed schema

All four migrations are per school and live in `database/tenant-template/` only;
`database/migrations/` (central) is empty.

**`messages`** (`2026_11_11_000201`) — `id`, `sender_id` varchar(64),
`receiver_id` varchar(64), `body` text, `created_at` datetime. The legacy
column `text_message` is renamed `body`. The ids are **addresses** (`T_12`,
`P_…`, `A_5`, `C_44`), not bare ids: the legacy has no column saying which
party a bare id belongs to, and `get_recipients.php:21` and `get_recipients.php:32` put teacher
and family ids side by side with `CAST(... AS CHAR)`. `created_at` has **no
database default** — the injected clock writes it. Two indexes, one per direction
of a conversation.

**`mssg_meta`** (`2026_11_11_000202`) — `id`, `sender_id`, `receiver_id`. No
timestamp (the legacy has none) and no `message_id`: the legacy clears a
conversation at once (`clear_unread.php:19-21`), never a single message.

**`finance_chat_reports`** (`2026_11_11_000203`) — `id`, `report_id` varchar(40)
unique, `mode`, `date_from`, `date_to`, `created_by_uid`, `created_by_name`,
`totals_json` text, `snapshot` mediumtext, `created_at`. **No `school_id`.** The
legacy filters on it (`_common.php:168`); one school per database makes the
column a filter somebody can forget. Amounts are integer cents — the legacy
stores floats (`report.php:92`, `report.php:177`). The repository has no update and no
delete.

**`finance_chat_unlocks`** (`2026_11_11_000204`) — **new**; the legacy keeps this
in the PHP session. `participant_uid` (primary key), `failures`, `locked_until`,
`unlocked_until`. Moved to the database because a session-held counter resets
with the session (§8.4).

## 3. The contract surface

`SchoolMessagingContract` — **15 methods**, every one acting as the signed-in
participant. None takes a sender, author or name from the caller.

| Method | Route | Legacy |
|---|---|---|
| `threads()` | `GET /api/messaging/threads` | — (new: the list the legacy's `get_recipients` only approximated, without the directory) |
| `send(SendMessageCommand)` | `POST /api/messaging/messages` | `send_message.php` |
| `conversation(peer, limit)` | `GET /api/messaging/conversations/{peer}/messages` | `get_messages.php` |
| `markRead(peer)` | `POST /api/messaging/conversations/{peer}/read` | `clear_unread.php` |
| `unreadTotal()` | `GET /api/messaging/unread` | `get_total_unread.php` |
| `recipients()` | `GET /api/messaging/recipients` | `get_recipients.php` |
| `notifyDirect(receiver)` | `POST /api/messaging/notify/{receiver}` | `firebase/notify_message.php` |
| `dataQuality()` | `GET /api/messaging/data-quality` | — (new) |
| `unlockFinance(pin)` | `POST /api/messaging/finance/unlock` | `finance_chat/unlock.php` |
| `generateFinanceReport(GenerateReportCommand)` | `POST /api/messaging/finance/reports` | `finance_chat/report.php` (generate) |
| `financeReport(reportId)` | `GET /api/messaging/finance/reports/{id}` | `report.php` (view) |
| `financeExpense(expenseId)` | `GET /api/messaging/finance/expenses/{id}` | `finance_chat/expense.php` |
| `financeChatToken(origin, host)` | `POST /api/messaging/finance/token` | `finance_chat/token.php` |
| `postExpenseCard(expenseId, label)` | `POST /api/messaging/finance/expenses/{id}/card` | `_firestore.php:105` |
| `markExpenseDecided(expenseId, decision)` | `POST /api/messaging/finance/expenses/{id}/decision` | `_firestore.php:131` |

**Fifteen JSON routes**, one per method, under `/api/messaging`, all behind `auth`,
and four Pageflow pages under `/messaging` (`ui/`, built by `Infrastructure/Http/Pages/MessagingPageProps.php`). `threads()` is the one method
added for the pages: the reader's conversations, with no message text and no directory.
Route names are unique and are the one flat namespace.

`emits` and `listens` are empty. The module publishes **no integration event**:
the legacy emits none, and a "message sent" event carrying ids would invite a
consumer to fetch bodies that have no business leaving this module (§8.8).

## 4. Behaviour that differs from the legacy, deliberately

These are changes. Each is pinned by a test named after it.

- **Reachability is checked on every send and every conversation read.** The
  legacy never asked whether the receiver was reachable (`send_message.php:17-30`):
  any signed-in user could write to any id they could guess, and read any
  conversation by id (`get_messages.php:10`). Now `RecipientDirectory::canReach`
  is asked, and a refusal is 403.
- **The reader is the kernel's identity, never the request body.** `clear_unread.php:5-8`
  takes both ids from the body and checks no session, so any caller could clear
  any user's unread count. `markRead` clears the markers *addressed to the reader*.
- **Messages and their unread marker commit together.** The legacy issues two
  INSERTs with no transaction (`send_message.php:29` and `send_message.php:33`).
- **Bodies are bounded to 4000 characters**, counted as characters. The legacy
  has no limit; the Firestore chat caps at 4000 (`firebase/firestore.rules:104`).
- **Conversation reads are bounded**: the latest 500 at most, oldest first.
  The legacy returns every message (`get_messages.php:19-26`).
- **A push carries no text.** `notify_message.php:99-102` sends the first 140
  characters of the message to the school's administration app. That puts a child's
  school message on a third party's push channel and onto a lock screen. The port
  sends "there is a message" and nothing else (`MessageNotifier`).
- **A wrong PIN is 401, not 200 with `ok: false`.** The legacy answers 200
  (`unlock.php:38`, `unlock.php:67-68`), so a guessing script learns to stop on the first 200.
- **The PIN counter is per participant, in the database.** The legacy counts in
  `$_SESSION['fc_pin_fail']` (`unlock.php:31-35`), which a new session resets.
- **The unlock window is eight hours, a time window, not a session.** The legacy
  stamp lasts for the PHP session (`unlock.php:57-58`). There is no session here.
- **An unanswered PIN verifier does not count as a miss.** The counter moves only
  on an answer. An outage must not lock a comptable out for five minutes.
- **Only the comptable generates a report.** The legacy has the same check
  (`report.php:45`); the Direction views.
- **The Direction decides a dépense; nobody else may.** The legacy helper
  `fc_mark_expense_decided` has no check, because its callers are the Direction's
  screens (`_firestore.php:131`). The port enforces it.
- **A report's day is the school's day.** The legacy asks the database for
  `CURDATE()` (`report.php:51`). The port reads the injected clock in the school's
  timezone supplied by `FinanceLedger::timezone()`.
- **The OAuth token is fetched per call, not cached on disk.** The legacy caches a
  bearer token in `sys_get_temp_dir()` (`_firestore.php:52-54`, `_firestore.php:67`).
- **Card and decision times are sent in UTC.** A school-local time sent with the
  `Z` suffix Firestore expects would be an hour wrong on every card. Measured with
  a non-UTC clock (`ZonedClock`).
- **A failed card or decision answers `false`, not an exception.** The dépense is
  saved; the card is best effort (`_firestore.php:17-19`).
- **A school with no name is "Direction"** (`_common.php:72-77`).
- **A comptable is checked against the roster on every call.** A demoted comptable
  loses access on the next request (`_common.php:54-65`).

## 5. What is not reproduced at all

- **The realtime chat's message store** (`firebase/chat.php`). The browser writes
  `conversations/*/messages`, `groups/*/messages` and `groups/*/seen` directly to
  Firestore (`chat.php:696-716`, `chat.php:831`, `chat.php:1003`). No PHP endpoint writes a chat
  message, so there is nothing server-side to port. Moving this store to MySQL is a
  product decision (§6.1).
- **Group broadcast push** (`notify_message.php:67-78`, `G_PARENTS_`). The notify
  port takes one address at a time. A project that wants fan-out calls it per
  recipient from its own job.
- **The `online` dot** in `message_phone.php:274`. Nothing in `get_recipients.php`
  returns an `online` field, so the dot is always grey in the legacy too.
- **Avatar vetting** (`elimu_avatar_src`, `get_recipients.php:157`). The directory
  port returns names only. A profile photo is the presentation layer's job, and
  its path must be vetted there.
- **The multi-school parent view** (`chat_users.php:46-72`, `chat_users.php:153-168`). A family
  registered at several schools sees every school's administration. One school per
  database makes that a cross-database query; a multi-school family is a project
  decision, not a messaging one.
- **Per-school PDF rendering** (`report_pdf.php`, FPDF). The snapshot keeps the
  line lists for a renderer; the renderer itself is not ported. §7.6 has the shape.
- **The `payments_by_motif` and `expenses_by_category` aggregates**
  (`report.php:95-96`, `report.php:140-141`). They are presentation over the lines.
- **`test.php`** (`public/messaging/test.php:4`).

## 6. Decisions that look wrong and are not

Reverse any of these and a test fails. Read the reason first.

**6.1 The realtime Firestore chat is not ported, and that is not an omission.**
The messages are written by the browser under security rules the server does not
control. Porting "the chat" would mean either moving its store to MySQL (a product
change nobody has asked for) or wrapping Firestore writes that the browser already
makes. What the server does own — the push, the directory, the finance chat — is
ported.

**6.2 `mssg_meta` is a counter with no message id.** A per-message read state would
be a state the client can reach that the legacy never offered. The legacy clears a
conversation at once; so does the port.

**6.3 `created_at` has no default.** `NOW()` reads the database's clock, which the
legacy uses (`send_message.php:29`), and the database runs on school time while
PHP runs on UTC (`report.php:14-18`). Every timestamp here comes from the injected
clock. `GuardrailsTest` forbids `NOW()`, `CURRENT_TIMESTAMP`, `CURDATE()`, `useCurrent`,
`time()` and `new DateTimeImmutable()` in any source or migration.

**6.4 `finance_chat_reports` has no `school_id`, and the report reads no other
school's rows.** One school per database is the isolation; a filter is a thing
someone forgets.

**6.5 The report snapshot is immutable and has no update path.** Reports are what the
Direction read. A repository method that could change one would let the chat card
and the PDF disagree with what was sent.

**6.6 The `school_id` literal appears once, in the gateway.** It is the Firebase
custom-token claim `request.auth.token.school_id` that `firebase/firestore.rules:52-54`
reads. It is a claim, not a column, and nothing filters on it. `GuardrailsTest`
allows that single spelling and fails on any second.

**6.7 `ChatTokenView` returns `school`, not `school_id`.** The response key is
renamed so the one allowed literal stays the only one.

**6.8 The PIN gate does not gate the token.** `financeChatToken` requires no
unlock. The legacy does not either (`token.php:24-25`). A token holder can read the
chat's *text* without opening the PIN gate (§8.3). That is a product decision with a
cost, and it is left as the legacy has it.

**6.9 A missing card is `false`, and a server error is an exception.** At service
level the gateway's `GatewayException` is caught and becomes `false` either way, so
the distinction is only visible one layer down. `FinanceFlowTest` checks it at the
gateway.

**6.10 The guest check gives a specific message.** A guest without a role would
reach the same 403 through the default branch. The explicit branch gives the
French message "La messagerie exige une session identifiée." — the one thing a
person at a login screen needs to read. `ContractWiringTest` pins it.

**6.11 A repository has a `Body` parameter marked sensitive, and so do the DTOs.**
It looks like noise. `GuardrailsTest` requires `#[\SensitiveParameter]` on every
parameter named `text`, `body`, `pin` or `token`, because `json_encode($e->getTrace())`
carries the whole value without it (measured on PHP 8.5.12).

**6.12 `Author` is built in one place.** The Provider is the only file allowed to
call `Author::of`. Two construction sites would be two rules for what a guest is.

**6.13 The connection is a singleton, not a binding.** `bind()` is not shared in
the module container. With the Database plugin's transient `DatabasePort`, each
`make(RequestConnection::class)` would open another PDO handle, and the message
INSERT, its unread marker and the BEGIN would sit on four connections. This was a
real defect in this port's first draft (§10). `ContractWiringTest`'s
`one_connection_serves_the_repositories_and_the_manager_even_when_the_port_is_transient`
simulates the transient port and fails if the binding is reverted.

**6.14 The kernel's `HttpClientResponse::throw()` is not used.** It copies 500 bytes of
the response body into the exception's context. The gateway checks the status and
throws with the status only. `GuardrailsTest` forbids `->throw(` in the gateway.

**6.15 No integration event.** See §3.

## 7. What the project must supply

Five ports are owned by other modules and reached through an Application
contract. Each has an `Unwired*` default bound behind `$container->has()`, so a
project's adapter survives. The defaults either **refuse with 503** or **answer
"not sent"**, and the choice is per port.

| Port | Default | Why this answer |
|---|---|---|
| `RecipientDirectory` | **503** | An empty directory tells every user nobody is reachable; `true` reopens the unchecked send. |
| `FinanceLedger` | **503** | A report of zeros is read as a school with no income. |
| `ParticipantRoster` | **503** | Unknown roster either locks a comptable out or keeps a demoted one in. |
| `PinVerifier` | **503** | A door that cannot tell right from wrong stays shut. |
| `FirebaseSigner` | **503** | The message is the legacy's own (`token.php:48`). |
| `MessageNotifier` | **answers `false`** | A message is already saved; refusing would make the client retry a push nobody can send. |

### 7.1 `RecipientDirectory` (owner: `school.people`)

The legacy decides reachability in three queries (`get_recipients.php:21-39`,
`get_recipients.php:61-73`, `get_recipients.php:90-99`). Those are staffing and enrolment facts. Copying them here would
make messaging the second place a teacher's school is decided.

```php
final class PeopleRecipientDirectory implements RecipientDirectory
{
    public function __construct(private readonly DatabasePort $db) {}

    public function canReach(Address $from, Address $to): bool
    {
        // SKETCH, not a working query. The rules to encode: a teacher ↔ her school's
        // direction; a family → its school's direction; a direction → every teacher
        // and family of the school. The tables are school.people's, not this module's.
        return $this->linked($from, $to) || $this->linked($to, $from);
    }

    public function reachableFrom(Address $me): array
    {
        // One list per request, built from the same rules as canReach().
        return [];
    }
}
```

The two methods must agree; `reachableFrom` must return exactly the addresses for
which `canReach` is true. A project test should assert that for its own data.

### 7.2 `FinanceLedger` (owners: `school.fees`, `school.payroll`, `school.expenses`)

The legacy computes figures from `payments`, `salaries`, `expenses`, `expense_returns`
(`report.php:74-170`). The port returns integer cents:

```php
final class LedgerAdapter implements FinanceLedger
{
    public function figures(ReportPeriod $period): LedgerFigures
    {
        // collected: payments not deleted/cancelled/trashed, by time_inserted
        // payroll:   payment + bonus + remboursement − deduction
        // expenses:  APPROVED live expenses by spent_on, gross
        // returned:  expense_returns by returned_on
        // pending:   approval_status = 'pending' (information, not deducted)
        // Convert each DECIMAL to cents ONCE, here: (int) round($x * 100).
    }
}
```

Converting each decimal once, at the boundary, is the point. The legacy rounds
after every addition (`report.php:92`, `report.php:117`).

### 7.3 `ParticipantRoster` (owner: `school.people`)

`activeComptable($staffId)` must answer `null` for an archived or demoted staff row.
The legacy checks `LOWER(staff_role) = 'comptable'` and `status` on every call
(`_common.php:112-115`).

### 7.4 `PinVerifier` (owner: `school.people` / the admin PIN store)

Constant-time comparison (`hash_equals`), and the module never sees a stored code.
**Do not copy the legacy's fallback.** `school_pin.php:98` and `staff_pin.php:38`
fall back to a constant default PIN when none is set. A port that reproduces that
fallback gives every school with an unset PIN a known code (§8.5).

### 7.5 `FirebaseSigner` (owner: the project's secret store)

The module never holds the key. The project's adapter exposes the project id, the
client e-mail, and `sign($input)`:

```php
final class ServiceAccountSigner implements FirebaseSigner
{
    public function __construct(private readonly ServiceAccountStore $store) {}

    public function projectId(): string { return $this->store->project(); }
    public function clientEmail(): string { return $this->store->email(); }

    public function sign(#[\SensitiveParameter] string $signingInput): string
    {
        // RS256 with the key the store holds. The key stays inside the store.
        $ok = openssl_sign($signingInput, $sig, $this->store->privateKey(), OPENSSL_ALGO_SHA256);
        if (!$ok) {
            throw new MessagingRefused('signing failed', 503, 'messaging.unavailable');
        }
        return $sig;
    }
}
```

The legacy loads the key from an environment variable, a constant, `private/`, or
`app_secrets`, in that order (`_common.php:123-132`).

### 7.6 `MessageNotifier` (owner: the project's push channel)

```php
final class PushNotifier implements MessageNotifier
{
    public function notifyDirect(Address $receiver): bool
    {
        // Look up the receiver's device token. Send a fixed text such as
        // "Nouveau message". Never the body, never a preview, never a sender name.
        return $this->push->send($receiver->toString(), 'Nouveau message');
    }
}
```

### 7.7 The PDF renderer (not ported; the shape)

A `SnapshotRenderer` taking a `ReportView` and its stored snapshot, returning bytes.
The legacy renders with FPDF (`report_pdf.php:15-17`). The snapshot holds the line
lists for it.

## 8. Security findings — read these

These are in the legacy, or in its operating configuration. They are reported, not
fixed here, because some are outside this plugin.

**8.1 The Firestore rules publish the chat to anyone with the web config.**
`firebase/firestore.rules` grants `allow read, write: if true` on `conversations`,
`conversations/*/messages`, `groups`, `groups/*/messages`, `groups/*/seen` and `users`
(lines 25, 28, 34, 37, 40, 46). The web config is public by design
(inline in `public/firebase/message.php`), so every family and staff message held in
Firestore is readable and writable by anyone who can reach the REST API. The
ruleset's own header says "never add an `allow ... if true` catch-all"
(`firebase/firestore.rules:10`), and the file contradicts it. **The project must
replace these rules.** The replacement rule for the chat is a membership check on
the auth token, as the finance section already does (`firestore.rules:50-55`).
Whether the published console rules match this file was not verified (§11).

**8.2 `clear_unread` and `get_messages` were unauthenticated** (`clear_unread.php:5-8`,
`get_messages.php:10`). Fixed in the port (§4).

**8.3 The finance token needs no PIN** (`token.php:24-25`; §6.8). Anyone with a
comptable or direction session can read the chat's text without the gate.

**8.4 The PIN counter was per session** (`unlock.php:31-35`). Fixed in the port
(§4). The legacy's five-attempt lock could be reset by opening a new session.

**8.5 A constant default PIN exists in the code.** `ELIMU_DEFAULT_SCHOOL_PIN`
(`school_pin.php:98`) and `ELIMU_DEFAULT_STAFF_PIN` (`staff_pin.php:38`) are used
whenever a PIN was never set. Their values were not read into this port or its
notes. Any school whose PIN was never changed opens the finance chat with a code the
software ships.

**8.6 The legacy JavaScript builds HTML from names with `innerHTML`**
(`message.php:384`, `message.php:391`, `message.php:451`; `message_phone.php:273`). A recipient's display name
containing markup executes in the viewer's browser. The port returns names as JSON
text; the presentation layer must escape them.

**8.7 The push hook sent message text to a third-party push channel** (§4).

**8.8 The kernel's `HttpClientResponse::throw()` puts 500 bytes of the response body
into an exception's context** (`src/Kernel/Ports/HttpClientResponse.php`). Any caller
of that helper leaks whatever the vendor echoes back. This module does not use it.
Other plugins may, and the kernel should not put bodies in exception context.

**8.9 The token exchange's status check is the vendor's own.** The port
checks for `access_token` in the response and nothing else (the earlier status
clause was dead, and was removed).

## 9. Secrets

**A Firebase Admin service account exists and must be rotated.** Evidence, read
without opening the secret:

- `public/finance_chat/_common.php:123-132` and `_firestore.php:24` name the
  loader `elimu_firebase_service_account`, which reads from the environment, a
  constant, `private/`, or the encrypted `app_secrets` table.
- `tools/store_firebase_key.php` writes the key into `app_secrets`.
- `public/api/services/firebase_credentials.php` is the loader itself.

The file contents were **not read** during this port, and no value was copied,
embedded, logged or printed. Those reads were refused by the classifier, and the
port's instructions forbid them. The rotation has to be done by whoever holds the
Google Cloud project; nothing in this repository can confirm which of the four
stores currently holds the live key.

## 10. Defects found in this port's own work, and fixed

- **The connection was not a singleton.** The first draft bound `RequestConnection`
  with `bind()`. Under the Database plugin's transient port each repository and the
  transaction manager would have opened its own connection, and the send's
  transaction would have covered nothing. Found while designing the transient-port
  test; fixed to `singleton()`.
- **A stale citation.** `get_recipients.php:19` was cited for a `CAST` that is on
  lines 21 and 32. Found by `LegacyClaimsTest`; corrected.
- **A stale citation in `Author`.** `_common.php:72-78` became `_common.php:77`.
- **A tenant claim literal outside the gateway.** `school_id` appeared in
  `FinanceChatService` and `ChatTokenView`. Moved to the one allowed site.
- **An untested status code path.** The PATCH's 404 was tested only at service level,
  where the gateway's exception and a `false` look identical. A gateway test was added.
- **Untested decisions** (found by falsifiability): the author id's 63-character
  bound, reachability on conversation reads, the unbound directory's refusal on the
  send path, and the guest message. Each is now tested.
- **A dead clause** in the token exchange (`!$response->ok() ||`) removed.
- **The mutation runner's verdicts were invalid for its first two passes.** It ran
  phpunit from the wrong directory, so the suite never executed and every mutant
  looked "caught". Fixed: the runner changes into the plugin, proves a green baseline
  first, and names the failing test. Every verdict reported in this file comes from
  the corrected run.

## 11. Falsifiability

93 mutations, each one exact code substring replaced, the suite run, the original
bytes restored. The tree's SHA-1 was recorded before and after the pass: 122 files,
byte-identical. Every mutant was caught by a suite that ran (green baseline first).
One mutant was discarded as not a decision (the addition of a zero), and two
surviving equivalents were resolved by deleting dead code or by a test (§10).

## 12. Citations

Every `file.php:NN` in this file and in the other three documents is read and
asserted by `LegacyClaimsTest`. The sweep covers the PHP source, the migrations,
and these four documents. To cite a new line: read it, add an assertion for the
words it contains, and re-run the suite.

## 13. What has NOT been verified

- **Nothing has run against a real database of Elimu's shape.** The integration
  suite runs the migrations on SQLite. MySQL and PostgreSQL behaviour of the `LIKE`
  ... `ESCAPE`, `LENGTH()`, the `upsert` conflict and the `DATETIME` round-trip is
  assumed, not measured.
- **No browser has loaded the chat or the finance widget against this port.** No
  endpoint has been called from the front-end.
- **The Firestore rules published in the console were not compared with
  `firebase/firestore.rules`.** The file is what the repository says; the console is
  the authority, and it was not read.
- **Firestore's REST API was never called.** The gateway's requests are asserted
  against a recording client. The payload shape, the `documentId` query, the
  `updateMask` and the `currentDocument.exists` guard are checked against the legacy
  and against the REST documentation as the legacy uses them, not against a live
  project.
- **The JWT's acceptance by Google was not checked.** The signature verifies against
  a public key generated for the test run, which proves the module builds a
  well-formed RS256 JWT, not that Google accepts its claims.
- **The `Party` role names the Auth plugin issues** (`admin`, `teacher`, `family`,
  `comptable`) are assumed. If the Auth plugin issues other names, every request is
  refused as not attributable.
- **The legacy's behaviour was read, not run.** Where two legacy files disagree, the
  port follows the one the chat's own UI calls, and this was not confirmed against
  users.
- **The Unwired defaults were tested for their refusal, not for a project's
  adapter.** No real adapter exists yet.
- **Migration to live data** (the importer for `messages`, `mssg_meta`, and the legacy
  report snapshots with float totals) is not written. The rows will need resolving
  to addresses first (§2.1).
