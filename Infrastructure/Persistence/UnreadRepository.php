<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Infrastructure\Persistence;

use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\RepositoryException;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use Plugins\SchoolMessaging\Domain\Shared\Address;

/**
 * `mssg_meta` — the unread marker, one row per message sent.
 *
 * A COUNTER WITH A SENDER AND A RECEIVER, and nothing more. The legacy clears a
 * whole conversation at once (`clear_unread.php:19-21`), so this repository
 * does too. There is no per-message read state to get out of step with the
 * messages table.
 *
 * {@see clearFrom()} is keyed by the RECEIVER the service passes in, which is
 * the reader from the kernel's Identity. The legacy took the receiver from the
 * request body, so any caller could clear any user's unread count.
 */
final readonly class UnreadRepository
{
    public function __construct(private DatabasePort $db) {}

    /** Runs inside the send transaction, beside the message it marks. */
    public function mark(Address $from, Address $to): void
    {
        $this->run(
            'INSERT INTO mssg_meta (sender_id, receiver_id) VALUES (:sender, :receiver)',
            ['sender' => $from->toString(), 'receiver' => $to->toString()],
            'mark',
            execute: true,
        );
    }

    /** Clear every unread marker from `$sender` to `$receiver`. Returns how many went. */
    public function clearFrom(Address $sender, Address $receiver): int
    {
        return $this->run(
            'DELETE FROM mssg_meta WHERE sender_id = :sender AND receiver_id = :receiver',
            ['sender' => $sender->toString(), 'receiver' => $receiver->toString()],
            'clearFrom',
            execute: true,
        );
    }

    public function totalFor(Address $receiver): int
    {
        $rows = $this->run(
            'SELECT COUNT(*) AS total FROM mssg_meta WHERE receiver_id = :receiver',
            ['receiver' => $receiver->toString()],
            'totalFor',
        );

        return (int) ($rows[0]['total'] ?? 0);
    }

    /** @return array<string, int> unread count keyed by sender address */
    public function bySender(Address $receiver): array
    {
        $counts = [];

        foreach ($this->run(
            'SELECT sender_id, COUNT(*) AS unread FROM mssg_meta '
            . 'WHERE receiver_id = :receiver GROUP BY sender_id',
            ['receiver' => $receiver->toString()],
            'bySender',
        ) as $row) {
            $counts[(string) $row['sender_id']] = (int) $row['unread'];
        }

        return $counts;
    }

    /** Markers with no message behind them — a failure between two writes, in the legacy. */
    public function countOrphans(): int
    {
        $rows = $this->run(
            'SELECT COUNT(*) AS n FROM mssg_meta m WHERE NOT EXISTS ('
            . 'SELECT 1 FROM messages x WHERE x.sender_id = m.sender_id AND x.receiver_id = m.receiver_id)',
            [],
            'countOrphans',
        );

        return (int) ($rows[0]['n'] ?? 0);
    }

    /** @return list<array<string, mixed>>|int */
    private function run(string $sql, array $params, string $what, bool $execute = false): array|int
    {
        try {
            return $execute ? $this->db->execute($sql, $params) : $this->db->query($sql, $params);
        } catch (\PDOException $e) {
            throw new RepositoryException(
                "Échec de l'opération [{$what}] sur les marqueurs non lus.",
                layer: 'repository.mssg_meta',
                context: ['operation' => $what],
                previous: $e,
            );
        }
    }
}
