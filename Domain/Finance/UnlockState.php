<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Domain\Finance;

/**
 * ONE PARTICIPANT'S PIN-GATE STATE. Immutable; a transition returns a new one.
 *
 * `failures` counts consecutive wrong codes since the last success or lock.
 * `lockedUntil` and `unlockedUntil` are instants, or null for "not set".
 */
final readonly class UnlockState
{
    public function __construct(
        public int $failures = 0,
        public ?\DateTimeImmutable $lockedUntil = null,
        public ?\DateTimeImmutable $unlockedUntil = null,
    ) {}

    public static function fresh(): self
    {
        return new self(0, null, null);
    }
}
