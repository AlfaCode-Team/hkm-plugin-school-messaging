<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Domain\Finance;

/** The result of one checked PIN attempt: the next state, and what to tell the caller. */
final readonly class UnlockAttempt
{
    public function __construct(
        public UnlockState $state,
        public UnlockOutcome $outcome,
        /** Attempts left before the lock, for a wrong code. */
        public int $remaining,
        /** Seconds the participant is locked out for, on the locking miss. */
        public int $lockSeconds,
    ) {}
}
