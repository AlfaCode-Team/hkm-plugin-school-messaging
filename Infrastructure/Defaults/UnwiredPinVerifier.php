<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Infrastructure\Defaults;

use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;
use Plugins\SchoolMessaging\Application\Contracts\PinVerifier;

/**
 * The default {@see PinVerifier}: it REFUSES with 503. A door that cannot tell
 * the right code from the wrong one stays shut, and the attempt is not counted
 * either — the counter moves only on an answer.
 */
final readonly class UnwiredPinVerifier implements PinVerifier
{
    public function verifyDirection(string $schoolId, #[\SensitiveParameter] string $pin): bool
    {
        throw $this->unbound();
    }

    public function verifyComptable(string $staffId, #[\SensitiveParameter] string $pin): bool
    {
        throw $this->unbound();
    }

    private function unbound(): MessagingRefused
    {
        return MessagingRefused::unavailable(
            'La vérification des codes PIN n’est pas branchée : la messagerie financière est fermée.',
        );
    }
}
