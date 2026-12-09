# Changelog

All notable changes to this plugin are recorded here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [0.1.0] — 2026-12-09
### Changed

- **Per-school tables are no longer created in the central database.** `messages`,
  `mssg_meta`, `finance_chat_reports` and `finance_chat_unlocks` were shipped to
  `database/migrations/` as well as `database/tenant-template/`, so every school's
  messages were also created centrally, where no school's rows belong.
  `database/migrations/` is empty (a `.gitkeep`); the tables are created by
  `tenant:migrate` in each school's database.
- `GuardrailsTest` no longer asserts that the two directories match. It is replaced by
  `MigrationParityTest`, which fails if a per-school migration is copied into
  `database/migrations/`.
- Without the Tenancy plugin these tables are not created at all, because there is no
  school database to hold them.

### Fixed

- `TransactionManager` is bound with `singleton()`, as `RequestConnection` already was.
  A plain `bind()` built a second manager on each resolution, each with its own depth
  counter, so a nested `begin()` could open a real second transaction. Pinned by
  `ContractWiringTest::the_connection_is_SHARED_even_when_the_port_binding_is_transient`.

### Added

- The internal message store (`messages`, `mssg_meta`), ported from the legacy
  `public/messaging/` endpoints.
- Send, conversation, mark-read, unread total, and recipient list, through
  `SchoolMessagingContract`.
- The push that follows a message, as `notifyDirect`.
- The finance chat: the PIN gate, immutable report snapshots, dépense cards and
  decisions, and the Firebase custom token.
- `finance_chat_unlocks`, the PIN gate's per-participant state.
- A data-quality report, counting legacy rows that are not in address form.
- Fourteen routes under `/api/messaging`, behind the `auth` filter.
- Six ports with guarded defaults. Five refuse with 503 until bound; the push
  notifier answers "not sent".

### Changed — behaviour that differs from the legacy, deliberately

- A message can be sent only to an address the directory says the sender may reach.
  The legacy sent to any id (`send_message.php:17-30`).
- Reading a conversation checks reachability as well. The legacy read any
  conversation by id (`get_messages.php:10`).
- The reader is the kernel's identity. The legacy's `clear_unread` took both ids
  from the request body (`clear_unread.php:5-8`).
- A message and its unread marker commit in one transaction. The legacy issued two
  INSERTs with no transaction (`send_message.php:29`, `send_message.php:33`).
- A body is at most 4000 characters, counted as characters. The legacy had no limit.
- A conversation read returns the latest 500 messages at most. The legacy returned
  every one (`get_messages.php:19-26`).
- A push carries no text. The legacy sent the first 140 characters to the school's
  administration app (`notify_message.php:99-102`).
- A wrong PIN is HTTP 401. The legacy answered 200 with `ok: false`
  (`unlock.php:38`, `unlock.php:67-68`).
- The PIN counter is per participant, in the database. The legacy's counter lived in
  the PHP session (`unlock.php:31-35`), which a new session resets.
- The unlock window is eight hours. The legacy's stamp lasted for the PHP session
  (`unlock.php:57-58`).
- An unanswered PIN verifier does not count as a failed attempt.
- A report's day is the school's day, read from the injected clock in the school's
  timezone. The legacy asked the database for `CURDATE()` (`report.php:51`).
- The OAuth token is fetched per call, not cached in the system temp directory. The
  legacy cached a bearer token on disk (`_firestore.php:52-54`, `_firestore.php:67`).
- Card and decision timestamps are sent in UTC.
- A failed card or decision answers `false`; the dépense is saved regardless.
- A comptable is checked against the roster on every call.
- A decision on a dépense is the Direction's alone. The legacy helper had no check
  (`_firestore.php:131`).
- Report amounts are integer cents. The legacy stored floats (`report.php:92`, `report.php:177`).
- A snapshot has no `school_id` column, and the repository has no update or delete.
  The legacy filtered on `school_id` (`_common.php:168`).

### Not reproduced

- The realtime chat's message store in Firestore. The browser writes it directly,
  and no server endpoint writes a chat message.
- Group broadcast push (`notify_message.php:67-78`).
- The `online` indicator in `message_phone.php:274`. The legacy never populated it.
- Avatar vetting (`get_recipients.php:157`). It belongs to the presentation layer.
- The multi-school parent view (`chat_users.php:46-72`). One school per database
  makes it a cross-database query.
- The PDF renderer (`report_pdf.php`).
- The `payments_by_motif` and `expenses_by_category` aggregates (`report.php:95-96`,
  `report.php:140-141`).
- `public/messaging/test.php`, a debug script with a hard-coded family id.

### Known limitations

- The Firestore security rules in `firebase/firestore.rules` grant unrestricted
  access to the chat collections (lines 25, 28, 34, 37, 40, 46). The project must
  replace them. See `docs/PORT.md` §8.1.
- The finance token needs no PIN. A token holder can read the chat's text without
  opening the gate (`docs/PORT.md` §8.3).
- The legacy's default PINs (`school_pin.php:98`, `staff_pin.php:38`) are not
  reproduced. A project whose adapter falls back to them reopens the finance chat to
  anyone who knows the default.
- A burst of parallel wrong PINs can exceed the limit before the first miss is
  recorded. The count is read and written without a row lock.
- Nothing has run against a MySQL or PostgreSQL database of Elimu's shape. The
  integration suite uses SQLite.
- The Firestore REST calls are asserted against a recording client, never against a
  live project.
- The module assumes the Auth plugin issues the roles `admin`, `teacher`, `family`
  and `comptable`.
- The legacy's Firebase service account must be rotated. The file names are in
  `docs/PORT.md` §9; nothing in this repository was read from them.

### Security

- Legacy JavaScript builds HTML from display names with `innerHTML`
  (`message.php:384`, `message.php:391`, `message.php:451`; `message_phone.php:273`). The port returns names
  as JSON text; the presentation layer must escape them.
