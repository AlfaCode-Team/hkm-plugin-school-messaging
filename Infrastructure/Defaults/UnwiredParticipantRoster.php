<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Infrastructure\Defaults;

use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;
use Plugins\SchoolMessaging\Application\Contracts\ParticipantRoster;

/**
 * The default {@see ParticipantRoster}: it REFUSES with 503. An unknown roster
 * would either lock a comptable out or keep a demoted one in.
 */
final readonly class UnwiredParticipantRoster implements ParticipantRoster
{
    public function activeComptable(string $staffId): ?string
    {
        throw $this->unbound();
    }

    public function latestActiveComptable(): ?array
    {
        throw $this->unbound();
    }

    private function unbound(): MessagingRefused
    {
        return MessagingRefused::unavailable(
            'Le personnel (school.people) n’est pas branché : les comptables ne peuvent pas être vérifiés.',
        );
    }
}
