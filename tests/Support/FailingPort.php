<?php

declare(strict_types=1);

namespace Plugins\SchoolMessaging\Tests\Support;

use AlfacodeTeam\PhpServicePlatform\Kernel\Ports\DatabasePort;

/**
 * A real port that REFUSES one statement, chosen by its opening words.
 *
 * It is how a test proves the send path is atomic: the message INSERT goes
 * through, the marker INSERT fails, and the message must not survive. A fake
 * that recorded statements could not show a rollback that undoes anything.
 */
final class FailingPort implements DatabasePort
{
    public function __construct(
        private readonly DatabasePort $inner,
        private readonly string $refuseStartingWith,
    ) {}

    public function query(string $sql, array $params = []): array
    {
        return $this->inner->query($sql, $params);
    }

    public function queryOne(string $sql, array $params = []): ?array
    {
        return $this->inner->queryOne($sql, $params);
    }

    public function execute(string $sql, array $params = []): int
    {
        if (str_starts_with(ltrim($sql), $this->refuseStartingWith)) {
            throw new \PDOException('FailingPort: refused by test.');
        }

        return $this->inner->execute($sql, $params);
    }

    public function upsert(string $table, array $values, array $conflictColumns, ?array $updateColumns = null): int
    {
        return $this->inner->upsert($table, $values, $conflictColumns, $updateColumns);
    }

    public function lastInsertId(?string $sequence = null): string
    {
        return $this->inner->lastInsertId($sequence);
    }

    public function beginTransaction(): void
    {
        $this->inner->beginTransaction();
    }

    public function commit(): void
    {
        $this->inner->commit();
    }

    public function rollback(): void
    {
        $this->inner->rollback();
    }

    public function inTransaction(): bool
    {
        return $this->inner->inTransaction();
    }
}
