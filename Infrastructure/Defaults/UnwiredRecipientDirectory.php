<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Infrastructure\Defaults;

use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;
use Plugins\SchoolMessaging\Application\Contracts\DirectoryEntry;
use Plugins\SchoolMessaging\Application\Contracts\RecipientDirectory;
use Plugins\SchoolMessaging\Domain\Shared\Address;

/**
 * The default {@see RecipientDirectory}: it REFUSES with 503.
 *
 * Not "nobody is reachable" (an empty list) and not "everyone is" (`true`):
 * either would be this module answering a question about enrolment that only
 * `school.people` can answer. The refusal says which port is missing.
 */
final readonly class UnwiredRecipientDirectory implements RecipientDirectory
{
    public function canReach(Address $from, Address $to): bool
    {
        throw $this->unbound();
    }

    public function reachableFrom(Address $me): array
    {
        throw $this->unbound();
    }

    private function unbound(): MessagingRefused
    {
        return MessagingRefused::unavailable(
            'Le répertoire des destinataires (school.people) n’est pas branché sur ce projet.',
        );
    }
}
