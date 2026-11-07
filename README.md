# hkm-plugin-school-messaging

> Solves **`school.messaging`** · namespace **`Plugins\SchoolMessaging\`** · on-demand GDA module
> Family: Elimu / school domain

Internal messaging between staff, teachers and families, plus the finance chat and its reports.

## Status

**Scaffold.** The domain is declared and the contract is published, but no use
case is implemented yet. `SchoolMessagingContract` is deliberately empty — methods are added
one per ported use case.

## Where it comes from

| | |
|---|---|
| Legacy source | `messaging/, firebase/ chat, finance_chat/` |
| Legacy tables | `messages, mssg_meta, finance_chat_reports` |

The port plan, the reconstructed domain model and the per-plugin recipe live in
the **ElimuSystem** repository: `PORT-PLAN.md` and `PLUGIN-PLAN.md`.

## Requires

- `database.management`
- `school.people`

Declared as module **domains**, never port or contract class names. An unknown
domain fails the boot.

## Using it

```jsonc
// the consumer's module.json / proj.json
{ "requires": ["school.messaging"] }
```

```php
$svc = $container->make(\Plugins\SchoolMessaging\API\Contracts\SchoolMessagingContract::class);
```

## Installing

```bash
hkm plugins enable SchoolMessaging <project>
```
