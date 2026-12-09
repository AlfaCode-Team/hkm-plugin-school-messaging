<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Plugins\SchoolMessaging\Domain\Finance\UnlockOutcome;
use Plugins\SchoolMessaging\Domain\Finance\UnlockPolicy;
use Plugins\SchoolMessaging\Domain\Finance\UnlockState;

final class UnlockPolicyTest extends TestCase
{
    private \DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new \DateTimeImmutable('2026-11-11 09:00:00', new \DateTimeZone('UTC'));
    }

    #[Test]
    public function the_fifth_consecutive_miss_locks_and_the_first_four_do_not(): void
    {
        // unlock.php:62-65 — `$n >= FC_PIN_TRIES` locks on the fifth.
        $state = UnlockState::fresh();

        for ($miss = 1; $miss <= 4; $miss++) {
            $attempt = UnlockPolicy::afterAttempt($state, false, $this->now);
            $this->assertSame(UnlockOutcome::Wrong, $attempt->outcome, "miss {$miss}");
            $this->assertSame(5 - $miss, $attempt->remaining);
            $state = $attempt->state;
        }

        $locking = UnlockPolicy::afterAttempt($state, false, $this->now);
        $this->assertSame(UnlockOutcome::LockedNow, $locking->outcome);
        $this->assertSame(300, $locking->lockSeconds);
    }

    #[Test]
    public function the_locking_miss_resets_the_counter_to_zero(): void
    {
        // unlock.php:64 — `['n' => 0, 'until' => …]`.
        $state = new UnlockState(4, null, null);

        $this->assertSame(0, UnlockPolicy::afterAttempt($state, false, $this->now)->state->failures);
    }

    #[Test]
    public function a_correct_code_clears_the_counter_and_opens_the_window(): void
    {
        $state = new UnlockState(3, null, null);
        $attempt = UnlockPolicy::afterAttempt($state, true, $this->now);

        $this->assertSame(UnlockOutcome::Unlocked, $attempt->outcome);
        $this->assertSame(0, $attempt->state->failures);
        $this->assertSame(
            $this->now->getTimestamp() + UnlockPolicy::UNLOCK_SECONDS,
            $attempt->state->unlockedUntil?->getTimestamp(),
        );
    }

    #[Test]
    public function the_lock_holds_while_until_is_in_the_future_and_releases_at_it(): void
    {
        $until = $this->now->modify('+300 seconds');
        $state = new UnlockState(0, $until, null);

        $this->assertSame(300, UnlockPolicy::lockedFor($state, $this->now));
        $this->assertSame(1, UnlockPolicy::lockedFor($state, $until->modify('-1 second')));
        $this->assertNull(UnlockPolicy::lockedFor($state, $until), 'the lock ends AT until, as unlock.php:32 is strict');
    }

    #[Test]
    public function the_window_is_open_only_before_its_end(): void
    {
        $state = new UnlockState(0, null, $this->now->modify('+10 seconds'));

        $this->assertTrue(UnlockPolicy::isUnlocked($state, $this->now));
        $this->assertFalse(UnlockPolicy::isUnlocked($state, $this->now->modify('+10 seconds')));
        $this->assertFalse(UnlockPolicy::isUnlocked(UnlockState::fresh(), $this->now));
    }

    #[Test]
    public function a_locked_participant_keeps_an_open_window_through_a_new_miss(): void
    {
        // A window opened earlier is not closed by a later wrong code.
        $state = new UnlockState(0, null, $this->now->modify('+100 seconds'));
        $miss  = UnlockPolicy::afterAttempt($state, false, $this->now);

        $this->assertTrue(UnlockPolicy::isUnlocked($miss->state, $this->now));
    }

    #[Test]
    public function the_constants_are_the_legacys(): void
    {
        $this->assertSame(5, UnlockPolicy::FAILURES_BEFORE_LOCK);   // unlock.php:23
        $this->assertSame(300, UnlockPolicy::LOCK_SECONDS);         // unlock.php:24
        $this->assertSame(3, UnlockPolicy::WARN_FROM_FAILURE);      // unlock.php:68
    }
}
