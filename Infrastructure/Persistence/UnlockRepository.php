<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Infrastructure\Persistence;

use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\RepositoryException;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use Plugins\SchoolMessaging\Domain\Finance\UnlockState;

/**
 * `finance_chat_unlocks` — the PIN gate's state, one row per participant.
 *
 * The upsert is the driver-portable one (`DatabasePort::upsert`), never a
 * hand-written `ON DUPLICATE KEY` or `ON CONFLICT`.
 *
 * Datetimes are read and written in the platform's default timezone, which is
 * also the clock's — see the `finance_chat_unlocks` migration.
 */
final readonly class UnlockRepository
{
    private const FORMAT = 'Y-m-d H:i:s';

    public function __construct(private DatabasePort $db) {}

    public function read(string $participantUid): UnlockState
    {
        $rows = $this->run(
            'SELECT failures, locked_until, unlocked_until FROM finance_chat_unlocks '
            . 'WHERE participant_uid = :uid',
            ['uid' => $participantUid],
            'read',
        );

        if ($rows === []) {
            return UnlockState::fresh();
        }

        return new UnlockState(
            (int) $rows[0]['failures'],
            $this->instant($rows[0]['locked_until'] ?? null),
            $this->instant($rows[0]['unlocked_until'] ?? null),
        );
    }

    public function save(string $participantUid, UnlockState $state): void
    {
        try {
            $this->db->upsert(
                'finance_chat_unlocks',
                [
                    'participant_uid' => $participantUid,
                    'failures'        => $state->failures,
                    'locked_until'    => $state->lockedUntil?->format(self::FORMAT),
                    'unlocked_until'  => $state->unlockedUntil?->format(self::FORMAT),
                ],
                ['participant_uid'],
                ['failures', 'locked_until', 'unlocked_until'],
            );
        } catch (\PDOException $e) {
            throw new RepositoryException(
                "Échec de l'opération [save] sur le verrouillage de la messagerie financière.",
                layer: 'repository.finance_chat_unlocks',
                context: ['operation' => 'save'],
                previous: $e,
            );
        }
    }

    private function instant(mixed $value): ?\DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        return \DateTimeImmutable::createFromFormat(
            self::FORMAT,
            $value,
            new \DateTimeZone(date_default_timezone_get()),
        ) ?: null;
    }

    /** @return list<array<string, mixed>> */
    private function run(string $sql, array $params, string $what): array
    {
        try {
            return $this->db->query($sql, $params);
        } catch (\PDOException $e) {
            throw new RepositoryException(
                "Échec de l'opération [{$what}] sur le verrouillage de la messagerie financière.",
                layer: 'repository.finance_chat_unlocks',
                context: ['operation' => $what],
                previous: $e,
            );
        }
    }
}
