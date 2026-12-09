<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Support;

use Plugins\SchoolMessaging\API\Exceptions\MessagingRefused;
use Plugins\SchoolMessaging\Application\Contracts\PinVerifier;

/**
 * The PIN verifier, with the codes it holds. `calls` counts how often a code was
 * actually checked, which is how a test proves a locked participant was NOT.
 */
final class FakePins implements PinVerifier
{
    public string $directionPin = '12345';

    public string $comptablePin = '54321';

    public int $calls = 0;

    public bool $refuse = false;

    public function verifyDirection(string $schoolId, #[\SensitiveParameter] string $pin): bool
    {
        $this->calls++;
        $this->guard();

        return hash_equals($this->directionPin, $pin);
    }

    public function verifyComptable(string $staffId, #[\SensitiveParameter] string $pin): bool
    {
        $this->calls++;
        $this->guard();

        return hash_equals($this->comptablePin, $pin);
    }

    private function guard(): void
    {
        if ($this->refuse) {
            throw MessagingRefused::unavailable('FakePins refuses: unbound.');
        }
    }
}
