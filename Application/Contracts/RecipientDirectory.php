<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Application\Contracts;

use Plugins\SchoolMessaging\Domain\Shared\Address;

/**
 * WHO MAY WRITE TO WHOM — owned by `school.people`, not by this module.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * WHY THIS PORT EXISTS
 * ════════════════════════════════════════════════════════════════════════════
 *
 * The legacy decides reachability in three different SQL queries, and none of
 * them is a messaging concern: a teacher reaches the teachers of her school and
 * its administration (`get_recipients.php:61-73`); an administration reaches
 * every teacher and every family (`:21-39`); a family reaches the school's
 * administration only (`:90-99`). Those are facts about enrolment and staffing,
 * which `school.people` owns. Copying the joins into this module would make
 * messaging the second place a teacher's school is decided.
 *
 * The send path also never checked any of it: `send_message.php:17` takes
 * `receiver_id` from the body and inserts it. So any signed-in user could
 * write to any id they could guess. {@see canReach()} is that check, moved to
 * the one place that can answer it.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * THE DEFAULT REFUSES (503)
 * ════════════════════════════════════════════════════════════════════════════
 *
 * {@see \Plugins\SchoolMessaging\Infrastructure\Defaults\UnwiredRecipientDirectory}
 * throws. An empty directory would tell every user that nobody is reachable,
 * and a `canReach()` that answers `true` would reopen the unchecked send. Neither
 * is an honest answer to "who may write to whom", so the module says it cannot
 * answer until a project binds the port.
 */
interface RecipientDirectory
{
    /**
     * May `$from` write to `$to`? Answers for these two ends only — it never
     * lists the school. The check runs on every send and on every read of a
     * conversation.
     */
    public function canReach(Address $from, Address $to): bool;

    /**
     * Everyone `$me` may write to, with the name to show. Used by the
     * recipient list; the list is built once per request, not per recipient.
     *
     * @return list<DirectoryEntry>
     */
    public function reachableFrom(Address $me): array;
}
