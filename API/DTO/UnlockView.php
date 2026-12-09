<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\API\DTO;

/** The PIN gate opened, and until when. */
final readonly class UnlockView
{
    public function __construct(public string $unlockedUntil) {}

    /** @return array<string, bool|string> */
    public function toArray(): array
    {
        return ['ok' => true, 'unlocked_until' => $this->unlockedUntil];
    }
}
