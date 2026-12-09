<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Support;

use Plugins\SchoolMessaging\Application\Contracts\MessageNotifier;
use Plugins\SchoolMessaging\Domain\Shared\Address;

/** Records every push it is asked for. Accepts all of them unless told otherwise. */
final class RecordingNotifier implements MessageNotifier
{
    /** @var list<string> */
    public array $notified = [];

    public bool $accept = true;

    public function notifyDirect(Address $receiver): bool
    {
        $this->notified[] = $receiver->toString();

        return $this->accept;
    }
}
