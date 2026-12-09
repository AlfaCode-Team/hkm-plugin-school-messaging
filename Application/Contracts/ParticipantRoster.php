<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Application\Contracts;

/**
 * WHICH STAFF ARE ACTIVE COMPTABLES — owned by `school.people`.
 *
 * The legacy re-reads this on every call (`finance_chat/_common.php:54-65`,
 * `:112-116`): "so a demotion or archive takes effect immediately". A session
 * that still says `comptable_login` is not enough. The same rule holds here: the
 * roster is asked, not the token.
 *
 * THE DEFAULT REFUSES (503). An unknown roster would either lock the comptable
 * out or let a demoted one in; neither is safe to guess.
 */
interface ParticipantRoster
{
    /** The display name of an ACTIVE comptable with this staff id, or null. */
    public function activeComptable(string $staffId): ?string;

    /**
     * The school's most recently added active comptable — the counterpart the
     * Direction sees in its chat (`_common.php:112-115`, `ORDER BY id DESC`).
     *
     * @return array{staff_id: string, name: string}|null
     */
    public function latestActiveComptable(): ?array;
}
