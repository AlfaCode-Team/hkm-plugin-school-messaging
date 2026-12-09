<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Domain\Finance;

/**
 * THE PIN GATE'S RULES, as pure functions of a state and an instant.
 *
 * Constants and wording are the legacy's (`finance_chat/unlock.php:23-24`,
 * `:62-68`), with ONE exception: the unlock stamp is a time window
 * ({@see UNLOCK_SECONDS}) rather than the PHP session's lifetime, because the
 * port has no session to hang it on.
 *
 * ────────────────────────────────────────────────────────────────────────────
 * WHAT THE POLICY DECIDES, AND WHAT IT DOES NOT
 * ────────────────────────────────────────────────────────────────────────────
 *
 * It decides whether an attempt MAY be checked (`lockedFor`) and what a checked
 * attempt DOES to the counter (`afterAttempt`). It never sees the PIN. Whether
 * the code is correct is the PinVerifier's answer, passed in as a boolean, so
 * the policy can be tested without a single PIN.
 */
final class UnlockPolicy
{
    /** `unlock.php:23` FC_PIN_TRIES. The fifth consecutive miss locks. */
    public const FAILURES_BEFORE_LOCK = 5;

    /** `unlock.php:24` FC_PIN_LOCK_S — five minutes. */
    public const LOCK_SECONDS = 300;

    /** NEW. The legacy stamp lasted for the PHP session. Eight hours is a shift. */
    public const UNLOCK_SECONDS = 28800;

    /** `unlock.php:67-68` says "Encore N essai(s)" from the third miss on. */
    public const WARN_FROM_FAILURE = 3;

    /**
     * Seconds left on a lock, or null when the participant may try.
     * `unlock.php:32`: the lock holds while `until > time()`.
     */
    public static function lockedFor(UnlockState $state, \DateTimeImmutable $now): ?int
    {
        if ($state->lockedUntil === null || $state->lockedUntil <= $now) {
            return null;
        }

        return max(1, $state->lockedUntil->getTimestamp() - $now->getTimestamp());
    }

    public static function isUnlocked(UnlockState $state, \DateTimeImmutable $now): bool
    {
        return $state->unlockedUntil !== null && $state->unlockedUntil > $now;
    }

    /**
     * The state after one CHECKED attempt.
     *
     * A success clears the counter and opens the window (`unlock.php:56-58`).
     * A miss increments it; the miss that REACHES the limit locks the
     * participant and resets the counter to zero (`:63-65`).
     */
    public static function afterAttempt(UnlockState $state, bool $correct, \DateTimeImmutable $now): UnlockAttempt
    {
        if ($correct) {
            return new UnlockAttempt(
                new UnlockState(0, null, $now->modify('+' . self::UNLOCK_SECONDS . ' seconds')),
                UnlockOutcome::Unlocked,
                0,
                0,
            );
        }

        $misses = $state->failures + 1;

        if ($misses >= self::FAILURES_BEFORE_LOCK) {
            return new UnlockAttempt(
                new UnlockState(0, $now->modify('+' . self::LOCK_SECONDS . ' seconds'), $state->unlockedUntil),
                UnlockOutcome::LockedNow,
                0,
                self::LOCK_SECONDS,
            );
        }

        return new UnlockAttempt(
            new UnlockState($misses, null, $state->unlockedUntil),
            UnlockOutcome::Wrong,
            self::FAILURES_BEFORE_LOCK - $misses,
            0,
        );
    }
}
