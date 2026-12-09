<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Application\Contracts;

/**
 * "Is this the right code?" — for the PIN gate in front of the finance chat.
 *
 * Owned by whichever port holds the codes: the school's administration PIN
 * (`school_pin.php`, `elimu_school_pin_verify`) and each comptable's own PIN
 * (`staff.pass`, `unlock.php:45-48`). The comparison is constant-time in the
 * adapter; the module never sees a stored code.
 *
 * ════════════════════════════════════════════════════════════════════════════
 * A DEFAULT THAT PROVES NOTHING
 * ════════════════════════════════════════════════════════════════════════════
 *
 * The legacy falls back to a CODE-LEVEL default PIN when none is set
 * (`school_pin.php:98`, `staff_pin.php:38`). That fallback belongs to the
 * owning port and is reported there, not reproduced here.
 *
 * THE DEFAULT REFUSES (503). It is the door: a door that cannot tell a right
 * code from a wrong one must stay shut.
 */
interface PinVerifier
{
    /** The school administration's code. */
    public function verifyDirection(string $schoolId, #[\SensitiveParameter] string $pin): bool;

    /** A comptable's own code. */
    public function verifyComptable(string $staffId, #[\SensitiveParameter] string $pin): bool;
}
