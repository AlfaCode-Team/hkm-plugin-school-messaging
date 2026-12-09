<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Domain\Finance;

enum UnlockOutcome: string
{
    case Unlocked = 'unlocked';
    case Wrong = 'wrong';
    case LockedNow = 'locked';
}
