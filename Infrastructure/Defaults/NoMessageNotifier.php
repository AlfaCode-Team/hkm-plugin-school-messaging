<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Infrastructure\Defaults;

use Plugins\SchoolMessaging\Application\Contracts\MessageNotifier;
use Plugins\SchoolMessaging\Domain\Shared\Address;

/**
 * The default {@see MessageNotifier}: it sends NOTHING and says so.
 *
 * Unlike the directory, this one answers rather than refuses. A message is
 * saved whether or not a push goes out, so refusing the notify call would only
 * make the sender's client retry a push nobody can send. The answer `false`
 * is what the caller reports.
 */
final readonly class NoMessageNotifier implements MessageNotifier
{
    public function notifyDirect(Address $receiver): bool
    {
        return false;
    }
}
