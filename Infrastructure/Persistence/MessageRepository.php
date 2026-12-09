<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Infrastructure\Persistence;

use AlfacodeTeam\PhpServicePlatform\Kernel\Exceptions\RepositoryException;
use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;
use Plugins\SchoolMessaging\Domain\Messaging\Body;
use Plugins\SchoolMessaging\Domain\Shared\Address;

/**
 * `messages` — the internal messages, one row each.
 *
 * ONE SCHOOL PER DATABASE. There is no scoping predicate here, and there could
 * not be one: the connection this repository holds IS the school. A query that
 * named a school would be a filter someone could forget.
 *
 * Every `\PDOException` is translated to a {@see RepositoryException} before it
 * leaves this class (`GuardrailsTest`).
 */
final readonly class MessageRepository
{
    /** `get_messages.php` has no limit; the port bounds it. */
    public const MAX_CONVERSATION = 500;

    public function __construct(private DatabasePort $db) {}

    /** Insert one message and return its id. Runs inside the caller's transaction. */
    public function insert(Address $from, Address $to, #[\SensitiveParameter] Body $body, \DateTimeImmutable $at): int
    {
        $this->run(
            'INSERT INTO messages (sender_id, receiver_id, body, created_at) '
            . 'VALUES (:sender, :receiver, :body, :at)',
            [
                'sender'   => $from->toString(),
                'receiver' => $to->toString(),
                'body'     => $body->text,
                'at'       => $at->format('Y-m-d H:i:s'),
            ],
            'insert',
            execute: true,
        );

        // The id of the row THIS connection just wrote. A MAX(id) read would
        // return a later message from another writer.
        try {
            return (int) $this->db->lastInsertId();
        } catch (\PDOException $e) {
            throw new RepositoryException(
                'Échec de l\'opération [lastInsertId] sur les messages.',
                layer: 'repository.messages',
                context: ['operation' => 'lastInsertId'],
                previous: $e,
            );
        }
    }

    /**
     * The latest `$limit` messages between two addresses, OLDEST FIRST.
     *
     * Selected newest-first so the LIMIT keeps the most recent, then reversed.
     *
     * @return list<array<string, mixed>>
     */
    public function conversation(Address $a, Address $b, int $limit): array
    {
        $bounded = max(1, min(self::MAX_CONVERSATION, $limit));

        $rows = $this->run(
            'SELECT id, sender_id, receiver_id, body, created_at FROM messages '
            . 'WHERE (sender_id = :a1 AND receiver_id = :b1) OR (sender_id = :b2 AND receiver_id = :a2) '
            . 'ORDER BY created_at DESC, id DESC LIMIT ' . $bounded,
            [
                'a1' => $a->toString(), 'b1' => $b->toString(),
                'b2' => $b->toString(), 'a2' => $a->toString(),
            ],
            'conversation',
        );

        return array_reverse($rows);
    }

    /**
     * The last message time for each counterpart of `$me`, in either direction.
     *
     * @return list<array{sender_id: string, receiver_id: string, last_at: string}>
     */
    public function lastActivity(Address $me): array
    {
        return $this->run(
            'SELECT sender_id, receiver_id, MAX(created_at) AS last_at FROM messages '
            . 'WHERE sender_id = :me1 OR receiver_id = :me2 '
            . 'GROUP BY sender_id, receiver_id',
            ['me1' => $me->toString(), 'me2' => $me->toString()],
            'lastActivity',
        );
    }

    /**
     * Rows whose sender is NOT an address — the legacy's bare ids, awaiting an
     * importer that knows which kind each id is.
     */
    public function countMalformed(string $column): int
    {
        if (!in_array($column, ['sender_id', 'receiver_id'], true)) {
            throw new \InvalidArgumentException('Unknown column.');
        }

        $rows = $this->run(
            'SELECT COUNT(*) AS n FROM messages WHERE NOT ('
            . $column . " LIKE 'A!_%' ESCAPE '!' OR " . $column . " LIKE 'T!_%' ESCAPE '!' OR "
            . $column . " LIKE 'P!_%' ESCAPE '!' OR " . $column . " LIKE 'C!_%' ESCAPE '!')",
            [],
            'countMalformed',
        );

        return (int) ($rows[0]['n'] ?? 0);
    }

    /** @return list<array<string, mixed>> */
    private function run(string $sql, array $params, string $what, bool $execute = false): array
    {
        try {
            if ($execute) {
                $this->db->execute($sql, $params);

                return [];
            }

            return $this->db->query($sql, $params);
        } catch (\PDOException $e) {
            throw new RepositoryException(
                "Échec de l'opération [{$what}] sur les messages.",
                layer: 'repository.messages',
                context: ['operation' => $what],
                previous: $e,
            );
        }
    }
}
