<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Support;

use Plugins\SchoolMessaging\Application\Contracts\ParticipantRoster;

/** Active comptables by staff id. Removing one is a demotion. */
final class FakeRoster implements ParticipantRoster
{
    /** @var array<string, string> staff id => name */
    public array $comptables = ['44' => 'Awa Comptable'];

    public function activeComptable(string $staffId): ?string
    {
        return $this->comptables[$staffId] ?? null;
    }

    public function latestActiveComptable(): ?array
    {
        if ($this->comptables === []) {
            return null;
        }

        $staffId = (string) array_key_last($this->comptables);

        return ['staff_id' => $staffId, 'name' => $this->comptables[$staffId]];
    }
}
