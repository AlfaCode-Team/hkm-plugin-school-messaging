<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Application\Support;

/**
 * Who is on the finance chat right now, resolved from the Author and the
 * ports that own the school and its staff.
 *
 * `uid` is the legacy's own (`A_<school>` / `C_<staff>`, `_common.php:63`,
 * `:77`): it is the key of the PIN gate's row and the uid the Firestore rules
 * match against.
 */
final readonly class FinanceParticipant
{
    public function __construct(
        /** 'admin' or 'comptable' — the legacy's own role words. */
        public string $role,
        /** The school id (admin) or the staff id (comptable). */
        public string $id,
        public string $uid,
        public string $name,
    ) {}
}
